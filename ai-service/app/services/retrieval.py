"""Semantic retrieval (parent-section context or legacy neighbour expansion), whole-document reads, source preview."""
from __future__ import annotations

import math
import re
from typing import Any

from app import config
from app.schemas.retrieval import SearchRequest, SourcePreviewRequest
from app.services import gemini, vector_store
from app.services.vector_store import match_from_chroma
from rag_pipeline import PipelineError


def document_order(item: dict[str, Any]) -> tuple[list[tuple[int, int, str]], int]:
    """Tạo khóa sắp xếp tài liệu theo tên tệp tự nhiên (ví dụ Lecture_2 đứng trước Lecture_10)."""
    parts = re.split(r'(\d+)', str(item.get('document_name') or '').casefold())
    return [(0, int(part), '') if part.isdigit() else (1, 0, part) for part in parts], item['document_id']


def neighbouring_vector_ids(matches: list[dict[str, Any]], radius: int = 1) -> list[str]:
    """Sinh danh sách vector_id lân cận theo bán kính chunk_index quanh các kết quả tìm thấy."""
    ids: list[str] = []
    for match in matches:
        parts = str(match['vector_id']).split(':')
        if len(parts) != 3 or not parts[2].isdigit():
            continue
        for offset in range(-radius, radius + 1):
            index = int(parts[2]) + offset
            if index >= 0:
                ids.append(f'{parts[0]}:{parts[1]}:{index}')
    return list(dict.fromkeys(ids))


def search_collection(request: SearchRequest, query_vector: list[float] | None = None) -> dict[str, Any]:
    """Tìm kiếm ngữ nghĩa trong ChromaDB và mở rộng ngữ cảnh theo mục cha hoặc các đoạn lân cận."""
    vector = query_vector if query_vector is not None else gemini.embed([request.query], 'RETRIEVAL_QUERY')[0]
    where: dict[str, Any] = {'course_id': str(request.course_id)}
    if request.document_ids:
        where = {'$and': [where, {'document_id': {'$in': [str(value) for value in request.document_ids]}}]}
    try:
        collection = vector_store.chroma_collection()
        # Retrieve a larger semantic candidate pool, then add adjacent chunks so a sentence at a
        # chunk boundary is not presented to generation without its surrounding explanation.
        result = collection.query(query_embeddings=[vector], n_results=min(45, request.top_k * 3), where=where, include=['documents', 'metadatas', 'distances'])
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('RETRIEVAL_FAILED', 'ChromaDB could not search the processed chunks.', 'retrieval', 503) from exc
    ids, documents, metadatas, distances = (result.get('ids', [[]])[0], result.get('documents', [[]])[0], result.get('metadatas', [[]])[0], result.get('distances', [[]])[0])
    semantic_matches = []
    for vector_id, content, metadata, distance in zip(ids, documents, metadatas, distances):
        match = match_from_chroma(vector_id, content, metadata, 1 / (1 + float(distance)))
        # The collection uses cosine space (distance = 1 - cos). `score` keeps its historical
        # 1/(1+d) scale for existing consumers; `similarity` is what the topic guard is calibrated on.
        match['similarity'] = round(1 - float(distance), 4)
        semantic_matches.append(match)

    if any(match.get('node_type') in HIERARCHICAL_NODE_TYPES for match in semantic_matches):
        return hierarchical_search_result(request, collection, semantic_matches)

    seeds: list[dict[str, Any]] = []
    seen_sections: set[tuple[int, str]] = set()
    for match in semantic_matches:
        section_key = (match['document_id'], match.get('section_title') or match.get('source_locator') or match['vector_id'])
        if section_key in seen_sections and len(seeds) < max(2, request.top_k // 2):
            continue
        seen_sections.add(section_key)
        seeds.append(match)
        if len(seeds) >= request.top_k:
            break

    neighbour_ids = neighbouring_vector_ids(seeds)
    neighbours_by_id: dict[str, dict[str, Any]] = {}
    if neighbour_ids:
        neighbour_result = collection.get(ids=neighbour_ids, include=['documents', 'metadatas'])
        for vector_id, content, metadata in zip(
            neighbour_result.get('ids', []), neighbour_result.get('documents', []), neighbour_result.get('metadatas', [])
        ):
            neighbours_by_id[vector_id] = match_from_chroma(vector_id, content, metadata, 0.5)

    matches: list[dict[str, Any]] = []
    semantic_by_id = {match['vector_id']: match for match in semantic_matches}
    for vector_id in neighbouring_vector_ids(seeds):
        match = neighbours_by_id.get(vector_id)
        if not match:
            continue
        semantic = semantic_by_id.get(vector_id)
        if semantic:
            match['score'] = semantic['score']
            match['similarity'] = semantic['similarity']
        matches.append(match)
        if len(matches) >= request.top_k:
            break
    return {'query': request.query, 'matches': matches, 'embedding_model': config.EMBEDDING_MODEL, 'collection': config.COLLECTION_NAME}


HIERARCHICAL_NODE_TYPES = {'child', 'section_summary'}


def child_body(match: dict[str, Any], *, without_overlap: bool = False) -> str:
    """Trả về phần nội dung của chunk con sau khi bỏ tiền tố tiêu đề mục (và tùy chọn bỏ phần chồng lấp)."""
    body = str(match.get('content', ''))[int(match.get('body_start') or 0):]
    if without_overlap:
        body = body[int(match.get('overlap_chars') or 0):]
    return body.strip()


def section_window(children: list[dict[str, Any]], focus: list[int], budget: int) -> list[dict[str, Any]]:
    """Chọn cửa sổ các chunk con liên tiếp quanh vị trí khớp tốt nhất trong mục sao cho vừa ngân sách ký tự."""
    sizes = [len(child_body(child, without_overlap=index > 0)) for index, child in enumerate(children)]
    if sum(sizes) <= budget or not children:
        return children
    focus = [index for index in focus if 0 <= index < len(children)] or [0]
    low = high = focus[0]
    used = sizes[low]
    while True:
        grew = False
        for index in (high + 1, low - 1):
            if 0 <= index < len(children) and used + sizes[index] <= budget:
                used += sizes[index]
                low, high = min(low, index), max(high, index)
                grew = True
        if not grew:
            break
    return children[low:high + 1]


def hierarchical_search_result(
    request: SearchRequest, collection: Any, semantic_matches: list[dict[str, Any]],
) -> dict[str, Any]:
    """Nhóm kết quả tìm kiếm phân cấp theo mục cha và trả về ngữ cảnh đoạn con thực tế trong giới hạn ký tự."""
    hits = [match for match in semantic_matches if match.get('node_type') != 'section_summary']
    summary_hits = [match for match in semantic_matches if match.get('node_type') == 'section_summary']
    groups: list[dict[str, Any]] = []
    by_group: dict[tuple, dict[str, Any]] = {}
    for match in sorted(semantic_matches, key=lambda item: -float(item.get('similarity') or 0)):
        if match.get('node_type') not in HIERARCHICAL_NODE_TYPES:
            group_key: tuple = ('flat', match['vector_id'])
        elif match.get('section_key'):
            group_key = (match['document_id'], match['processing_run_id'], match['section_key'])
        else:
            group_key = (match['document_id'], match['processing_run_id'], '')
        group = by_group.get(group_key)
        if group is None:
            if len(groups) >= request.top_k:
                continue
            group = {'key': group_key, 'hits': [], 'summary_hit': None}
            by_group[group_key] = group
            groups.append(group)
        if match.get('node_type') == 'section_summary':
            group['summary_hit'] = group['summary_hit'] or match
        else:
            group['hits'].append(match)

    matches: list[dict[str, Any]] = []
    total = 0
    for group in groups:
        if total >= config.PARENT_CONTEXT_TOTAL_CHARS and matches:
            break
        key = group['key']
        if key[0] == 'flat':
            entries = group['hits']
        else:
            document_id, run_id, section_key = key
            clauses: list[dict[str, Any]] = [
                {'document_id': str(document_id)},
                {'processing_run_id': str(run_id)},
                {'node_type': 'child'},
                {'section_key': section_key},
            ]
            try:
                section_result = collection.get(where={'$and': clauses}, include=['documents', 'metadatas'])
            except Exception as exc:
                raise PipelineError('RETRIEVAL_FAILED', 'ChromaDB could not read the section context.', 'retrieval', 503) from exc
            children = sorted((
                match_from_chroma(vector_id, content, metadata, 0.0)
                for vector_id, content, metadata in zip(
                    section_result.get('ids', []), section_result.get('documents', []), section_result.get('metadatas', []),
                )
            ), key=lambda item: item['chunk_index'])
            if not children:
                children = sorted(group['hits'], key=lambda item: item['chunk_index'])
            position = {child['vector_id']: index for index, child in enumerate(children)}
            focus = [position[hit['vector_id']] for hit in group['hits'] if hit['vector_id'] in position]
            budget = min(config.PARENT_CONTEXT_SECTION_CHARS, max(1, config.PARENT_CONTEXT_TOTAL_CHARS - total))
            entries = section_window(children, focus, budget)
        hit_by_id = {hit['vector_id']: hit for hit in group['hits']}
        for entry in entries:
            hit = hit_by_id.get(entry['vector_id'])
            entry = dict(entry)
            entry['is_hit'] = hit is not None
            entry['context_role'] = 'hit' if hit is not None else 'parent_context'
            if hit is not None:
                entry['score'] = hit['score']
                entry['similarity'] = hit['similarity']
            else:
                entry.pop('similarity', None)
            if group['summary_hit'] is not None:
                entry['section_summary_similarity'] = group['summary_hit']['similarity']
            matches.append(entry)
            total += len(child_body(entry))
    return {
        'query': request.query,
        'matches': matches,
        # Child hits only, best first: what the source check shows and the topic guard judges.
        'hits': sorted(hits, key=lambda item: -float(item.get('similarity') or 0))[:request.top_k],
        'best_summary_similarity': max((float(match['similarity']) for match in summary_hits), default=None),
        'context_mode': 'parent_section',
        'section_count': len(groups),
        'embedding_model': config.EMBEDDING_MODEL,
        'collection': config.COLLECTION_NAME,
    }


def limit_matches_to_source_pages(matches: list[dict[str, Any]], max_pages: int) -> list[dict[str, Any]]:
    """Giới hạn danh sách đoạn trích theo số lượng vị trí nguồn/trang thực tế tối đa cho phép."""
    selected: list[dict[str, Any]] = []
    page_keys: list[tuple[int, str]] = []
    for match in matches:
        locator = match.get('source_locator') or 'unknown-location'
        page_key = (int(match['document_id']), str(locator))
        if page_key not in page_keys:
            if len(page_keys) >= max_pages:
                continue
            page_keys.append(page_key)
        selected.append(match)
    return selected


def truncate_at_word(value: str, limit: int = 700) -> str:
    """Rút gọn chuỗi văn bản tại ranh giới từ gần nhất trước giới hạn ký tự để hiển thị xem trước."""
    compact = re.sub(r'\s+', ' ', value).strip()
    if len(compact) <= limit:
        return compact
    boundary = compact.rfind(' ', 0, limit)
    return compact[:boundary if boundary > limit // 2 else limit].rstrip(' ,;:-') + '…'


def document_collection_matches(course_id: int, document_ids: list[int], section_keys: list[str] | None = None) -> list[dict[str, Any]]:
    """Đọc toàn bộ chunk nguồn thuộc lượt xử lý mới nhất của các tài liệu (và mục) được chọn."""
    if not document_ids:
        raise PipelineError(
            'DOCUMENT_SCOPE_REQUIRED',
            'Whole-document synthesis requires at least one explicitly selected processed document.',
            'retrieval',
            422,
        )
    where: dict[str, Any] = {'$and': [
        {'course_id': str(course_id)},
        {'document_id': {'$in': [str(value) for value in document_ids]}},
    ]}
    try:
        result = vector_store.chroma_collection().get(where=where, include=['documents', 'metadatas'])
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('RETRIEVAL_FAILED', 'ChromaDB could not read the selected documents.', 'retrieval', 503) from exc

    # A scope read has no query, so there is no relevance score. The whole-document preview
    # attaches real topic similarity (attach_topic_similarity); generation never reads `score`.
    # Section summaries are AI-written routing aids, never evidence: whole-document scope reads source chunks only.
    matches = [
        match_from_chroma(vector_id, content, metadata, 0.0)
        for vector_id, content, metadata in zip(
            result.get('ids', []), result.get('documents', []), result.get('metadatas', [])
        )
        if (metadata or {}).get('node_type') != 'section_summary'
    ]
    # A finalized ingestion normally leaves one run. Selecting the newest run here also prevents
    # duplicate coverage if an older deployment left stale vectors behind.
    newest_run: dict[int, int] = {}
    for match in matches:
        run_id = int(match['processing_run_id']) if str(match['processing_run_id']).isdigit() else 0
        newest_run[match['document_id']] = max(newest_run.get(match['document_id'], 0), run_id)
    selected = [
        match for match in matches
        if (int(match['processing_run_id']) if str(match['processing_run_id']).isdigit() else 0) == newest_run[match['document_id']]
    ]
    if section_keys:
        # A chapter scope keeps only chunks owned by the chosen sections (Laravel adds their subsections).
        wanted = set(section_keys)
        selected = [match for match in selected if f"{match['document_id']}:{match.get('section_key')}" in wanted]
    return sorted(selected, key=lambda item: (*document_order(item), item['chunk_index']))


def representative_document_matches(matches: list[dict[str, Any]], limit: int = 15) -> list[dict[str, Any]]:
    """Lấy mẫu đều tối đa `limit` đoạn đại diện trải dọc theo danh sách chunk của toàn tài liệu."""
    if len(matches) <= limit:
        return matches
    indexes = {round(index * (len(matches) - 1) / (limit - 1)) for index in range(limit)}
    return [matches[index] for index in sorted(indexes)]


def recommended_output_limit(object_type: str, usable_match_count: int) -> int:
    """Đề xuất số lượng mục đầu ra tối đa phù hợp với loại học liệu và số đoạn nguồn khả dụng."""
    if usable_match_count <= 0:
        return 0
    if object_type == 'quiz':
        return min(20, max(3, usable_match_count * 2))
    if object_type == 'flashcard':
        return min(15, max(5, usable_match_count * 2))
    if object_type == 'mindmap':
        return 2 if usable_match_count < 5 else 3 if usable_match_count < 10 else 4
    return min(10, max(5, usable_match_count + 2))


def cosine_similarity(left: list[float], right: list[float]) -> float:
    """Tính độ tương đồng cosine giữa hai vector số thực."""
    dot = sum(a * b for a, b in zip(left, right))
    norm = math.sqrt(sum(a * a for a in left)) * math.sqrt(sum(b * b for b in right))
    return dot / norm if norm else 0.0


def attach_topic_similarity(matches: list[dict[str, Any]], query_vector: list[float]) -> list[dict[str, Any]]:
    """Tính và gắn điểm tương đồng thực tế giữa các chunk mẫu toàn tài liệu với vector chủ đề."""
    if not matches:
        return []
    try:
        result = vector_store.chroma_collection().get(
            ids=[match['vector_id'] for match in matches], include=['embeddings'],
        )
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('RETRIEVAL_FAILED', 'ChromaDB could not read the selected chunk embeddings.', 'retrieval', 503) from exc
    ids = result.get('ids')
    embeddings = result.get('embeddings')
    by_id = dict(zip(ids if ids is not None else [], embeddings if embeddings is not None else []))
    scored: list[dict[str, Any]] = []
    for match in matches:
        embedding = by_id.get(match['vector_id'])
        if embedding is None:
            scored.append(match)
            continue
        similarity = cosine_similarity(query_vector, [float(value) for value in embedding])
        scored.append({**match, 'similarity': round(similarity, 4), 'score': round(1 / (2 - similarity), 4)})
    return scored


def source_preview(request: SourcePreviewRequest) -> dict[str, Any]:
    """Thực hiện truy xuất và đánh giá mức độ phù hợp của nguồn tài liệu cho bước xem trước."""
    # Imported here: both modules import this one at load time.
    from app.generators import document_outline
    from app.services import topic_guard

    if request.scope_mode == 'whole_document':
        all_matches = document_collection_matches(request.course_id, request.document_ids, request.section_keys)
        if not all_matches:
            raise PipelineError('NO_GROUNDED_CONTEXT', 'The selected documents do not contain processed chunks.', 'retrieval', 422)
        query_vector = gemini.embed([request.topic], 'RETRIEVAL_QUERY')[0]
        # The topic decision uses the nearest chunks in the selected documents; the representative
        # sample only illustrates the scope, now with its real similarity to the topic.
        topic_search = search_collection(SearchRequest(
            course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
        ), query_vector=query_vector)
        topic_matches = topic_search.get('hits', topic_search['matches'])
        _, outline = document_outline.canonical_document_outline(all_matches)
        assessment = topic_guard.assess_topic(
            request.topic, topic_matches, scope_mode='whole_document', outline=outline,
        )
        representative = attach_topic_similarity(
            representative_document_matches(all_matches, request.top_k), query_vector,
        )
        retrieved = {
            'query': request.topic,
            'matches': representative,
            'embedding_model': config.EMBEDDING_MODEL,
            'collection': config.COLLECTION_NAME,
            'total_scope_chunks': len(all_matches),
        }
        return build_source_preview(request, retrieved, assessment)
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    if 'hits' in retrieved:
        # Hierarchical data: the preview shows the child chunks that matched (with their section);
        # generation additionally receives the bounded parent-section context around them.
        retrieved = {**retrieved, 'context_match_count': len(retrieved['matches']), 'matches': retrieved['hits']}
    assessment = topic_guard.assess_topic(request.topic, retrieved['matches'])
    return build_source_preview(request, retrieved, assessment)


def build_source_preview(
    request: SourcePreviewRequest, retrieved: dict[str, Any], topic_assessment: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Tổng hợp phản hồi xem trước nguồn gồm đánh giá độ phủ chủ đề, số lượng gợi ý và danh sách trích đoạn."""
    from app.services import topic_guard

    matches = list(retrieved.get('matches', []))
    if topic_assessment is None:
        # Callers without a provider judgement (tests, tooling) get the deterministic vector floor.
        topic_assessment = topic_guard.vector_assessment(request.topic, matches)
        if topic_assessment['topic_supported'] is None:
            topic_assessment = {
                **topic_assessment,
                'topic_supported': 'partial',
                'topic_reason': 'Chủ đề chưa được đánh giá bằng AI.',
            }
    topic_supported = topic_assessment['topic_supported']
    topic_reason = topic_assessment.get('topic_reason') or ''
    if request.scope_mode == 'topic' and request.max_pages is not None:
        matches = limit_matches_to_source_pages(matches, request.max_pages)

    usable_matches = [match for match in matches if topic_guard.similarity_of(match) >= config.TOPIC_MIN_SIMILARITY]
    suggested_max = recommended_output_limit(request.learning_object_type, len(usable_matches))
    total_scope_chunks = int(retrieved.get('total_scope_chunks', len(matches)))
    if request.scope_mode == 'whole_document':
        # The representative matches are a UI sample. Generation consumes every chunk
        # through map-reduce, so topic-mode output heuristics do not apply here.
        suggested_max = request.requested_count

    if topic_supported == 'none' or not matches:
        assessment = 'insufficient'
        suggested_max = 0
        message = topic_reason or 'Không tìm thấy nguồn đủ liên quan. Hãy điều chỉnh chủ đề hoặc chọn tài liệu khác.'
    elif request.scope_mode == 'whole_document':
        assessment = 'sufficient' if topic_supported == 'full' else 'limited'
        message = (
            f'Hệ thống đã xác nhận {total_scope_chunks} đoạn trong toàn bộ tài liệu được chọn. '
            'Các đoạn bên dưới chỉ là mẫu đại diện; khi tạo học liệu, toàn bộ phạm vi sẽ được phân tích theo từng lô.'
        )
        if topic_supported != 'full':
            message = f'{topic_reason} {message}'.strip()
    elif topic_supported == 'full' and suggested_max >= request.requested_count and len(usable_matches) >= 2:
        assessment = 'sufficient'
        message = f'Nguồn phù hợp với yêu cầu hiện tại và hỗ trợ khoảng tối đa {suggested_max} mục.'
    else:
        assessment = 'limited'
        message = f'Nguồn còn hạn chế; nên tạo tối đa khoảng {suggested_max} mục hoặc mở rộng phạm vi.'
        if topic_supported != 'full':
            message = f'{topic_reason} {message}'.strip()

    preview_matches = []
    for match in matches:
        similarity = topic_guard.similarity_of(match)
        preview_matches.append({
            'vector_id': match['vector_id'],
            'excerpt': truncate_at_word(str(match.get('content', ''))),
            'score': float(match.get('score', 0)),
            'similarity': round(similarity, 4),
            'relevance': topic_guard.relevance_label(similarity),
            'document_id': match['document_id'],
            'document_name': match['document_name'],
            'source_locator': match.get('source_locator'),
            'section_title': match.get('section_title'),
            'heading_path': match.get('heading_path') or [],
        })

    return {
        'assessment': assessment,
        'message': message,
        'topic_supported': topic_supported,
        'topic_reason': topic_reason,
        'topic_check': topic_assessment.get('topic_check'),
        'suggested_max_output': suggested_max,
        'requested_count': request.requested_count,
        'match_count': len(preview_matches),
        'usable_match_count': len(usable_matches),
        'document_count': len({match['document_id'] for match in preview_matches}),
        'source_locator_count': len({
            (match['document_id'], match['source_locator'])
            for match in preview_matches
            if match.get('source_locator')
        }),
        'matches': preview_matches,
        'retrieval': {
            'query': retrieved['query'],
            'top_k': request.top_k,
            'max_pages': request.max_pages,
            'embedding_model': retrieved['embedding_model'],
            'collection': retrieved['collection'],
            'scope_mode': request.scope_mode,
            'total_scope_chunks': total_scope_chunks,
            'context_mode': retrieved.get('context_mode', 'neighbour_expansion'),
            'context_match_count': retrieved.get('context_match_count'),
            'best_summary_similarity': retrieved.get('best_summary_similarity'),
        },
    }
