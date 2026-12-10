"""Interactive slide request, provider-draft and response models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict, Field

from app.schemas.common import QuizCitation, require_topic_supported, topic_supported_field


class SlideGenerationRequest(BaseModel):
    """Yêu cầu sinh bộ slide bài giảng tương tác từ tài liệu khóa học."""
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    slide_count: int = Field(default=6, ge=5, le=10)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    # Whole-document mode only: '<document_id>:<section_key>' of the chosen chapters and every section
    # below them (resolved by Laravel). Empty means the whole documents.
    section_keys: list[str] = Field(default_factory=list, max_length=2000)


class SlideDraftItem(BaseModel):
    """Bản nháp một trang slide gồm bố cục, các ý chính, ghi chú và chỉ mục trích dẫn."""
    title: str = Field(min_length=1, max_length=500)
    layout: Literal['title', 'bullet_points', 'summary'] = 'bullet_points'
    bullet_points: list[str] = Field(min_length=3, max_length=5)
    speaker_notes: str = Field(min_length=1, max_length=4000)
    citation_indexes: list[int] = Field(min_length=1)


class SlideDraft(BaseModel):
    """Bản nháp bộ slide bài giảng kèm cờ kiểm tra tính phù hợp của chủ đề."""
    model_config = ConfigDict(json_schema_extra=require_topic_supported)

    topic_supported: bool = topic_supported_field()
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    slides: list[SlideDraftItem] = Field(min_length=5, max_length=10)


class SlideItem(BaseModel):
    """Một trang slide hoàn chỉnh trả về cho backend kèm trích dẫn đã ánh xạ."""
    slide_number: int
    title: str
    layout: Literal['title', 'bullet_points', 'summary']
    bullet_points: list[str]
    speaker_notes: str
    citations: list[QuizCitation]


class SlidePayload(BaseModel):
    """Kết quả đầu ra hoàn chỉnh của một bộ slide bài giảng."""
    title: str
    description: str
    slides: list[SlideItem]
