"""FSRS review scheduling endpoint."""
from __future__ import annotations

from typing import Any

from fastapi import APIRouter, Depends

from app.schemas.fsrs import FsrsScheduleRequest
from app.security import require_service_token
from app.services import fsrs

router = APIRouter(dependencies=[Depends(require_service_token)])


@router.post('/internal/v1/fsrs/schedule')
def schedule_fsrs_review(request: FsrsScheduleRequest) -> dict[str, Any]:
    """Tính toán lịch ôn tập FSRS cho một lượt đánh giá mà không gọi Gemini hay ChromaDB."""
    return fsrs.schedule_review(request)
