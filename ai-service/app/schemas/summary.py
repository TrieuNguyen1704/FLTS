"""Section summary draft returned by Gemini during hierarchical ingestion."""
from __future__ import annotations

from pydantic import BaseModel, Field


class SectionKeyPoint(BaseModel):
    """Một ý chính trích từ phần tài liệu kèm chỉ mục đoạn nguồn liên quan."""
    text: str = Field(min_length=3, max_length=600, description='One Vietnamese sentence stating one idea of the section.')
    citation_indexes: list[int] = Field(
        default_factory=list, max_length=6, description='Source numbers that state this idea.',
    )


class SectionSummaryDraft(BaseModel):
    """Bản nháp tóm tắt và danh sách ý chính của một phần tài liệu khi nạp phân cấp."""
    summary: str = Field(min_length=10, max_length=4000, description='Vietnamese summary of the section.')
    key_points: list[SectionKeyPoint] = Field(default_factory=list, max_length=15)
