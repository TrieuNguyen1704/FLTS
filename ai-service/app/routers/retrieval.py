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
    """Tìm kiếm các đoạn nội dung liên quan trong vector store theo truy vấn."""
    return retrieval.search_collection(request)


@router.post('/internal/v1/retrieval/source-preview')
def source_preview(request: SourcePreviewRequest) -> dict[str, Any]:
    """Trả về bản xem trước nội dung nguồn dựa trên thông tin trích dẫn."""
    return retrieval.source_preview(request)


@router.post('/internal/v1/evidence/generate')
def generate_evidence(request: EvidenceRequest) -> dict[str, Any]:
    """Tổng hợp bằng chứng và trích dẫn từ các đoạn tài liệu truy xuất được."""
    return evidence.generate_evidence(request)


@router.post('/internal/v1/tutor/ask')
def tutor_ask(request: StudyQaRequest) -> dict[str, Any]:
    """Trả lời câu hỏi học tập của người học dựa trên tài liệu khóa học."""
    return study_qa.answer_study_question(request)
