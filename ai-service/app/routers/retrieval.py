"""Retrieval search, source preview and grounded evidence endpoints."""
from __future__ import annotations

from typing import Any

from fastapi import APIRouter, Depends

from app.generators import evidence, study_qa
from app.schemas.retrieval import EvidenceRequest, SearchRequest, SourcePreviewRequest, StudyQaRequest
from app.security import require_service_token
from app.services import retrieval

router = APIRouter(dependencies=[Depends(require_service_token)])


@router.post('/internal/v1/retrieval/search')
def retrieval_search(request: SearchRequest) -> dict[str, Any]:
    return retrieval.search_collection(request)


@router.post('/internal/v1/retrieval/source-preview')
def source_preview(request: SourcePreviewRequest) -> dict[str, Any]:
    return retrieval.source_preview(request)


@router.post('/internal/v1/evidence/generate')
def generate_evidence(request: EvidenceRequest) -> dict[str, Any]:
    return evidence.generate_evidence(request)


@router.post('/internal/v1/tutor/ask')
def tutor_ask(request: StudyQaRequest) -> dict[str, Any]:
    return study_qa.answer_study_question(request)
