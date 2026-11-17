"""H1: hierarchical chunking (đoạn con – mục cha – tóm tắt mục), bookmark quality and retrieval."""
from __future__ import annotations

import json
import math
from io import BytesIO
from types import SimpleNamespace

import pytest
from pypdf import PdfReader, PdfWriter

from app import config
from app.generators import document_outline
from app.schemas.retrieval import SearchRequest
from app.services import gemini, ingestion, retrieval, summaries, vector_store
from rag_pipeline import (
    _looks_like_heading,
    attach_document_sections,
    chunk_text,
    clean_pdf_bookmarks,
    extract_document,
    hierarchical_chunk_text,
    infer_document_outline,
)
from test_rag_pipeline import text_pdf


# --- In-memory Chroma double with the filters this service uses -----------------------------
class MemoryCollection:
    def __init__(self) -> None:
        self.rows: dict[str, dict] = {}

    @staticmethod
    def _matches(metadata: dict, where: dict | None) -> bool:
        if not where:
            return True
        if '$and' in where:
            return all(MemoryCollection._matches(metadata, clause) for clause in where['$and'])
        for key, value in where.items():
            if isinstance(value, dict) and '$in' in value:
                if metadata.get(key) not in value['$in']:
                    return False
            elif metadata.get(key) != value:
                return False
        return True

    def get(self, ids=None, where=None, include=None):
        selected = list(self.rows)
        if ids is not None:
            wanted = set(ids)
            selected = [value for value in selected if value in wanted]
        selected = [value for value in selected if self._matches(self.rows[value]['metadata'], where)]
        return {
            'ids': selected,
            'documents': [self.rows[value]['document'] for value in selected],
            'metadatas': [self.rows[value]['metadata'] for value in selected],
            'embeddings': [self.rows[value]['embedding'] for value in selected],
        }

    def upsert(self, *, ids, documents, embeddings, metadatas):
        for vector_id, document, embedding, metadata in zip(ids, documents, embeddings, metadatas):
            self.rows[vector_id] = {'document': document, 'embedding': embedding, 'metadata': metadata}

    def delete(self, ids=None, where=None):
        for vector_id in list(self.rows):
            if (ids is not None and vector_id in ids) or (ids is None and self._matches(self.rows[vector_id]['metadata'], where)):
                del self.rows[vector_id]

    def query(self, query_embeddings, n_results, where=None, include=None):
        vector = query_embeddings[0]

        def distance(embedding):
            dot = sum(a * b for a, b in zip(vector, embedding))
            norm = math.sqrt(sum(a * a for a in vector)) * math.sqrt(sum(b * b for b in embedding))
            return 1 - (dot / norm if norm else 0)

        ranked = sorted(
            (value for value in self.rows if self._matches(self.rows[value]['metadata'], where)),
            key=lambda value: distance(self.rows[value]['embedding']),
        )[:n_results]
        return {
            'ids': [ranked],
            'documents': [[self.rows[value]['document'] for value in ranked]],
            'metadatas': [[self.rows[value]['metadata'] for value in ranked]],
            'distances': [[distance(self.rows[value]['embedding']) for value in ranked]],
        }


def axis(index: int, size: int = 768) -> list[float]:
    vector = [0.0] * size
    vector[index % size] = 1.0
    return vector


def sentences(prefix: str, count: int, words: int = 12) -> str:
    return ' '.join(f'{prefix} câu {index} ' + ' '.join(['nội-dung'] * (words - 3)) + '.' for index in range(count))


# --- A. Bookmark quality ---------------------------------------------------------------------
def bookmark(order: int, title: str, page: int | None, level: int = 1, parent: int | None = None) -> dict:
    return {
        'section_key': f'section-{order:04d}', 'parent_key': f'section-{parent:04d}' if parent else None,
        'level': level, 'order_index': order, 'title': title, 'page_start': page,
        'source_locator': f'page {page}' if page else None, 'detection_source': 'pdf_bookmark', 'confidence': 0.98,
    }


def test_good_bookmarks_are_kept_and_noise_entries_are_dropped_individually() -> None:
    entries = [
        bookmark(1, 'Xem: Michael Lahanas. Education in Ancient Greece http://example.org', 5),
        bookmark(2, 'CHƯƠNG 1', 3),
        bookmark(3, 'TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC', 3),
        bookmark(4, 'A. Mục tiêu:', 3, 2, 3),
        bookmark(5, 'Kiến thức: Sinh viên hiểu được một cách cơ bản các tri thức triết học', 3, 3, 4),
        bookmark(6, 'I. TRIẾT HỌC VÀ VẤN ĐỀ CƠ BẢN CỦA TRIẾT HỌC', 4, 2, 3),
        bookmark(7, '1. Khái lược về triết học', 4, 3, 6),
        bookmark(8, '3. Vai trò của triết học Mác - Lênin trong đời sống xã hội và trong sự nghiệp đổi mới ở Việt Nam', 10, 3, 6),
        bookmark(9, 'CHƯƠNG 2', 20),
        bookmark(10, 'CHỦ NGHĨA DUY VẬT BIỆN CHỨNG', 20),
        bookmark(11, 'I. VẬT CHẤT VÀ Ý THỨC', 21, 2, 10),
        bookmark(12, 'II. PHÉP BIỆN CHỨNG DUY VẬT', 30, 2, 10),
        bookmark(13, 'CHƯƠNG 3: CHỦ NGHĨA DUY VẬT LỊCH SỬ', 40),
    ]
    cleaned, report = clean_pdf_bookmarks(entries, 48)

    assert report['decision'] == 'accepted'
    assert report['dropped_by_reason'] == {'citation_link': 1, 'sentence_like': 2, 'merged_chapter_label': 2}
    titles = [section['title'] for section in cleaned]
    assert titles[0] == 'CHƯƠNG 1: TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC'
    assert 'CHƯƠNG 2: CHỦ NGHĨA DUY VẬT BIỆN CHỨNG' in titles
    # A long but numbered heading is a real section, not a sentence.
    assert any(title.startswith('3. Vai trò của triết học') for title in titles)
    by_title = {section['title']: section for section in cleaned}
    chapter_two = by_title['CHƯƠNG 2: CHỦ NGHĨA DUY VẬT BIỆN CHỨNG']
    assert by_title['I. VẬT CHẤT VÀ Ý THỨC']['parent_key'] == chapter_two['section_key']
    assert by_title['I. TRIẾT HỌC VÀ VẤN ĐỀ CƠ BẢN CỦA TRIẾT HỌC']['heading_path'][0] == titles[0]


def test_sparse_or_sentence_bookmarks_are_rejected_with_reasons() -> None:
    sparse = [bookmark(index + 1, f'Phần {index + 1}. Nội dung chính', 1 + index * 16) for index in range(7)]
    _, sparse_report = clean_pdf_bookmarks(sparse, 116)
    assert sparse_report['decision'] == 'rejected'
    assert 'too_sparse' in sparse_report['reasons']

    sentence_titles = [
        bookmark(index + 1, f'Ba đột phá chiến lược số {index}: hoàn thiện thể chế kinh tế thị trường định hướng xã hội chủ nghĩa', 1 + index * 3)
        for index in range(10)
    ]
    _, sentence_report = clean_pdf_bookmarks(sentence_titles, 30)
    assert sentence_report['decision'] == 'rejected'
    assert 'sentence_titles' in sentence_report['reasons']

    partial = [bookmark(index + 1, f'{index + 1}. Mục {index + 1}', 1 + index) for index in range(5)]
    _, partial_report = clean_pdf_bookmarks(partial, 40)
    assert 'partial_coverage' in partial_report['reasons']


def pdf_with_bookmarks(page_texts: list[str], outline: list[tuple[str, int]]) -> bytes:
    writer = PdfWriter()
    for value in page_texts:
        writer.add_page(PdfReader(BytesIO(text_pdf(value))).pages[0])
    for title, page in outline:
        writer.add_outline_item(title, page)
    output = BytesIO()
    writer.write(output)
    return output.getvalue()


def test_pdf_extraction_records_bookmark_decision_and_falls_back_to_inferred_headings() -> None:
    pages = [f'CHUONG {index + 1} NOI DUNG' for index in range(30)]
    good = extract_document(pdf_with_bookmarks(pages, [(f'Chương {index + 1}', index * 3) for index in range(10)]), 'pdf')
    assert good.metadata['structure_source'] == 'pdf_bookmark'
    assert good.metadata['bookmark_quality']['decision'] == 'accepted'
    assert len(good.metadata['outline']) == 10

    poor = extract_document(pdf_with_bookmarks(pages, [('Chương 1', 0), ('Chương 2', 1)]), 'pdf')
    assert poor.metadata['bookmark_quality']['decision'] == 'rejected'
    assert poor.metadata['structure_source'] in {'inferred_heading', 'unstructured'}


def test_inferred_outline_drops_chart_labels_cover_lines_and_roman_prose() -> None:
    for line in ['QD2 QS1 Q0 QD1 QS2 Q', 'AVC AFCQVC FC', '0 SAC 1 SAC 2 SAC 3', 'THS. NGUYỄN NGỌC QUÝ',
                 '(LƯU HÀNH NỘI BỘ )', 'MC. Nhưng trong trường hợp này doanh nghiệp hoạt động trong thị trường']:
        assert not _looks_like_heading(line), line
    for line in ['CHƯƠNG 2 : LÝ THUYẾT CUNG, CẦU', 'II. PHÉP BIỆN CHỨNG DUY VẬT', 'BÀI TẬP CHƯƠNG 2', 'IV. Kết luận']:
        assert _looks_like_heading(line), line

    # The table of contents and a body heading split by PDF spacing are one section.
    text = '[Page 1]\nMỤC LỤC\n3.1. CÁC KHÁI NIỆM CƠ BẢN\n\n[Page 2]\n3.1. CÁC KHÁI NIỆ M CƠ B ẢN\nNội dung.'
    sections = infer_document_outline(text, final_page=2)
    assert len(sections) == 1
    assert sections[0]['page_start'] == 2


# --- B. Child chunks ---------------------------------------------------------------------------
def inferred_document() -> tuple[str, list[dict]]:
    text = (
        '[Page 1]\nCHƯƠNG 1: NHẬP MÔN\n' + sentences('Mở đầu', 3) + '\n'
        '1.1. Khái niệm\n' + sentences('Khái niệm', 40) + '\n'
        '1.2. Ghi chú ngắn\n' + sentences('Ghi chú', 2) + '\n'
        '1.3. Ví dụ ngắn\n' + sentences('Ví dụ', 2) + '\n\n'
        '[Page 2]\nCHƯƠNG 2: CUNG CẦU\n' + sentences('Cung cầu', 30)
    )
    return text, infer_document_outline(text, final_page=2)


def test_child_chunks_never_cross_section_boundaries_and_respect_size() -> None:
    text, sections = inferred_document()
    chunks, stats = hierarchical_chunk_text(text, sections, 'inferred_heading')
    by_key = {section['section_key']: section['title'] for section in sections}

    assert all(chunk['node_type'] == 'child' for chunk in chunks)
    for chunk in chunks:
        body = chunk['content'][chunk['body_start']:]
        assert len(body.split()) <= 240 + 60
        owner = by_key[chunk['section_key']]
        assert chunk['content'].startswith('Section: ')
        # Every sentence of a chunk comes from its own section (or short subsections merged into it).
        if owner == '1.1. Khái niệm':
            assert 'Cung cầu' not in body and 'Mở đầu' not in body
        if owner.startswith('CHƯƠNG 2'):
            assert 'Khái niệm' not in body
    concept_chunks = [chunk for chunk in chunks if by_key[chunk['section_key']] == '1.1. Khái niệm']
    assert len(concept_chunks) >= 2
    assert concept_chunks[1]['overlap_chars'] > 0
    assert stats['own_words'][next(key for key, title in by_key.items() if title == '1.1. Khái niệm')] == 520


def test_short_sections_are_merged_into_their_parent() -> None:
    text, sections = inferred_document()
    chunks, stats = hierarchical_chunk_text(text, sections, 'inferred_heading')
    by_title = {section['title']: section['section_key'] for section in sections}
    chapter = by_title['CHƯƠNG 1: NHẬP MÔN']
    assert stats['owners'][by_title['1.2. Ghi chú ngắn']] == chapter
    assert stats['owners'][by_title['1.3. Ví dụ ngắn']] == chapter
    merged = [chunk for chunk in chunks if 'Ghi chú câu 0' in chunk['content']]
    assert len(merged) == 1
    # Adjacent short siblings share one chunk owned by the parent instead of two fragments.
    assert 'Ví dụ câu 0' in merged[0]['content']
    assert merged[0]['section_key'] == chapter
    assert merged[0]['source_section_keys'] == [by_title['1.2. Ghi chú ngắn'], by_title['1.3. Ví dụ ngắn']]


def test_bookmark_sections_split_text_inside_a_shared_page() -> None:
    text = '[Page 1]\nI. VẬT CHẤT\n' + sentences('Vật chất', 12) + '\nII. Ý THỨC\n' + sentences('Ý thức', 12)
    sections = [
        {**bookmark(1, 'I. VẬT CHẤT', 1), 'heading_path': ['I. VẬT CHẤT']},
        {**bookmark(2, 'II. Ý THỨC', 1), 'heading_path': ['II. Ý THỨC']},
    ]
    chunks, stats = hierarchical_chunk_text(text, sections, 'pdf_bookmark')
    assert stats['anchored_sections'] == 2
    assert {chunk['section_key'] for chunk in chunks} == {'section-0001', 'section-0002'}
    for chunk in chunks:
        assert ('Ý thức' in chunk['content'][chunk['body_start']:]) == (chunk['section_key'] == 'section-0002')


# --- C. Summaries (mocked Gemini, cached) -------------------------------------------------------
class FakeSummaryProvider:
    def __init__(self) -> None:
        self.calls: list[str] = []

    def __call__(self, instruction, schema, stage):
        self.calls.append(instruction)
        cites = [1] if '[Source 1]' in instruction else []
        return SimpleNamespace(text=json.dumps({
            'summary': f'Tóm tắt số {len(self.calls)} chỉ từ nội dung mục.',
            'key_points': [{'text': 'Ý chính của mục.', 'citation_indexes': cites}] if cites else [],
        }))


def test_section_summaries_are_bottom_up_and_reuse_the_cache(monkeypatch, tmp_path) -> None:
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'cache.sqlite3'))
    provider = FakeSummaryProvider()
    monkeypatch.setattr(gemini, 'generate_structured_content', provider)
    text, sections = inferred_document()
    chunks, stats = hierarchical_chunk_text(text, sections, 'inferred_heading')

    records, call_stats = summaries.build_section_summaries(sections, chunks, document_name='giao-trinh.pdf', own_words=stats['own_words'])
    by_title = {section['title']: section['section_key'] for section in sections}
    assert set(records) == {by_title['CHƯƠNG 1: NHẬP MÔN'], by_title['1.1. Khái niệm'], by_title['CHƯƠNG 2: CUNG CẦU']}
    assert records[by_title['1.1. Khái niệm']]['summary_source'] == 'text'
    assert records[by_title['CHƯƠNG 1: NHẬP MÔN']]['summary_source'] == 'children'
    # The parent is summarized after its child, from the child's summary.
    parent_instruction = next(call for call in provider.calls if 'Section path: CHƯƠNG 1: NHẬP MÔN\n' in call)
    assert records[by_title['1.1. Khái niệm']]['summary'] in parent_instruction
    assert 'không thêm' not in parent_instruction  # prompt is English; the grounding rule is explicit:
    assert 'Do not add outside knowledge' in parent_instruction
    key_point = records[by_title['1.1. Khái niệm']]['key_points'][0]
    assert key_point['chunk_indexes'] == [next(chunk['chunk_index'] for chunk in chunks if chunk['section_key'] == by_title['1.1. Khái niệm'])]
    assert call_stats['generated_summaries'] == 3

    calls_before = len(provider.calls)
    again, again_stats = summaries.build_section_summaries(sections, chunks, document_name='giao-trinh.pdf', own_words=stats['own_words'])
    assert len(provider.calls) == calls_before
    assert again_stats == {**call_stats, 'cached_summaries': 3, 'generated_summaries': 0}
    assert again == records


def test_hierarchical_ingestion_stores_children_and_summary_nodes_and_resumes(monkeypatch, tmp_path) -> None:
    active, staging = MemoryCollection(), MemoryCollection()
    monkeypatch.setattr(config, 'CHUNKING_MODE', 'hierarchical')
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'cache.sqlite3'))
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: active)
    monkeypatch.setattr(vector_store, 'chroma_staging_collection', lambda: staging)
    text, sections = inferred_document()
    monkeypatch.setattr(ingestion, 'extract_document', lambda *_a, **_k: SimpleNamespace(
        text=text, page_count=2, metadata={'parser': 'test', 'structure_source': 'inferred_heading', 'outline': sections},
    ))
    embedded: list[int] = []

    def embed(contents, _task):
        embedded.append(len(contents))
        return [axis(index) for index, _ in enumerate(contents)]

    monkeypatch.setattr(gemini, 'embed', embed)
    provider = FakeSummaryProvider()
    monkeypatch.setattr(gemini, 'generate_structured_content', provider)

    result = ingestion.process_document_content(b'x', 'giao-trinh.pdf', '5', '2', '40', 'pdf', 'application/pdf')
    info = result['ingestion']
    assert info['chunking_mode'] == 'hierarchical'
    assert info['summary_count'] == 3
    assert info['total_vectors'] == len(result['chunks']) + 3
    assert len([value for value in active.rows if value.startswith('5:40:')]) == info['total_vectors']
    summary_rows = [row for row in active.rows.values() if row['metadata'].get('node_type') == 'section_summary']
    assert len(summary_rows) == 3
    assert all(row['metadata']['chunk_index'] == -1 for row in summary_rows)
    summarized = [section for section in result['sections'] if section['summary']]
    assert {section['summary_vector_id'] for section in summarized} <= set(active.rows)
    leaf = next(section for section in summarized if section['title'] == '1.1. Khái niệm')
    assert leaf['summary_key_points'][0]['vector_ids'][0].startswith('5:40:')
    assert leaf['content_word_count'] == 520
    assert all(chunk['node_type'] == 'child' for chunk in result['chunks'])

    # A retry with the same source reuses staged embeddings and cached summaries.
    calls, embeds = len(provider.calls), len(embedded)
    for value in list(active.rows):
        del active.rows[value]
    retry = ingestion.process_document_content(b'x', 'giao-trinh.pdf', '5', '2', '41', 'pdf', 'application/pdf')
    assert len(provider.calls) == calls
    assert len(embedded) == embeds
    assert retry['ingestion']['summary_cached'] == 3
    assert retry['ingestion']['embedded_chunks'] == 0


def test_flat_mode_keeps_the_previous_chunking_and_metadata(monkeypatch) -> None:
    active, staging = MemoryCollection(), MemoryCollection()
    monkeypatch.setattr(config, 'CHUNKING_MODE', 'flat')
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: active)
    monkeypatch.setattr(vector_store, 'chroma_staging_collection', lambda: staging)
    text, sections = inferred_document()
    monkeypatch.setattr(ingestion, 'extract_document', lambda *_a, **_k: SimpleNamespace(
        text=text, page_count=2, metadata={'parser': 'test', 'structure_source': 'inferred_heading', 'outline': sections},
    ))
    monkeypatch.setattr(gemini, 'embed', lambda contents, _task: [axis(0) for _ in contents])
    monkeypatch.setattr(gemini, 'generate_structured_content', lambda *_a: pytest.fail('flat mode must not summarize'))

    result = ingestion.process_document_content(b'x', 'giao-trinh.pdf', '6', '2', '50', 'pdf', 'application/pdf')
    expected = attach_document_sections(chunk_text(text), sections)
    assert [chunk['content'] for chunk in result['chunks']] == [chunk['content'] for chunk in expected]
    assert result['ingestion']['chunking_mode'] == 'flat'
    assert result['ingestion']['summary_count'] == 0
    assert result['sections'] == sections
    assert all('node_type' not in row['metadata'] for row in active.rows.values())


# --- E. Topic retrieval: parent context with child citations -------------------------------
def child_row(collection: MemoryCollection, index: int, section: str, order: int, embedding: list[float], words: int = 150) -> str:
    vector_id = f'9:70:{index}'
    body = f'Đoạn {index} ' + ' '.join(['chữ'] * words)
    collection.rows[vector_id] = {
        'document': f'Section: {section}\n\n{body}',
        'embedding': embedding,
        'metadata': {
            'course_id': '3', 'document_id': '9', 'document_name': 'gt.pdf', 'source_locator': f'page {index + 1}',
            'source_start': '', 'source_end': '', 'page_start': index + 1, 'page_end': index + 1,
            'section_title': section, 'section_key': f'section-{order:04d}', 'heading_path': json.dumps([section]),
            'chunking_strategy': 'hierarchical-child-v1', 'content_hash': '', 'chunk_index': index, 'mime_type': 'application/pdf',
            'processing_run_id': '70', 'checkpoint_id': 'c', 'node_type': 'child', 'section_order': order,
            'section_level': 1, 'parent_section_key': '', 'body_start': len(f'Section: {section}\n\n'), 'overlap_chars': 0,
        },
    }
    return vector_id


def test_topic_retrieval_returns_bounded_parent_context_and_child_citations(monkeypatch) -> None:
    collection = MemoryCollection()
    weak = [0.2] + [0.0] * 767
    for index in range(10):
        child_row(collection, index, 'Quy luật lượng chất', 1, axis(5) if index == 6 else axis(100 + index))
    for index in range(10, 13):
        child_row(collection, index, 'Ý thức', 2, axis(7) if index == 11 else weak)
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: collection)
    monkeypatch.setattr(config, 'PARENT_CONTEXT_SECTION_CHARS', 4 * 1000)
    monkeypatch.setattr(config, 'PARENT_CONTEXT_TOTAL_CHARS', 20000)
    query = [0.0] * 768
    query[5], query[7] = 1.0, 0.6

    result = retrieval.search_collection(SearchRequest(course_id=3, query='lượng chất', top_k=5), query_vector=query)

    assert result['context_mode'] == 'parent_section'
    first_section = [match for match in result['matches'] if match['section_key'] == 'section-0001']
    ids = [match['vector_id'] for match in first_section]
    # The long section is windowed around the hit (chunk 6), contiguous and in reading order.
    assert '9:70:6' in ids and len(ids) < 10
    indexes = [int(value.rsplit(':', 1)[1]) for value in ids]
    assert indexes == list(range(min(indexes), max(indexes) + 1))
    hit = next(match for match in first_section if match['vector_id'] == '9:70:6')
    assert hit['is_hit'] and hit['similarity'] > 0.5
    # Neighbours are context; when Chroma also returned them as (weak) candidates they keep that score.
    assert all((match.get('similarity') or 0) < 0.5 for match in first_section if match['vector_id'] != '9:70:6')
    # The short section is returned whole as context of its hit.
    assert [match['vector_id'] for match in result['matches'] if match['section_key'] == 'section-0002'] == ['9:70:10', '9:70:11', '9:70:12']
    assert result['hits'][0]['vector_id'] == '9:70:6'
    # Every context entry is a real child vector ID, so citations stay verifiable.
    assert all(match['vector_id'] in collection.rows for match in result['matches'])


def test_summary_hit_routes_a_broad_query_to_its_section_without_becoming_evidence(monkeypatch) -> None:
    collection = MemoryCollection()
    for index in range(3):
        child_row(collection, index, 'Chương 3', 4, axis(200 + index))
    collection.rows['9:70:s:4'] = {
        'document': 'Section: Chương 3\n\nTóm tắt: tổng quan chương 3', 'embedding': axis(9),
        'metadata': {**collection.rows['9:70:0']['metadata'], 'node_type': 'section_summary', 'chunk_index': -1},
    }
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: collection)
    result = retrieval.search_collection(SearchRequest(course_id=3, query='tổng quan chương 3', top_k=5), query_vector=axis(9))

    assert [match['vector_id'] for match in result['matches']] == ['9:70:0', '9:70:1', '9:70:2']
    assert result['best_summary_similarity'] == pytest.approx(1.0)
    assert result['matches'][0]['section_summary_similarity'] == pytest.approx(1.0)
    assert all(':s:' not in match['vector_id'] for match in result['matches'])
    scope = retrieval.document_collection_matches(3, [9])
    assert all(match.get('node_type') == 'child' for match in scope)


def test_section_window_returns_whole_section_when_it_fits() -> None:
    children = [{'content': 'Section: A\n\n' + 'x' * 100, 'body_start': 12, 'overlap_chars': 0} for _ in range(4)]
    assert retrieval.section_window(children, [2], 1000) == children
    window = retrieval.section_window(children, [3, 0], 250)
    assert window == children[2:4]


# --- F. Whole document: summary tree with map-reduce fallback ------------------------------
def scope_with_summaries(collection: MemoryCollection, include_second_summary: bool = True) -> list[dict]:
    child_row(collection, 0, 'CHƯƠNG 1: NHẬP MÔN', 1, axis(1))
    child_row(collection, 1, 'CHƯƠNG 1: NHẬP MÔN', 1, axis(2))
    child_row(collection, 2, 'CHƯƠNG 2: CUNG CẦU', 2, axis(3))
    for order, title, vector_ids in [(1, 'CHƯƠNG 1: NHẬP MÔN', ['9:70:1']), (2, 'CHƯƠNG 2: CUNG CẦU', ['9:70:2'])]:
        if order == 2 and not include_second_summary:
            continue
        collection.rows[f'9:70:s:{order}'] = {
            'document': f'Section: {title}\n\nTóm tắt: ...', 'embedding': axis(50 + order),
            'metadata': {
                **collection.rows[f'9:70:{order}']['metadata'], 'node_type': 'section_summary', 'chunk_index': -1,
                'key_points': json.dumps([{'text': f'Ý chính {order}', 'vector_ids': vector_ids}], ensure_ascii=False),
            },
        }
    return retrieval.document_collection_matches(3, [9])


def test_whole_document_outline_uses_the_summary_tree_without_provider_calls(monkeypatch) -> None:
    collection = MemoryCollection()
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: collection)
    matches = scope_with_summaries(collection)
    monkeypatch.setattr(document_outline.grounding, 'grounded_generation_cached', lambda *_a, **_k: pytest.fail('map stage must not run'))

    outline, evidence, meta = document_outline.build_whole_document_outline(
        topic='Toàn bộ', difficulty='medium', depth=4, matches=matches,
    )
    assert meta['outline_source'] == 'section_summaries'
    assert meta['batch_count'] == 0
    assert meta['canonical_branches'] == ['CHƯƠNG 1: NHẬP MÔN', 'CHƯƠNG 2: CUNG CẦU']
    assert [match['vector_id'] for match in evidence] == ['9:70:1', '9:70:2']
    assert '- [Evidence 1] CHƯƠNG 1: NHẬP MÔN' in outline
    assert '  - [Evidence 1] Ý chính 1' in outline
    assert '- [Evidence 2] Ý chính 2' in outline


def test_whole_document_outline_falls_back_to_map_reduce_when_a_summary_is_missing(monkeypatch) -> None:
    collection = MemoryCollection()
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: collection)
    matches = scope_with_summaries(collection, include_second_summary=False)
    calls: list[str] = []

    def map_stage(_instruction, _schema, stage, *_a, **_k):
        calls.append(stage)
        return {'title': 'Outline', 'description': '', 'items': [{'path': ['Nhánh'], 'citation_indexes': [1]}, {'path': ['Nhánh', 'Ý'], 'citation_indexes': [2]}]}, False, False

    monkeypatch.setattr(document_outline.grounding, 'grounded_generation_cached', map_stage)
    _, evidence, meta = document_outline.build_whole_document_outline(
        topic='Toàn bộ', difficulty='medium', depth=4, matches=matches,
    )
    assert meta['outline_source'] == 'map_reduce'
    assert calls == ['document-outline-map-1']
    assert evidence


# --- Follow-up fixes: repeated headings, front matter, table of contents, chapter labels ------
def chapters_with_exercises() -> str:
    return (
        '[Page 1]\nCĂN BẢN KINH TẾ VI MÔ\nDUY TAN UNIVERSITY\nMỤC LỤC\n'
        'CHƯƠNG 1: NHẬP MÔN ........................ 2\n'
        'CHƯƠNG 2: CUNG CẦU ......................... 4\n\n'
        '[Page 2]\nCHƯƠNG 1: NHẬP MÔN\n' + sentences('Nhập môn', 12) + '\n'
        'BÀI TẬP\n' + sentences('Bài tập một', 10) + '\n'
        'INPUT OUT PUT\n' + sentences('Bảng một', 8) + '\n'
        'INPUT OUT PUT\n' + sentences('Bảng hai', 8) + '\n\n'
        '[Page 4]\nCHƯƠNG 2: CUNG CẦU\n' + sentences('Cung cầu', 12) + '\n'
        'BÀI TẬP\n' + sentences('Bài tập hai', 10)
    )


def test_repeated_exercise_headings_become_one_section_per_chapter() -> None:
    text = chapters_with_exercises()
    sections = infer_document_outline(text, final_page=4)
    paths = [' > '.join(section['heading_path']) for section in sections]
    assert 'CHƯƠNG 1: NHẬP MÔN > BÀI TẬP' in paths
    assert 'CHƯƠNG 2: CUNG CẦU > BÀI TẬP' in paths
    # A label repeated inside one chapter (a table header) stays a single section.
    assert sum(path.endswith('INPUT OUT PUT') for path in paths) == 1
    # Cover lines before the first chapter are not sections.
    assert not any('DUY TAN' in path or 'CĂN BẢN' in path for path in paths)

    chunks, _ = hierarchical_chunk_text(text, sections, 'inferred_heading', min_section_words=20)
    by_key = {section['section_key']: ' > '.join(section['heading_path']) for section in sections}
    for chunk in chunks:
        body = chunk['content'][chunk['body_start']:]
        if 'Bài tập hai' in body:
            assert by_key[chunk['section_key']] == 'CHƯƠNG 2: CUNG CẦU > BÀI TẬP'
        if 'Bài tập một' in body:
            assert by_key[chunk['section_key']] == 'CHƯƠNG 1: NHẬP MÔN > BÀI TẬP'


def test_table_of_contents_lines_are_not_embedded_as_child_chunks() -> None:
    text = chapters_with_exercises()
    sections = infer_document_outline(text, final_page=4)
    chunks, _ = hierarchical_chunk_text(text, sections, 'inferred_heading')
    assert chunks
    assert not any('......' in chunk['content'] for chunk in chunks)


def test_bookmark_chapter_label_printed_on_the_page_is_restored() -> None:
    from rag_pipeline import label_bookmark_chapters

    text = (
        '[Page 3]\nPHÂN BỐ THỜI GIAN\nCHƯƠNG I\nTRIẾT HỌC VÀ V AI TRÒ CỦA TRIẾT HỌC\nTRONG ĐỜI SỐNG XÃ HỘI\nNội dung.\n\n'
        '[Page 9]\nCHƯƠNG 2\nCHỦ NGHĨA DUY VẬT BIỆN CHỨNG\nNội dung.'
    )
    sections = [
        {**bookmark(1, 'TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC TRONG ĐỜI SỐNG XÃ HỘI', 3), 'heading_path': ['x']},
        {**bookmark(2, 'CHƯƠNG 2: CHỦ NGHĨA DUY VẬT BIỆN CHỨNG', 9), 'heading_path': ['y']},
    ]
    labelled = label_bookmark_chapters(text, sections, 10)
    assert labelled[0]['title'] == 'CHƯƠNG I: TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC TRONG ĐỜI SỐNG XÃ HỘI'
    assert labelled[0]['heading_path'] == [labelled[0]['title']]
    # The label line and the wrapped title lines are headings, not chunk content.
    chunks, stats = hierarchical_chunk_text(text, labelled, 'pdf_bookmark')
    assert stats['anchored_sections'] == 2
    assert not any('CHƯƠNG I' in chunk['content'][chunk['body_start']:] for chunk in chunks)


def test_out_of_range_summary_citations_are_dropped_instead_of_failing_the_document(monkeypatch, tmp_path) -> None:
    """Gemini kept citing a Source outside 1..N for one section (Toán rời rạc, 11/11/2026)."""
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'cache.sqlite3'))
    calls: list[str] = []

    def provider(instruction, schema, stage):
        calls.append(stage)
        return SimpleNamespace(text=json.dumps({
            'summary': 'Tóm tắt chỉ từ nội dung mục.',
            'key_points': [
                {'text': 'Ý có nguồn đúng.', 'citation_indexes': [1, 99]},
                {'text': 'Ý chỉ có nguồn sai.', 'citation_indexes': [42]},
            ],
        }))

    monkeypatch.setattr(gemini, 'generate_structured_content', provider)
    text, sections = inferred_document()
    chunks, stats = hierarchical_chunk_text(text, sections, 'inferred_heading')

    records, call_stats = summaries.build_section_summaries(sections, chunks, document_name='gt.pdf', own_words=stats['own_words'])

    leaf = next(record for key, record in records.items() if next(s for s in sections if s['section_key'] == key)['title'] == '1.1. Khái niệm')
    first_own = next(chunk['chunk_index'] for chunk in chunks if chunk['section_key'] == next(s['section_key'] for s in sections if s['title'] == '1.1. Khái niệm'))
    # Valid citations survive, out-of-range ones are dropped, never re-mapped to another source.
    assert leaf['key_points'] == [
        {'text': 'Ý có nguồn đúng.', 'chunk_indexes': [first_own]},
        {'text': 'Ý chỉ có nguồn sai.', 'chunk_indexes': []},
    ]
    assert call_stats['citation_repairs'] >= 1
    assert 'section-summary-lenient' in calls


def test_entries_nested_under_a_dropped_top_level_bookmark_rejoin_the_chapter() -> None:
    # The real Triết học file nests "B. NỘI DUNG", "I. …", "II. …" under the sentence "Phương pháp: …",
    # a top-level bookmark that is dropped; they used to become orphans outside chapter I.
    entries = [
        bookmark(1, 'TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC TRONG ĐỜI SỐNG XÃ HỘI', 3),
        bookmark(2, 'Phương pháp: Thuyết trình, vấn đáp, làm việc nhóm trong suốt buổi học', 3),
        bookmark(3, 'I. TRIẾT HỌC VÀ VẤN ĐỀ CƠ BẢN CỦA TRIẾT HỌC', 3, 2, 2),
        bookmark(4, '1. Khái lược về triết học', 4, 3, 3),
        bookmark(5, 'II. TRIẾT HỌC MÁC - LÊNIN', 21, 2, 2),
        bookmark(6, 'CHƯƠNG 2: CHỦ NGHĨA DUY VẬT BIỆN CHỨNG', 30),
        bookmark(7, 'I. VẬT CHẤT VÀ Ý THỨC', 31, 2, 6),
    ]
    cleaned, report = clean_pdf_bookmarks(entries, 40)

    assert report['decision'] == 'accepted' and report['dropped_by_reason'] == {'sentence_like': 1}
    by_title = {section['title']: section for section in cleaned}
    chapter_one = by_title['TRIẾT HỌC VÀ VAI TRÒ CỦA TRIẾT HỌC TRONG ĐỜI SỐNG XÃ HỘI']
    assert by_title['I. TRIẾT HỌC VÀ VẤN ĐỀ CƠ BẢN CỦA TRIẾT HỌC']['parent_key'] == chapter_one['section_key']
    assert by_title['II. TRIẾT HỌC MÁC - LÊNIN']['parent_key'] == chapter_one['section_key']
    assert by_title['1. Khái lược về triết học']['heading_path'][0] == chapter_one['title']
