"""Resumable document ingestion: parse, chunk, embed into staging, promote, finalize."""
from __future__ import annotations

import hashlib
import json
import threading
from typing import Any

from app import config
from app.services import gemini, vector_store
from app.services.vector_store import chunk_metadata
from rag_pipeline import PipelineError, attach_document_sections, chunk_text, extract_document

# This process-local registry prevents a disconnected Laravel request and a manual retry from
# embedding the same document concurrently. The current deployment intentionally runs one AI worker.
DOCUMENT_PROCESSING_LOCK = threading.Lock()
ACTIVE_DOCUMENT_PROCESSING: dict[str, str] = {}


def acquire_document_processing(document_id: str, processing_run_id: str) -> bool:
    with DOCUMENT_PROCESSING_LOCK:
        if document_id in ACTIVE_DOCUMENT_PROCESSING:
            return False
        ACTIVE_DOCUMENT_PROCESSING[document_id] = processing_run_id
        return True


def release_document_processing(document_id: str, processing_run_id: str) -> None:
    with DOCUMENT_PROCESSING_LOCK:
        if ACTIVE_DOCUMENT_PROCESSING.get(document_id) == processing_run_id:
            ACTIVE_DOCUMENT_PROCESSING.pop(document_id, None)


def document_processing_status(document_id: str) -> dict[str, Any]:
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
    extracted = extract_document(content, extension, max_pages=max_pages)
    sections = extracted.metadata.get('outline') or []
    chunks = attach_document_sections(chunk_text(extracted.text), sections)
    if not chunks:
        raise PipelineError('NO_CHUNKS_CREATED', 'No chunks could be created from the extracted text.', 'chunking')

    # The checkpoint is stable across manual retries but changes when source text, chunking output,
    # page scope or embedding model changes. Completed batches can therefore be reused safely.
    checkpoint_material = json.dumps({
        'document_id': str(document_id),
        'embedding_model': config.EMBEDDING_MODEL,
        'max_pages': max_pages,
        'chunk_hashes': [chunk['content_hash'] for chunk in chunks],
    }, sort_keys=True, separators=(',', ':'))
    checkpoint_id = hashlib.sha256(checkpoint_material.encode('utf-8')).hexdigest()
    staging_ids = [f'stage:{document_id}:{checkpoint_id[:20]}:{chunk["chunk_index"]}' for chunk in chunks]
    vector_ids = [f'{document_id}:{processing_run_id}:{chunk["chunk_index"]}' for chunk in chunks]
    staging = vector_store.chroma_staging_collection()

    try:
        # Remove checkpoints produced from an obsolete source/config while preserving this retry's batches.
        staged_for_document = staging.get(where={'document_id': str(document_id)}, include=['metadatas'])
        expected_staging_ids = set(staging_ids)
        stale_ids = [value for value in staged_for_document.get('ids', []) if value not in expected_staging_ids]
        if stale_ids:
            staging.delete(ids=stale_ids)

        staged_result = staging.get(ids=staging_ids, include=['metadatas'])
        existing_staging_ids = set(staged_result.get('ids', []))
        reused_chunks = len(existing_staging_ids)
        embedded_chunks = 0
        for offset in range(0, len(chunks), config.EMBEDDING_BATCH_SIZE):
            batch_chunks = chunks[offset:offset + config.EMBEDDING_BATCH_SIZE]
            batch_staging_ids = staging_ids[offset:offset + config.EMBEDDING_BATCH_SIZE]
            missing = [
                (chunk, staging_id)
                for chunk, staging_id in zip(batch_chunks, batch_staging_ids)
                if staging_id not in existing_staging_ids
            ]
            if not missing:
                continue
            missing_vectors = gemini.embed([chunk['content'] for chunk, _ in missing], 'RETRIEVAL_DOCUMENT')
            missing_chunks = [chunk for chunk, _ in missing]
            missing_ids = [staging_id for _, staging_id in missing]
            staging.upsert(
                ids=missing_ids,
                documents=[chunk['content'] for chunk in missing_chunks],
                embeddings=missing_vectors,
                metadatas=[chunk_metadata(
                    chunk, course_id=course_id, document_id=document_id,
                    filename=filename, mime_type=mime_type, checkpoint_id=checkpoint_id,
                ) for chunk in missing_chunks],
            )
            existing_staging_ids.update(missing_ids)
            embedded_chunks += len(missing_ids)

        completed = staging.get(ids=staging_ids, include=['documents', 'metadatas', 'embeddings'])
        completed_ids = completed.get('ids', [])
        if len(completed_ids) != len(chunks):
            raise PipelineError('STAGING_INCOMPLETE', 'Not all document chunks reached the staging checkpoint.', 'embedding', 503)
        staged_by_id = {
            value: {
                'document': completed['documents'][index],
                'embedding': completed['embeddings'][index],
            }
            for index, value in enumerate(completed_ids)
        }
        ordered_documents = [staged_by_id[value]['document'] for value in staging_ids]
        ordered_embeddings = [staged_by_id[value]['embedding'] for value in staging_ids]
        metadatas = [chunk_metadata(
            chunk, course_id=course_id, document_id=document_id, filename=filename,
            mime_type=mime_type, processing_run_id=processing_run_id, checkpoint_id=checkpoint_id,
        ) for chunk in chunks]
        # Active vectors are written only after every staged chunk exists. Older active vectors stay
        # searchable until Laravel commits MySQL artifacts and calls the finalize endpoint.
        vector_store.chroma_collection().upsert(ids=vector_ids, documents=ordered_documents, embeddings=ordered_embeddings, metadatas=metadatas)
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_UPSERT_FAILED', 'ChromaDB could not store the document chunks.', 'vectorizing', 503) from exc

    response_chunks = []
    for chunk, vector_id in zip(chunks, vector_ids):
        response_chunks.append({**chunk, 'vector_id': vector_id, 'dimensions': 768})
    return {
        'extraction': {'normalized_text': extracted.text, 'character_count': len(extracted.text), 'page_count': extracted.page_count, 'metadata': extracted.metadata},
        'sections': sections,
        'chunks': response_chunks,
        'embedding_model': config.EMBEDDING_MODEL,
        'vector_store': {'provider': 'chromadb', 'collection': config.COLLECTION_NAME},
        'ingestion': {
            'checkpoint_id': checkpoint_id,
            'staging_collection': config.STAGING_COLLECTION_NAME,
            'total_chunks': len(chunks),
            'reused_chunks': reused_chunks,
            'embedded_chunks': embedded_chunks,
        },
    }


def finalize_document_ingestion(document_id: int, processing_run_id: int, checkpoint_id: str) -> dict[str, Any]:
    """Retire prior active versions only after Laravel has committed the new run."""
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
