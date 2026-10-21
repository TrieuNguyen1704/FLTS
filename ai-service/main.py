from __future__ import annotations

import hashlib
import json
import logging
import os
import re
import threading
import time
from datetime import datetime, timezone
from typing import Annotated, Any, Literal

import chromadb
from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.responses import JSONResponse
from google import genai
from google.genai import types
from fsrs import Card as FsrsCard, Rating as FsrsRating, Scheduler as FsrsScheduler
from pydantic import BaseModel, Field
from starlette.concurrency import run_in_threadpool

from rag_pipeline import PipelineError, chunk_text, extract_document

APP = FastAPI(title='FLTS AI Service', version='0.2.0')
# Keep the conventional ASGI export expected by the Docker uvicorn command.
app = APP
# Uvicorn configures this logger in the container, so provider failures are retained for operators without reaching browsers.
LOGGER = logging.getLogger('uvicorn.error')
COLLECTION_NAME = os.getenv('CHROMA_COLLECTION', 'flts_document_chunks')
STAGING_COLLECTION_NAME = os.getenv('CHROMA_STAGING_COLLECTION', f'{COLLECTION_NAME}_staging')
EMBEDDING_MODEL = os.getenv('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-2')
GENERATION_MODEL = os.getenv('GEMINI_GENERATION_MODEL', 'gemini-3.5-flash-lite')
EMBEDDING_BATCH_SIZE = int(os.getenv('GEMINI_EMBEDDING_BATCH_SIZE', '40'))
EMBEDDING_MAX_RETRIES = int(os.getenv('GEMINI_EMBEDDING_MAX_RETRIES', '4'))
EMBEDDING_RETRY_BASE_SECONDS = float(os.getenv('GEMINI_EMBEDDING_RETRY_BASE_SECONDS', '5'))
EMBEDDING_RETRY_MAX_SECONDS = float(os.getenv('GEMINI_EMBEDDING_RETRY_MAX_SECONDS', '60'))
# Interactive retrieval/evidence must respond promptly. Long retries are reserved for the queue worker.
EMBEDDING_QUERY_MAX_RETRIES = int(os.getenv('GEMINI_QUERY_MAX_RETRIES', '1'))
# This process-local registry prevents a disconnected Laravel request and a manual retry from
# embedding the same document concurrently. The current deployment intentionally runs one AI worker.
DOCUMENT_PROCESSING_LOCK = threading.Lock()
ACTIVE_DOCUMENT_PROCESSING: dict[str, str] = {}


@APP.exception_handler(PipelineError)
async def pipeline_error_handler(_, exc: PipelineError) -> JSONResponse:
    LOGGER.warning('RAG pipeline error code=%s stage=%s status=%s', exc.code, exc.stage, exc.status_code)
    return JSONResponse(status_code=exc.status_code, content={'detail': {'code': exc.code, 'message': str(exc), 'stage': exc.stage}})


def require_service_token(authorization: Annotated[str | None, Header()] = None) -> None:
    expected = os.getenv('AI_SERVICE_TOKEN', '')
    if not expected or authorization != f'Bearer {expected}':
        raise HTTPException(status_code=401, detail={'code': 'UNAUTHORIZED_SERVICE', 'message': 'A valid internal service token is required.', 'stage': 'authorization'})


def gemini_client() -> genai.Client:
    api_key = os.getenv('GEMINI_API_KEY', '')
    if not api_key:
        raise PipelineError('GEMINI_NOT_CONFIGURED', 'GEMINI_API_KEY is not configured for the local AI service.', 'embedding', 503)
    return genai.Client(api_key=api_key)


def chroma_collection():
    try:
        client = chromadb.HttpClient(host=os.getenv('CHROMA_HOST', 'chroma'), port=int(os.getenv('CHROMA_PORT', '8000')))
        return client.get_or_create_collection(name=COLLECTION_NAME, metadata={'hnsw:space': 'cosine'})
    except Exception as exc:
        raise PipelineError('VECTOR_STORE_UNAVAILABLE', 'ChromaDB is not available.', 'vectorizing', 503) from exc


def chroma_staging_collection():
    """Keep incomplete embedding batches outside the collection used by retrieval."""
    try:
        client = chromadb.HttpClient(host=os.getenv('CHROMA_HOST', 'chroma'), port=int(os.getenv('CHROMA_PORT', '8000')))
        return client.get_or_create_collection(name=STAGING_COLLECTION_NAME, metadata={'hnsw:space': 'cosine'})
    except Exception as exc:
        raise PipelineError('VECTOR_STORE_UNAVAILABLE', 'ChromaDB staging is not available.', 'vectorizing', 503) from exc


def extract_provider_retry_delay(err_str: str) -> float | None:
    match = re.search(r'retry in\s+([0-9.]+)\s*s', err_str, re.IGNORECASE)
    if match:
        try:
            return float(match.group(1)) + 2.0
        except ValueError:
            pass
    match_delay = re.search(r'retryDelay[\'":\s]+([0-9.]+)', err_str, re.IGNORECASE)
    if match_delay:
        try:
            return float(match_delay.group(1)) + 2.0
        except ValueError:
            pass
    return None


def embedding_retry_delay(err_str: str, failed_attempt: int) -> float:
    """Use exponential backoff, while never retrying earlier than Gemini recommends."""
    exponential_delay = EMBEDDING_RETRY_BASE_SECONDS * (2 ** max(0, failed_attempt - 1))
    provider_delay = extract_provider_retry_delay(err_str) or 0.0
    return min(EMBEDDING_RETRY_MAX_SECONDS, max(exponential_delay, provider_delay))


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


def is_rate_limited(exception: Exception) -> bool:
    message = str(exception)
    return 'RESOURCE_EXHAUSTED' in message or '429' in message


def embed(contents: list[str], task_type: str) -> list[list[float]]:
    if not contents:
        return []
    config_kwargs: dict[str, Any] = {'task_type': task_type}
    if 'gemini-embedding' in EMBEDDING_MODEL:
        config_kwargs['output_dimensionality'] = 768
    client = gemini_client()
    vectors: list[list[float]] = []
    batch_size = EMBEDDING_BATCH_SIZE
    total_batches = (len(contents) + batch_size - 1) // batch_size
    try:
        for idx in range(0, len(contents), batch_size):
            batch = contents[idx:idx + batch_size]
            batch_num = idx // batch_size + 1
            print(f'Embedding batch {batch_num}/{total_batches} ({len(batch)} items)...', flush=True)
            formatted_contents = [types.Content(parts=[types.Part.from_text(text=item)]) for item in batch]
            max_retries = EMBEDDING_QUERY_MAX_RETRIES if task_type == 'RETRIEVAL_QUERY' else EMBEDDING_MAX_RETRIES
            for attempt in range(max_retries):
                try:
                    response = client.models.embed_content(
                        model=EMBEDDING_MODEL,
                        contents=formatted_contents,
                        config=types.EmbedContentConfig(**config_kwargs),
                    )
                    for item in response.embeddings:
                        vectors.append(list(item.values))
                    time.sleep(1.0)
                    break
                except Exception as exc:
                    err_str = str(exc)
                    if is_rate_limited(exc):
                        if attempt + 1 >= max_retries:
                            raise PipelineError(
                                'GEMINI_RATE_LIMITED',
                                'Gemini is temporarily rate limited. Please retry shortly.',
                                'embedding',
                                429,
                            ) from exc
                        delay = embedding_retry_delay(err_str, attempt + 1)
                        print(f'Rate limit reached on batch {batch_num} (attempt {attempt + 1}/{max_retries}). Waiting {delay:.1f}s...', flush=True)
                        time.sleep(delay)
                    else:
                        raise
            else:
                raise RuntimeError(f'Failed to embed batch {batch_num} after {max_retries} attempts.')
    except PipelineError:
        raise
    except Exception as exc:
        # Keep provider diagnostics in internal logs instead of returning them to Laravel for persistence.
        LOGGER.exception('Gemini embedding request failed')
        raise PipelineError('EMBEDDING_FAILED', 'Gemini could not create document embeddings.', 'embedding', 502) from exc
    if len(vectors) != len(contents) or any(len(vector) != 768 for vector in vectors):
        raise PipelineError('EMBEDDING_DIMENSION_INVALID', 'Gemini did not return the expected 768-dimensional embeddings.', 'embedding', 502)
    return vectors


class SearchRequest(BaseModel):
    course_id: int
    query: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=15)
    document_ids: list[int] = Field(default_factory=list)


class SourcePreviewRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    learning_object_type: Literal['quiz', 'flashcard', 'mindmap', 'slide']
    requested_count: int = Field(ge=2, le=20)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=8, ge=3, le=15)
    max_pages: int | None = Field(default=None, ge=1, le=10)


class EvidenceRequest(BaseModel):
    course_id: int
    prompt: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=10)


class Citation(BaseModel):
    vector_id: str
    source_locator: str | None = None


class EvidenceOutput(BaseModel):
    answer: str
    citations: list[Citation]
    limitations: str


class EvidenceDraft(BaseModel):
    answer: str
    citation_indexes: list[int] = Field(min_length=1)
    limitations: str


class QuizGenerationRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    question_count: int = Field(default=5, ge=3, le=20)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=8, ge=3, le=15)


class QuizQuestionDraft(BaseModel):
    question: str = Field(min_length=3, max_length=2000)
    options: list[str] = Field(min_length=4, max_length=4)
    correct_index: int = Field(ge=0, le=3)
    explanation: str = Field(min_length=3, max_length=4000)
    citation_indexes: list[int] = Field(min_length=1)


class QuizDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    questions: list[QuizQuestionDraft] = Field(min_length=3, max_length=20)


class QuizCitation(BaseModel):
    vector_id: str
    source_locator: str | None = None
    document_id: int
    document_name: str


class QuizQuestionOutput(BaseModel):
    question: str
    options: list[str]
    correct_index: int
    explanation: str
    citations: list[QuizCitation]


class QuizOutput(BaseModel):
    title: str
    description: str
    questions: list[QuizQuestionOutput]


class FlashcardGenerationRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    card_count: int = Field(default=8, ge=5, le=15)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)


class FlashcardDraftCard(BaseModel):
    front: str = Field(min_length=1, max_length=2000)
    back: str = Field(min_length=1, max_length=4000)
    hint: str = Field(default='', max_length=2000)
    citation_indexes: list[int] = Field(min_length=1)


class FlashcardDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    cards: list[FlashcardDraftCard] = Field(min_length=5, max_length=15)


class FlashcardCardOutput(BaseModel):
    id: int
    front: str
    back: str
    hint: str
    citations: list[QuizCitation]


class FlashcardOutput(BaseModel):
    title: str
    description: str
    cards: list[FlashcardCardOutput]


class MindmapGenerationRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    depth: int = Field(default=3, ge=2, le=4)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)


class MindmapDraftNode(BaseModel):
    label: str = Field(min_length=1, max_length=500)
    citation_indexes: list[int] = Field(min_length=1)
    children: list['MindmapDraftNode'] = Field(default_factory=list, max_length=8)


class MindmapDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    root: MindmapDraftNode


class MindmapNode(BaseModel):
    id: str
    label: str
    citations: list[QuizCitation]
    children: list['MindmapNode'] = Field(default_factory=list)


class MindmapPayload(BaseModel):
    title: str
    description: str
    root: MindmapNode
    markdown: str


class SlideGenerationRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    slide_count: int = Field(default=6, ge=5, le=10)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)


class SlideDraftItem(BaseModel):
    title: str = Field(min_length=1, max_length=500)
    layout: Literal['title', 'bullet_points', 'summary'] = 'bullet_points'
    bullet_points: list[str] = Field(min_length=3, max_length=5)
    speaker_notes: str = Field(min_length=1, max_length=4000)
    citation_indexes: list[int] = Field(min_length=1)


class SlideDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    slides: list[SlideDraftItem] = Field(min_length=5, max_length=10)


class SlideItem(BaseModel):
    slide_number: int
    title: str
    layout: Literal['title', 'bullet_points', 'summary']
    bullet_points: list[str]
    speaker_notes: str
    citations: list[QuizCitation]


class SlidePayload(BaseModel):
    title: str
    description: str
    slides: list[SlideItem]


class FsrsScheduleRequest(BaseModel):
    card: dict[str, Any] | None = None
    rating: int = Field(ge=1, le=4)
    reviewed_at: datetime
    desired_retention: float = Field(default=0.9, ge=0.8, le=0.97)


@APP.post('/internal/v1/fsrs/schedule', dependencies=[Depends(require_service_token)])
def schedule_fsrs_review(request: FsrsScheduleRequest) -> dict[str, Any]:
    """Apply one authoritative FSRS review without involving Gemini or ChromaDB."""
    reviewed_at = request.reviewed_at.astimezone(timezone.utc)
    card = FsrsCard.from_json(json.dumps(request.card)) if request.card else FsrsCard()
    scheduler = FsrsScheduler(desired_retention=request.desired_retention, enable_fuzzing=False)
    updated, review_log = scheduler.review_card(card, FsrsRating(request.rating), review_datetime=reviewed_at)
    return {
        'card': json.loads(updated.to_json()),
        'review_log': json.loads(review_log.to_json()),
        'state': updated.state.name.lower(),
        'due_at': updated.due.isoformat(),
        'stability': updated.stability,
        'difficulty': updated.difficulty,
        'retrievability': scheduler.get_card_retrievability(updated, current_datetime=reviewed_at),
        'interval_seconds': max(0, int((updated.due - reviewed_at).total_seconds())),
    }


def redact_sensitive_text(value: str) -> str:
    return re.sub(r'(?i)\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b', '[redacted-email]', value)


def search_collection(request: SearchRequest) -> dict[str, Any]:
    vector = embed([request.query], 'RETRIEVAL_QUERY')[0]
    where: dict[str, Any] = {'course_id': str(request.course_id)}
    if request.document_ids:
        where = {'$and': [where, {'document_id': {'$in': [str(value) for value in request.document_ids]}}]}
    try:
        result = chroma_collection().query(query_embeddings=[vector], n_results=request.top_k, where=where, include=['documents', 'metadatas', 'distances'])
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('RETRIEVAL_FAILED', 'ChromaDB could not search the processed chunks.', 'retrieval', 503) from exc
    ids, documents, metadatas, distances = (result.get('ids', [[]])[0], result.get('documents', [[]])[0], result.get('metadatas', [[]])[0], result.get('distances', [[]])[0])
    matches = []
    for vector_id, content, metadata, distance in zip(ids, documents, metadatas, distances):
        matches.append({
            'vector_id': vector_id, 'content': redact_sensitive_text(content), 'score': round(1 / (1 + float(distance)), 4),
            'document_id': int(metadata['document_id']), 'document_name': metadata['document_name'],
            'source_locator': metadata.get('source_locator') or None,
        })
    return {'query': request.query, 'matches': matches, 'embedding_model': EMBEDDING_MODEL, 'collection': COLLECTION_NAME}


@APP.get('/health')
def health() -> dict[str, Any]:
    return {
        'status': 'ok', 'service': 'fastapi-rag', 'embedding_model': EMBEDDING_MODEL,
        'generation_model': GENERATION_MODEL, 'vector_store': 'chromadb',
        'gemini_configured': bool(os.getenv('GEMINI_API_KEY')),
    }


@APP.post('/internal/v1/documents/process', dependencies=[Depends(require_service_token)])
async def process_document(
    file: Annotated[UploadFile, File()],
    document_id: Annotated[str, Form()],
    course_id: Annotated[str, Form()],
    processing_run_id: Annotated[str, Form()],
    extension: Annotated[str, Form()],
    mime_type: Annotated[str, Form()],
    max_pages: Annotated[int | None, Form()] = None,
) -> dict[str, Any]:
    content = await file.read()
    # The lock lives inside the worker thread, not the request coroutine: a disconnected Laravel
    # client cannot release it while synchronous provider work is still running.
    return await run_in_threadpool(
        process_locked_document_content,
        content,
        file.filename or 'document',
        document_id,
        course_id,
        processing_run_id,
        extension,
        mime_type,
        max_pages,
    )


@APP.get('/internal/v1/documents/{document_id}/processing-status', dependencies=[Depends(require_service_token)])
def get_document_processing_status(document_id: int) -> dict[str, Any]:
    return document_processing_status(str(document_id))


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
    chunks = chunk_text(extracted.text)
    if not chunks:
        raise PipelineError('NO_CHUNKS_CREATED', 'No chunks could be created from the extracted text.', 'chunking')

    # The checkpoint is stable across manual retries but changes when source text, chunking output,
    # page scope or embedding model changes. Completed batches can therefore be reused safely.
    checkpoint_material = json.dumps({
        'document_id': str(document_id),
        'embedding_model': EMBEDDING_MODEL,
        'max_pages': max_pages,
        'chunk_hashes': [chunk['content_hash'] for chunk in chunks],
    }, sort_keys=True, separators=(',', ':'))
    checkpoint_id = hashlib.sha256(checkpoint_material.encode('utf-8')).hexdigest()
    staging_ids = [f'stage:{document_id}:{checkpoint_id[:20]}:{chunk["chunk_index"]}' for chunk in chunks]
    vector_ids = [f'{document_id}:{processing_run_id}:{chunk["chunk_index"]}' for chunk in chunks]
    staging = chroma_staging_collection()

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
        for offset in range(0, len(chunks), EMBEDDING_BATCH_SIZE):
            batch_chunks = chunks[offset:offset + EMBEDDING_BATCH_SIZE]
            batch_staging_ids = staging_ids[offset:offset + EMBEDDING_BATCH_SIZE]
            missing = [
                (chunk, staging_id)
                for chunk, staging_id in zip(batch_chunks, batch_staging_ids)
                if staging_id not in existing_staging_ids
            ]
            if not missing:
                continue
            missing_vectors = embed([chunk['content'] for chunk, _ in missing], 'RETRIEVAL_DOCUMENT')
            missing_chunks = [chunk for chunk, _ in missing]
            missing_ids = [staging_id for _, staging_id in missing]
            staging.upsert(
                ids=missing_ids,
                documents=[chunk['content'] for chunk in missing_chunks],
                embeddings=missing_vectors,
                metadatas=[{
                    'course_id': str(course_id), 'document_id': str(document_id),
                    'checkpoint_id': checkpoint_id, 'chunk_index': chunk['chunk_index'],
                    'document_name': filename, 'source_locator': chunk['source_locator'] or '',
                    'mime_type': mime_type,
                } for chunk in missing_chunks],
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
        metadatas = [{
            'course_id': str(course_id), 'document_id': str(document_id), 'document_name': filename,
            'source_locator': chunk['source_locator'] or '', 'chunk_index': chunk['chunk_index'], 'mime_type': mime_type,
            'processing_run_id': str(processing_run_id), 'checkpoint_id': checkpoint_id,
        } for chunk in chunks]
        # Active vectors are written only after every staged chunk exists. Older active vectors stay
        # searchable until Laravel commits MySQL artifacts and calls the finalize endpoint.
        chroma_collection().upsert(ids=vector_ids, documents=ordered_documents, embeddings=ordered_embeddings, metadatas=metadatas)
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_UPSERT_FAILED', 'ChromaDB could not store the document chunks.', 'vectorizing', 503) from exc

    response_chunks = []
    for chunk, vector_id in zip(chunks, vector_ids):
        response_chunks.append({**chunk, 'vector_id': vector_id, 'dimensions': 768})
    return {
        'extraction': {'normalized_text': extracted.text, 'character_count': len(extracted.text), 'page_count': extracted.page_count, 'metadata': extracted.metadata},
        'chunks': response_chunks,
        'embedding_model': EMBEDDING_MODEL,
        'vector_store': {'provider': 'chromadb', 'collection': COLLECTION_NAME},
        'ingestion': {
            'checkpoint_id': checkpoint_id,
            'staging_collection': STAGING_COLLECTION_NAME,
            'total_chunks': len(chunks),
            'reused_chunks': reused_chunks,
            'embedded_chunks': embedded_chunks,
        },
    }


@APP.post('/internal/v1/retrieval/search', dependencies=[Depends(require_service_token)])
def retrieval_search(request: SearchRequest) -> dict[str, Any]:
    return search_collection(request)


@APP.post('/internal/v1/retrieval/source-preview', dependencies=[Depends(require_service_token)])
def source_preview(request: SourcePreviewRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    return build_source_preview(request, retrieved)


@APP.post('/internal/v1/evidence/generate', dependencies=[Depends(require_service_token)])
def generate_evidence(request: EvidenceRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(course_id=request.course_id, query=request.prompt, top_k=request.top_k))
    matches = retrieved['matches']
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this request.', 'generation', 422)
    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Answer only from the source chunks below. Return Vietnamese JSON following the schema. '
        'citation_indexes must contain one or more supplied Source numbers and must not invent any number. '\
        f'\n\nQuestion: {request.prompt}\n\nSource chunks:\n{context}'
    )
    try:
        client = gemini_client()
        response = client.models.generate_content(
            model=GENERATION_MODEL,
            contents=instruction,
            # google-genai 2.x calls this response_schema; it constrains the provider output before validation below.
            config=types.GenerateContentConfig(response_mime_type='application/json', response_schema=EvidenceDraft.model_json_schema()),
        )
        draft = EvidenceDraft.model_validate(json.loads(response.text))
    except PipelineError:
        raise
    except Exception as exc:
        print(f'Gemini evidence-generation failure type: {type(exc).__name__}', flush=True)
        LOGGER.exception('Gemini evidence-generation request failed')
        if is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('GENERATION_FAILED', 'Gemini could not generate grounded evidence.', 'generation', 502) from exc
    if any(index < 1 or index > len(matches) for index in draft.citation_indexes):
        raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a citation outside the retrieved source set.', 'generation', 502)
    selected_indexes = list(dict.fromkeys(draft.citation_indexes))
    output = EvidenceOutput(
        answer=draft.answer,
        limitations=draft.limitations,
        citations=[Citation(vector_id=matches[index - 1]['vector_id'], source_locator=matches[index - 1]['source_locator']) for index in selected_indexes],
    )
    return {'evidence': output.model_dump(), 'retrieval': retrieved}


@APP.post('/internal/v1/generation/quiz', dependencies=[Depends(require_service_token)])
def generate_quiz(request: QuizGenerationRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    matches = retrieved['matches']
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this quiz topic.', 'generation', 422)
    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create a Vietnamese single-choice educational quiz using only the numbered source chunks below.\n'
        f'- Topic: {request.topic}\n'
        f'- Question count: {request.question_count} | Difficulty: {request.difficulty}\n\n'
        'REQUIREMENTS:\n'
        '1. Grounding: Rely strictly on the conceptual facts in the provided source chunks. Each question must include valid citation_indexes referencing the supporting [Source] numbers.\n'
        '2. Formula & Notation Auditing (Auto-Correction): Textbooks may contain typos, font encoding artifacts, missing brackets, or malformed expressions. NEVER copy broken or garbled formulas verbatim. Intelligently detect, correct, and restore all mathematical, logical, chemical, or technical notations to their canonical, mathematically sound forms.\n'
        '3. LaTeX Formatting: Enclose all mathematical notations, equations, variables, set operations, and expressions in standard LaTeX using $...$ (or $$...$$ for block display) in question text, options, and explanations.\n'
        '4. Natural Presentation: Use clear, unambiguous, high-quality Vietnamese. Ensure questions and options are pedagogically sound and logically consistent.\n'
        '5. Strict Structure: Each question must have exactly four distinct options, one zero-based correct_index (0-3), and an evidence-backed explanation.\n\n'
        f'Source chunks:\n{context}'
    )
    try:
        client = gemini_client()
        response = client.models.generate_content(
            model=GENERATION_MODEL,
            contents=instruction,
            config=types.GenerateContentConfig(response_mime_type='application/json', response_schema=QuizDraft.model_json_schema()),
        )
        draft = QuizDraft.model_validate(json.loads(response.text))
    except PipelineError:
        raise
    except Exception as exc:
        LOGGER.exception('Gemini quiz-generation request failed')
        if is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('QUIZ_GENERATION_FAILED', 'Gemini could not generate a valid quiz.', 'generation', 502) from exc

    if len(draft.questions) != request.question_count:
        raise PipelineError('QUIZ_SCHEMA_INVALID', 'Gemini returned a different number of questions than requested.', 'generation', 502)
    output_questions: list[QuizQuestionOutput] = []
    for question in draft.questions:
        if len({option.strip().casefold() for option in question.options}) != 4 or any(not option.strip() for option in question.options):
            raise PipelineError('QUIZ_SCHEMA_INVALID', 'Every quiz question must contain four distinct non-empty options.', 'generation', 502)
        if any(index < 1 or index > len(matches) for index in question.citation_indexes):
            raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a quiz citation outside the retrieved source set.', 'generation', 502)
        selected_indexes = list(dict.fromkeys(question.citation_indexes))
        citations = [QuizCitation(
            vector_id=matches[index - 1]['vector_id'],
            source_locator=matches[index - 1]['source_locator'],
            document_id=matches[index - 1]['document_id'],
            document_name=matches[index - 1]['document_name'],
        ) for index in selected_indexes]
        output_questions.append(QuizQuestionOutput(
            question=question.question,
            options=question.options,
            correct_index=question.correct_index,
            explanation=question.explanation,
            citations=citations,
        ))
    output = QuizOutput(title=draft.title, description=draft.description, questions=output_questions)
    return {
        'quiz': output.model_dump(),
        'retrieval': {
            'query': retrieved['query'],
            'match_count': len(matches),
            'embedding_model': retrieved['embedding_model'],
            'collection': retrieved['collection'],
        },
        'generation_model': GENERATION_MODEL,
    }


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


def build_source_preview(request: SourcePreviewRequest, retrieved: dict[str, Any]) -> dict[str, Any]:
    matches = list(retrieved.get('matches', []))
    if request.max_pages is not None:
        matches = limit_matches_to_source_pages(matches, request.max_pages)

    usable_matches = [match for match in matches if float(match.get('score', 0)) >= 0.5]
    suggested_max = recommended_output_limit(request.learning_object_type, len(usable_matches))
    best_score = max((float(match.get('score', 0)) for match in matches), default=0)

    if not matches or best_score < 0.45:
        assessment = 'insufficient'
        message = 'Không tìm thấy nguồn đủ liên quan. Hãy điều chỉnh chủ đề hoặc chọn tài liệu khác.'
    elif suggested_max >= request.requested_count and len(usable_matches) >= 2:
        assessment = 'sufficient'
        message = f'Nguồn phù hợp với yêu cầu hiện tại và hỗ trợ khoảng tối đa {suggested_max} mục.'
    else:
        assessment = 'limited'
        message = f'Nguồn còn hạn chế; nên tạo tối đa khoảng {suggested_max} mục hoặc mở rộng phạm vi.'

    preview_matches = []
    for match in matches:
        score = float(match.get('score', 0))
        preview_matches.append({
            'vector_id': match['vector_id'],
            'excerpt': str(match.get('content', ''))[:700],
            'score': score,
            'relevance': 'high' if score >= 0.7 else 'medium' if score >= 0.55 else 'low',
            'document_id': match['document_id'],
            'document_name': match['document_name'],
            'source_locator': match.get('source_locator'),
        })

    return {
        'assessment': assessment,
        'message': message,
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
        },
    }


def authoritative_citations(indexes: list[int], matches: list[dict[str, Any]], object_name: str) -> list[QuizCitation]:
    """Map provider indexes to trusted retrieval metadata; provider-supplied source metadata is never persisted."""
    if any(index < 1 or index > len(matches) for index in indexes):
        raise PipelineError('UNGROUNDABLE_CITATION', f'Gemini returned a {object_name} citation outside the retrieved source set.', 'generation', 502)
    return [QuizCitation(
        vector_id=matches[index - 1]['vector_id'],
        source_locator=matches[index - 1]['source_locator'],
        document_id=matches[index - 1]['document_id'],
        document_name=matches[index - 1]['document_name'],
    ) for index in dict.fromkeys(indexes)]


def normalize_mindmap_node(node: MindmapDraftNode, matches: list[dict[str, Any]], path: list[int], max_depth: int) -> MindmapNode:
    if len(path) > max_depth:
        raise PipelineError('MINDMAP_SCHEMA_INVALID', 'Gemini returned a mindmap deeper than requested.', 'generation', 502)
    node_id = 'root' if not path else 'node_' + '_'.join(str(value) for value in path)
    return MindmapNode(
        id=node_id,
        label=node.label.strip(),
        citations=authoritative_citations(node.citation_indexes, matches, 'mindmap'),
        children=[normalize_mindmap_node(child, matches, [*path, index], max_depth) for index, child in enumerate(node.children, start=1)],
    )


def mindmap_markdown(node: MindmapNode, level: int = 1) -> list[str]:
    lines = [f'{"#" * min(level, 6)} {node.label}']
    for child in node.children:
        lines.extend(mindmap_markdown(child, level + 1))
    return lines


def clean_mindmap_draft_node(node: dict[str, Any]) -> dict[str, Any]:
    """Gemini may emit null placeholders for recursive array slots; they carry no content and are safely removed."""
    cleaned = dict(node)
    children = cleaned.get('children') or []
    cleaned['children'] = [clean_mindmap_draft_node(child) for child in children if isinstance(child, dict)]
    return cleaned


@APP.post('/internal/v1/learning-objects/generate-flashcards', dependencies=[Depends(require_service_token)])
def generate_flashcards(request: FlashcardGenerationRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this flashcard topic.', 'generation', 422)

    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create Vietnamese study flashcards using only the numbered source chunks below.\n'
        f'- Topic: {request.topic}\n'
        f'- Card count: {request.card_count} | Difficulty: {request.difficulty}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Each card must test one useful concept, definition, theorem, formula, or relationship grounded in the supplied sources.\n'
        '2. front must be a concise retrieval question or concept prompt; back must be a complete, self-contained answer.\n'
        '3. hint must help recall without revealing the full answer.\n'
        '4. Every card must contain valid citation_indexes referencing the supporting [Source] numbers; never invent a source number.\n'
        '5. Correct malformed technical notation and wrap every mathematical expression in standard LaTeX $...$ or $$...$$.\n'
        '6. Avoid duplicate cards and return exactly the requested number of cards.\n\n'
        f'Source chunks:\n{context}'
    )
    try:
        client = gemini_client()
        response = client.models.generate_content(
            model=GENERATION_MODEL,
            contents=instruction,
            config=types.GenerateContentConfig(response_mime_type='application/json', response_schema=FlashcardDraft.model_json_schema()),
        )
        draft = FlashcardDraft.model_validate(json.loads(response.text))
    except PipelineError:
        raise
    except Exception as exc:
        LOGGER.exception('Gemini flashcard-generation request failed')
        if is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('FLASHCARD_GENERATION_FAILED', 'Gemini could not generate valid flashcards.', 'generation', 502) from exc

    if len(draft.cards) != request.card_count:
        raise PipelineError('FLASHCARD_SCHEMA_INVALID', 'Gemini returned a different number of cards than requested.', 'generation', 502)
    normalized_fronts = [card.front.strip().casefold() for card in draft.cards]
    if len(set(normalized_fronts)) != len(normalized_fronts):
        raise PipelineError('FLASHCARD_SCHEMA_INVALID', 'Gemini returned duplicate flashcards.', 'generation', 502)

    output_cards: list[FlashcardCardOutput] = []
    for card_index, card in enumerate(draft.cards, start=1):
        if any(index < 1 or index > len(matches) for index in card.citation_indexes):
            raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a flashcard citation outside the retrieved source set.', 'generation', 502)
        selected_indexes = list(dict.fromkeys(card.citation_indexes))
        citations = [QuizCitation(
            vector_id=matches[index - 1]['vector_id'],
            source_locator=matches[index - 1]['source_locator'],
            document_id=matches[index - 1]['document_id'],
            document_name=matches[index - 1]['document_name'],
        ) for index in selected_indexes]
        output_cards.append(FlashcardCardOutput(
            id=card_index,
            front=card.front.strip(),
            back=card.back.strip(),
            hint=card.hint.strip(),
            citations=citations,
        ))

    output = FlashcardOutput(title=draft.title, description=draft.description, cards=output_cards)
    return {
        'flashcards': output.model_dump(),
        'retrieval': {
            'query': retrieved['query'],
            'match_count': len(matches),
            'max_pages': request.max_pages,
            'embedding_model': retrieved['embedding_model'],
            'collection': retrieved['collection'],
        },
        'generation_model': GENERATION_MODEL,
    }


@APP.post('/internal/v1/learning-objects/generate-mindmap', dependencies=[Depends(require_service_token)])
def generate_mindmap(request: MindmapGenerationRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this mindmap topic.', 'generation', 422)
    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create a Vietnamese hierarchical knowledge mindmap using only the numbered source chunks below.\n'
        f'- Topic: {request.topic} | Difficulty: {request.difficulty} | Maximum tree depth: {request.depth}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Return one meaningful root, 2-6 main branches, and concise child nodes. Never exceed the requested depth.\n'
        '2. Every node must include valid citation_indexes referencing its supporting [Source] numbers.\n'
        '3. Do not return node IDs or source metadata; the server assigns authoritative IDs and citations.\n'
        '4. Correct malformed notation and wrap mathematical expressions in standard LaTeX $...$ or $$...$$.\n'
        '5. Avoid duplicate branches and do not add facts absent from the context.\n\n'
        f'Source chunks:\n{context}'
    )
    try:
        client = gemini_client()
        response = client.models.generate_content(
            model=GENERATION_MODEL,
            contents=instruction,
            config=types.GenerateContentConfig(response_mime_type='application/json', response_schema=MindmapDraft.model_json_schema()),
        )
        raw_draft = json.loads(response.text)
        raw_draft['root'] = clean_mindmap_draft_node(raw_draft['root'])
        draft = MindmapDraft.model_validate(raw_draft)
    except PipelineError:
        raise
    except Exception as exc:
        LOGGER.exception('Gemini mindmap-generation request failed')
        if is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('MINDMAP_GENERATION_FAILED', 'Gemini could not generate a valid mindmap.', 'generation', 502) from exc

    root = normalize_mindmap_node(draft.root, matches, [], request.depth)
    if len(root.children) < 2:
        raise PipelineError('MINDMAP_SCHEMA_INVALID', 'Gemini returned too few main mindmap branches.', 'generation', 502)
    payload = MindmapPayload(
        title=draft.title, description=draft.description, root=root,
        markdown='\n'.join(mindmap_markdown(root)),
    )
    return {
        'mindmap': payload.model_dump(),
        'retrieval': {'query': retrieved['query'], 'match_count': len(matches), 'max_pages': request.max_pages,
                      'embedding_model': retrieved['embedding_model'], 'collection': retrieved['collection']},
        'generation_model': GENERATION_MODEL,
    }


@APP.post('/internal/v1/learning-objects/generate-slides', dependencies=[Depends(require_service_token)])
def generate_slides(request: SlideGenerationRequest) -> dict[str, Any]:
    retrieved = search_collection(SearchRequest(
        course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this slide topic.', 'generation', 422)
    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create a Vietnamese interactive lecture slide deck using only the numbered source chunks below.\n'
        f'- Topic: {request.topic} | Difficulty: {request.difficulty} | Slide count: {request.slide_count}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Return exactly the requested number of slides in a coherent teaching sequence.\n'
        '2. Each slide has a concise title, 3-5 concise bullet_points, practical speaker_notes, and valid citation_indexes.\n'
        '3. Use title for the opening slide, summary for the final slide, and bullet_points for the remaining slides.\n'
        '4. Do not return source metadata; the server maps citation_indexes to authoritative retrieval metadata.\n'
        '5. Correct malformed notation and wrap mathematical expressions in standard LaTeX $...$ or $$...$$.\n'
        '6. Do not add facts absent from the context.\n\n'
        f'Source chunks:\n{context}'
    )
    try:
        client = gemini_client()
        response = client.models.generate_content(
            model=GENERATION_MODEL,
            contents=instruction,
            config=types.GenerateContentConfig(response_mime_type='application/json', response_schema=SlideDraft.model_json_schema()),
        )
        draft = SlideDraft.model_validate(json.loads(response.text))
    except PipelineError:
        raise
    except Exception as exc:
        LOGGER.exception('Gemini slide-generation request failed')
        if is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('SLIDE_GENERATION_FAILED', 'Gemini could not generate valid slides.', 'generation', 502) from exc

    if len(draft.slides) != request.slide_count:
        raise PipelineError('SLIDE_SCHEMA_INVALID', 'Gemini returned a different number of slides than requested.', 'generation', 502)
    slides = [SlideItem(
        slide_number=index,
        title=slide.title.strip(), layout=slide.layout,
        bullet_points=[point.strip() for point in slide.bullet_points],
        speaker_notes=slide.speaker_notes.strip(),
        citations=authoritative_citations(slide.citation_indexes, matches, 'slide'),
    ) for index, slide in enumerate(draft.slides, start=1)]
    payload = SlidePayload(title=draft.title, description=draft.description, slides=slides)
    return {
        'slides': payload.model_dump(),
        'retrieval': {'query': retrieved['query'], 'match_count': len(matches), 'max_pages': request.max_pages,
                      'embedding_model': retrieved['embedding_model'], 'collection': retrieved['collection']},
        'generation_model': GENERATION_MODEL,
    }


@APP.delete('/internal/v1/documents/{document_id}/vectors', dependencies=[Depends(require_service_token)])
def delete_document_vectors(document_id: int) -> dict[str, Any]:
    try:
        chroma_collection().delete(where={'document_id': str(document_id)})
        chroma_staging_collection().delete(where={'document_id': str(document_id)})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the document vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'document_id': document_id}


@APP.delete('/internal/v1/courses/{course_id}/vectors', dependencies=[Depends(require_service_token)])
def delete_course_vectors(course_id: int) -> dict[str, Any]:
    try:
        chroma_collection().delete(where={'course_id': str(course_id)})
        chroma_staging_collection().delete(where={'course_id': str(course_id)})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the course vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'course_id': course_id}


@APP.delete('/internal/v1/documents/{document_id}/processing-runs/{processing_run_id}/vectors', dependencies=[Depends(require_service_token)])
def delete_processing_run_vectors(document_id: int, processing_run_id: int) -> dict[str, Any]:
    """Compensate a Laravel persistence failure without deleting the last known-good run."""
    try:
        chroma_collection().delete(where={'$and': [
            {'document_id': str(document_id)},
            {'processing_run_id': str(processing_run_id)},
        ]})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the processing-run vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'document_id': document_id, 'processing_run_id': processing_run_id}


@APP.delete('/internal/v1/documents/{document_id}/processing-runs/{processing_run_id}/finalize/{checkpoint_id}', dependencies=[Depends(require_service_token)])
def finalize_document_ingestion(document_id: int, processing_run_id: int, checkpoint_id: str) -> dict[str, Any]:
    """Retire prior active versions only after Laravel has committed the new run."""
    try:
        active = chroma_collection()
        current_ids = set(active.get(where={'$and': [
            {'document_id': str(document_id)},
            {'processing_run_id': str(processing_run_id)},
        ]}, include=['metadatas']).get('ids', []))
        all_document_ids = active.get(where={'document_id': str(document_id)}, include=['metadatas']).get('ids', [])
        stale_active_ids = [value for value in all_document_ids if value not in current_ids]
        if stale_active_ids:
            active.delete(ids=stale_active_ids)
        chroma_staging_collection().delete(where={'$and': [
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
