"""Document ingestion, processing status and vector lifecycle endpoints."""
from __future__ import annotations

from typing import Annotated, Any

from fastapi import APIRouter, Depends, File, Form, UploadFile
from starlette.concurrency import run_in_threadpool

from app.security import require_service_token
from app.services import ingestion, vector_store

router = APIRouter(dependencies=[Depends(require_service_token)])


@router.post('/internal/v1/documents/process')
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
        ingestion.process_locked_document_content,
        content,
        file.filename or 'document',
        document_id,
        course_id,
        processing_run_id,
        extension,
        mime_type,
        max_pages,
    )


@router.get('/internal/v1/documents/{document_id}/processing-status')
def get_document_processing_status(document_id: int) -> dict[str, Any]:
    return ingestion.document_processing_status(str(document_id))


@router.delete('/internal/v1/documents/{document_id}/vectors')
def delete_document_vectors(document_id: int) -> dict[str, Any]:
    return vector_store.delete_document_vectors(document_id)


@router.delete('/internal/v1/courses/{course_id}/vectors')
def delete_course_vectors(course_id: int) -> dict[str, Any]:
    return vector_store.delete_course_vectors(course_id)


@router.delete('/internal/v1/documents/{document_id}/processing-runs/{processing_run_id}/vectors')
def delete_processing_run_vectors(document_id: int, processing_run_id: int) -> dict[str, Any]:
    """Compensate a Laravel persistence failure without deleting the last known-good run."""
    return vector_store.delete_processing_run_vectors(document_id, processing_run_id)


@router.delete('/internal/v1/documents/{document_id}/processing-runs/{processing_run_id}/finalize/{checkpoint_id}')
def finalize_document_ingestion(document_id: int, processing_run_id: int, checkpoint_id: str) -> dict[str, Any]:
    """Retire prior active versions only after Laravel has committed the new run."""
    return ingestion.finalize_document_ingestion(document_id, processing_run_id, checkpoint_id)
