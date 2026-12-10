"""Resumable document ingestion: parse, chunk, embed into staging, promote, finalize."""
from __future__ import annotations

import hashlib
import json
import threading
from typing import Any

from app import config
from app.services import gemini, ocr, slide_outline, summaries, vector_store
from app.services.vector_store import chunk_metadata
from rag_pipeline import (
    PipelineError, attach_document_sections, chunk_text, document_title, extract_document,
    hierarchical_chunk_text, whole_document_section,
)

# This process-local registry prevents a disconnected Laravel request and a manual retry from
# embedding the same document concurrently. The current deployment intentionally runs one AI worker.
DOCUMENT_PROCESSING_LOCK = threading.Lock()
ACTIVE_DOCUMENT_PROCESSING: dict[str, str] = {}


def acquire_document_processing(document_id: str, processing_run_id: str) -> bool:
    """Đăng ký khóa xử lý trong bộ nhớ tiến trình để ngăn xử lý trùng lặp cùng một tài liệu."""
    with DOCUMENT_PROCESSING_LOCK:
        if document_id in ACTIVE_DOCUMENT_PROCESSING:
            return False
        ACTIVE_DOCUMENT_PROCESSING[document_id] = processing_run_id
        return True


def release_document_processing(document_id: str, processing_run_id: str) -> None:
    """Giải phóng khóa xử lý của tài liệu khi đúng lượt chạy hiện tại hoàn tất hoặc gặp lỗi."""
    with DOCUMENT_PROCESSING_LOCK:
        if ACTIVE_DOCUMENT_PROCESSING.get(document_id) == processing_run_id:
            ACTIVE_DOCUMENT_PROCESSING.pop(document_id, None)


def document_processing_status(document_id: str) -> dict[str, Any]:
    """Trả về trạng thái hiện tại xem tài liệu có đang được AI xử lý hay không."""
    with DOCUMENT_PROCESSING_LOCK:
        active_run_id = ACTIVE_DOCUMENT_PROCESSING.get(document_id)
    return {
        'document_id': int(document_id),
        'active': active_run_id is not None,
        'processing_run_id': int(active_run_id) if active_run_id is not None else None,
    }


def process_locked_document_content(
    content: bytes,
    filename: str,
    document_id: str,
    course_id: str,
    processing_run_id: str,
    extension: str,
    mime_type: str,
    max_pages: int | None = None,
) -> dict[str, Any]:
    """Giữ khóa xử lý cho tài liệu rồi thực thi toàn bộ quy trình nạp nội dung và tạo vector."""
    if not acquire_document_processing(document_id, processing_run_id):
        raise PipelineError(
            'DOCUMENT_PROCESSING_IN_PROGRESS',
            'This document already has an active AI processing request.',
            'processing',
            409,
        )
    try:
        return process_document_content(
            content, filename, document_id, course_id, processing_run_id, extension, mime_type, max_pages,
        )
    finally:
        release_document_processing(document_id, processing_run_id)


def process_document_content(
    content: bytes,
    filename: str,
    document_id: str,
    course_id: str,
    processing_run_id: str,
    extension: str,
    mime_type: str,
    max_pages: int | None = None,
) -> dict[str, Any]:
    """Trích xuất văn bản, phân đoạn, nhúng vector vào staging, tóm tắt mục và đưa vào collection chính."""
    usage_before = gemini.usage_snapshot()
    hierarchical = config.CHUNKING_MODE != 'flat'
    extracted = extract_document(
        content, extension, max_pages=max_pages,
        ocr=ocr.read_pdf_pages if config.OCR_ENABLED else None,
        ocr_min_chars=config.OCR_MIN_CHARS, ocr_engine=config.GENERATION_MODEL,
    )
    sections = extracted.metadata.get('outline') or []
    slide_titles = extracted.metadata.pop('slide_titles', None) or []
    guessed_from_slides = extracted.metadata.get('slide_deck') and extracted.metadata.get('structure_source') == 'inferred_heading'
    if hierarchical and (not sections or guessed_from_slides):
        # Slides without bookmarks: chapters and sections from the slide titles (S9).
        sections = slide_outline.build_slide_outline(slide_titles, extracted.page_count) if slide_titles else []
        if sections:
            extracted.metadata.update(outline=sections, structure_source='slide_outline')
        else:
            # No headings, or headings guessed from slide text: the document is one section named after the file.
            sections = whole_document_section(document_title(filename), extracted.page_count)
            extracted.metadata.update(outline=sections, structure_source='document')
    chunk_stats: dict[str, Any] = {}
    if hierarchical:
        chunks, chunk_stats = hierarchical_chunk_text(
            extracted.text, sections, str(extracted.metadata.get('structure_source') or 'unstructured'),
            target_words=config.CHILD_TARGET_WORDS, max_words=config.CHILD_MAX_WORDS,
            overlap_words=config.CHILD_OVERLAP_WORDS, min_section_words=config.SECTION_MIN_WORDS,
        )
    else:
        chunks = attach_document_sections(chunk_text(extracted.text), sections)
    if not chunks:
        raise PipelineError('NO_CHUNKS_CREATED', 'No chunks could be created from the extracted text.', 'chunking')

    # The checkpoint is stable across manual retries but changes when source text, chunking output,
    # page scope or embedding model changes. Completed batches can therefore be reused safely.
    checkpoint_fields: dict[str, Any] = {
        'document_id': str(document_id),
        'embedding_model': config.EMBEDDING_MODEL,
        'max_pages': max_pages,
        'chunk_hashes': [chunk['content_hash'] for chunk in chunks],
    }
    if hierarchical:
        checkpoint_fields['chunking_mode'] = 'hierarchical'
    checkpoint_material = json.dumps(checkpoint_fields, sort_keys=True, separators=(',', ':'))
    checkpoint_id = hashlib.sha256(checkpoint_material.encode('utf-8')).hexdigest()
    staging_prefix = f'stage:{document_id}:{checkpoint_id[:20]}:'
    staging_ids = [f'{staging_prefix}{chunk["chunk_index"]}' for chunk in chunks]
    vector_ids = [f'{document_id}:{processing_run_id}:{chunk["chunk_index"]}' for chunk in chunks]
    staging = vector_store.chroma_staging_collection()

    def stage_embeddings(items: list[tuple[str, dict[str, Any]]]) -> tuple[int, int]:
        """Nhúng vector cho các cặp (staging_id, node) chưa có trong staging và trả về số lượng (tái sử dụng, mới nhúng)."""
        ids = [staging_id for staging_id, _ in items]
        existing = set(staging.get(ids=ids, include=['metadatas']).get('ids', [])) if ids else set()
        reused, embedded = len(existing), 0
        for offset in range(0, len(items), config.EMBEDDING_BATCH_SIZE):
            missing = [
                (staging_id, node) for staging_id, node in items[offset:offset + config.EMBEDDING_BATCH_SIZE]
                if staging_id not in existing
            ]
            if not missing:
                continue
            missing_vectors = gemini.embed([node['content'] for _, node in missing], 'RETRIEVAL_DOCUMENT')
            staging.upsert(
                ids=[staging_id for staging_id, _ in missing],
                documents=[node['content'] for _, node in missing],
                embeddings=missing_vectors,
                metadatas=[chunk_metadata(
                    node, course_id=course_id, document_id=document_id,
                    filename=filename, mime_type=mime_type, checkpoint_id=checkpoint_id,
                ) for _, node in missing],
            )
            existing.update(staging_id for staging_id, _ in missing)
            embedded += len(missing)
        return reused, embedded

    summary_nodes: list[dict[str, Any]] = []
    summary_stats: dict[str, int] = {}
    try:
        # Remove checkpoints produced from an obsolete source/config while preserving this retry's batches
        # (child chunks and section summaries of the same checkpoint).
        staged_for_document = staging.get(where={'document_id': str(document_id)}, include=['metadatas'])
        expected_staging_ids = set(staging_ids)
        stale_ids = [
            value for value in staged_for_document.get('ids', [])
            if value not in expected_staging_ids and not value.startswith(f'{staging_prefix}s:')
        ]
        if stale_ids:
            staging.delete(ids=stale_ids)

        reused_chunks, embedded_chunks = stage_embeddings(list(zip(staging_ids, chunks)))

        if hierarchical and sections:
            # Summaries run after child embeddings are staged: a provider failure here keeps the
            # embedded batches and the cached summaries, so a retry only redoes the missing work.
            summary_records, summary_stats = summaries.build_section_summaries(
                sections, chunks, document_name=filename, own_words=chunk_stats.get('own_words'),
            )
            vector_by_index = {int(chunk['chunk_index']): vector_id for chunk, vector_id in zip(chunks, vector_ids)}
            for section in sections:
                record = summary_records.get(section['section_key'])
                if record is None:
                    continue
                key_points = [{
                    'text': point['text'],
                    'vector_ids': [vector_by_index[index] for index in point['chunk_indexes'] if index in vector_by_index],
                } for point in record['key_points']]
                text = summaries.summary_content(section, record['summary'])
                summary_nodes.append({
                    'chunk_index': -1,
                    'content': text,
                    'source_locator': section.get('source_locator'),
                    'source_start': section.get('source_locator'),
                    'source_end': section.get('source_locator'),
                    'page_start': section.get('page_start'),
                    'page_end': section.get('page_end'),
                    'section_key': section['section_key'],
                    'section_title': section['title'],
                    'heading_path': section.get('heading_path') or [section['title']],
                    'section_order': section['order_index'],
                    'section_level': section['level'],
                    'parent_section_key': section.get('parent_key'),
                    'node_type': 'section_summary',
                    'chunking_strategy': summaries.SUMMARY_STRATEGY,
                    'content_hash': hashlib.sha256(text.encode('utf-8')).hexdigest(),
                    'key_points': key_points,
                    'summary': record['summary'],
                    'summary_hash': record['summary_hash'],
                    'summary_source': record['summary_source'],
                    'vector_id': f'{document_id}:{processing_run_id}:s:{section["order_index"]}',
                    # The text hash keeps a regenerated summary from reusing a stale staged embedding.
                    'staging_id': f'{staging_prefix}s:{section["order_index"]}:{hashlib.sha256(text.encode("utf-8")).hexdigest()[:12]}',
                })
            summary_reused, summary_embedded = stage_embeddings([(node['staging_id'], node) for node in summary_nodes])
            reused_chunks += summary_reused
            embedded_chunks += summary_embedded

        all_staging_ids = staging_ids + [node['staging_id'] for node in summary_nodes]
        all_nodes = chunks + summary_nodes
        all_vector_ids = vector_ids + [node['vector_id'] for node in summary_nodes]
        completed = staging.get(ids=all_staging_ids, include=['documents', 'metadatas', 'embeddings'])
        completed_ids = completed.get('ids', [])
        if len(completed_ids) != len(all_staging_ids):
            raise PipelineError('STAGING_INCOMPLETE', 'Not all document chunks reached the staging checkpoint.', 'embedding', 503)
        staged_by_id = {
            value: {
                'document': completed['documents'][index],
                'embedding': completed['embeddings'][index],
            }
            for index, value in enumerate(completed_ids)
        }
        ordered_documents = [staged_by_id[value]['document'] for value in all_staging_ids]
        ordered_embeddings = [staged_by_id[value]['embedding'] for value in all_staging_ids]
        metadatas = [chunk_metadata(
            node, course_id=course_id, document_id=document_id, filename=filename,
            mime_type=mime_type, processing_run_id=processing_run_id, checkpoint_id=checkpoint_id,
        ) for node in all_nodes]
        # Active vectors are written only after every staged chunk exists. Older active vectors stay
        # searchable until Laravel commits MySQL artifacts and calls the finalize endpoint.
        vector_store.chroma_collection().upsert(ids=all_vector_ids, documents=ordered_documents, embeddings=ordered_embeddings, metadatas=metadatas)
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_UPSERT_FAILED', 'ChromaDB could not store the document chunks.', 'vectorizing', 503) from exc

    response_chunks = []
    for chunk, vector_id in zip(chunks, vector_ids):
        response_chunks.append({**chunk, 'vector_id': vector_id, 'dimensions': 768})
    response_sections = sections
    if hierarchical:
        nodes_by_key = {node['section_key']: node for node in summary_nodes}
        own_words = chunk_stats.get('own_words') or {}
        response_sections = []
        for section in sections:
            node = nodes_by_key.get(section['section_key'])
            response_sections.append({
                **section,
                'content_word_count': int(own_words.get(section['section_key'], 0)),
                'summary': node['summary'] if node else None,
                'summary_hash': node['summary_hash'] if node else None,
                'summary_source': node['summary_source'] if node else None,
                'summary_key_points': node['key_points'] if node else None,
                'summary_vector_id': node['vector_id'] if node else None,
            })
    usage = gemini.usage_since(usage_before)
    return {
        'extraction': {'normalized_text': extracted.text, 'character_count': len(extracted.text), 'page_count': extracted.page_count, 'metadata': extracted.metadata},
        'sections': response_sections,
        'chunks': response_chunks,
        'embedding_model': config.EMBEDDING_MODEL,
        'vector_store': {'provider': 'chromadb', 'collection': config.COLLECTION_NAME},
        'ingestion': {
            'checkpoint_id': checkpoint_id,
            'staging_collection': config.STAGING_COLLECTION_NAME,
            'total_chunks': len(chunks),
            'reused_chunks': reused_chunks,
            'embedded_chunks': embedded_chunks,
            'chunking_mode': 'hierarchical' if hierarchical else 'flat',
            'summary_count': len(summary_nodes),
            'summary_generated': int(summary_stats.get('generated_summaries', 0)),
            'summary_cached': int(summary_stats.get('cached_summaries', 0)),
            'total_vectors': len(chunks) + len(summary_nodes),
            'provider_usage': usage,
        },
    }


def finalize_document_ingestion(document_id: int, processing_run_id: int, checkpoint_id: str) -> dict[str, Any]:
    """Xóa các vector phiên bản cũ và dữ liệu staging sau khi Laravel đã lưu thành công lượt xử lý mới."""
    try:
        active = vector_store.chroma_collection()
        current_ids = set(active.get(where={'$and': [
            {'document_id': str(document_id)},
            {'processing_run_id': str(processing_run_id)},
        ]}, include=['metadatas']).get('ids', []))
        all_document_ids = active.get(where={'document_id': str(document_id)}, include=['metadatas']).get('ids', [])
        stale_active_ids = [value for value in all_document_ids if value not in current_ids]
        if stale_active_ids:
            active.delete(ids=stale_active_ids)
        vector_store.chroma_staging_collection().delete(where={'$and': [
            {'document_id': str(document_id)},
            {'checkpoint_id': checkpoint_id},
        ]})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('INGESTION_FINALIZE_FAILED', 'ChromaDB could not finalize the document ingestion.', 'cleanup', 503) from exc
    return {
        'finalized': True,
        'document_id': document_id,
        'processing_run_id': processing_run_id,
        'checkpoint_id': checkpoint_id,
        'retired_vector_count': len(stale_active_ids),
    }
