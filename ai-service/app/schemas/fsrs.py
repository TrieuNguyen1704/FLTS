"""FSRS spaced-repetition scheduling model."""
from __future__ import annotations

from datetime import datetime
from typing import Any

from pydantic import BaseModel, Field


class FsrsScheduleRequest(BaseModel):
    """Yêu cầu tính lịch ôn tập tiếp theo theo thuật toán FSRS."""
    card: dict[str, Any] | None = None
    rating: int = Field(ge=1, le=4)
    reviewed_at: datetime
    desired_retention: float = Field(default=0.9, ge=0.8, le=0.97)
