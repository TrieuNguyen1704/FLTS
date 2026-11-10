"""Semantic retrieval with neighbour expansion, whole-document scope reads and source preview."""
from __future__ import annotations

import math
import re
from typing import Any

from app import config
from app.schemas.retrieval import SearchRequest, SourcePreviewRequest
from app.services import gemini, vector_store
from app.services.vector_store import match_from_chroma
from rag_pipeline import PipelineError


def neighbouring_vector_ids(matches: list[dict[str, Any]], radius: int = 1) -> list[str]:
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


def limit_matches_to_source_pages(matches: list[dict[str, Any]], max_pages: int) -> list[dict[str, Any]]:
    """Limit context by real source locators instead of inventing a token-based page estimate."""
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
    compact = re.sub(r'\s+', ' ', value).strip()
    if len(compact) <= limit:
        return compact
    boundary = compact.rfind(' ', 0, limit)
    return compact[:boundary if boundary > limit // 2 else limit].rstrip(' ,;:-') + '…'


def document_collection_matches(course_id: int, document_ids: list[int]) -> list[dict[str, Any]]:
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
    matches = [
        match_from_chroma(vector_id, content, metadata, 0.0)
        for vector_id, content, metadata in zip(
            result.get('ids', []), result.get('documents', []), result.get('metadatas', [])
        )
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
    return sorted(selected, key=lambda item: (item['document_id'], item['chunk_index']))


def representative_document_matches(matches: list[dict[str, Any]], limit: int = 15) -> list[dict[str, Any]]:
    if len(matches) <= limit:
        return matches
    indexes = {round(index * (len(matches) - 1) / (limit - 1)) for index in range(limit)}
    return [matches[index] for index in sorted(indexes)]


def recommended_output_limit(object_type: str, usable_match_count: int) -> int:
    """Return a conservative UX recommendation, not a promise about generation quality."""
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
    dot = sum(a * b for a, b in zip(left, right))
    norm = math.sqrt(sum(a * a for a in left)) * math.sqrt(sum(b * b for b in right))
    return dot / norm if norm else 0.0


def attach_topic_similarity(matches: list[dict[str, Any]], query_vector: list[float]) -> list[dict[str, Any]]:
    """Score sampled whole-document chunks against the topic instead of a fixed placeholder."""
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
    # Imported here: both modules import this one at load time.
    from app.generators import document_outline
    from app.services import topic_guard

    if request.scope_mode == 'whole_document':
        all_matches = document_collection_matches(request.course_id, request.document_ids)
        if not all_matches:
            raise PipelineError('NO_GROUNDED_CONTEXT', 'The selected documents do not contain processed chunks.', 'retrieval', 422)
        query_vector = gemini.embed([request.topic], 'RETRIEVAL_QUERY')[0]
        # The topic decision uses the nearest chunks in the selected documents; the representative
        # sample only illustrates the scope, now with its real similarity to the topic.
        topic_matches = search_collection(SearchRequest(
            course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
        ), query_vector=query_vector)['matches']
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
    assessment = topic_guard.assess_topic(request.topic, retrieved['matches'])
    return build_source_preview(request, retrieved, assessment)


def build_source_preview(
    request: SourcePreviewRequest, retrieved: dict[str, Any], topic_assessment: dict[str, Any] | None = None,
) -> dict[str, Any]:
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
        },
    }
