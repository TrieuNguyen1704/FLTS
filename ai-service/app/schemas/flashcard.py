"""Flashcard request, provider-draft and response models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict, Field

from app.schemas.common import QuizCitation, require_topic_supported, topic_supported_field


class FlashcardGenerationRequest(BaseModel):
    """Yêu cầu sinh bộ thẻ ghi nhớ (flashcard) từ nội dung khóa học."""
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    card_count: int = Field(default=8, ge=5, le=15)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    # Whole-document mode only: '<document_id>:<section_key>' of the chosen chapters and every section
    # below them (resolved by Laravel). Empty means the whole documents.
    section_keys: list[str] = Field(default_factory=list, max_length=2000)


class FlashcardDraftCard(BaseModel):
    """Bản nháp một thẻ ghi nhớ do mô hình AI sinh ra kèm chỉ mục trích dẫn."""
    front: str = Field(min_length=1, max_length=2000)
    back: str = Field(min_length=1, max_length=4000)
    hint: str = Field(default='', max_length=2000)
    citation_indexes: list[int] = Field(min_length=1)


class FlashcardDraft(BaseModel):
    """Bản nháp bộ thẻ ghi nhớ kèm cờ kiểm tra tính phù hợp của chủ đề."""
    model_config = ConfigDict(json_schema_extra=require_topic_supported)

    topic_supported: bool = topic_supported_field()
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    cards: list[FlashcardDraftCard] = Field(min_length=5, max_length=15)


class FlashcardCardOutput(BaseModel):
    """Thẻ ghi nhớ hoàn chỉnh trả về cho backend kèm trích dẫn đã ánh xạ."""
    id: int
    front: str
    back: str
    hint: str
    citations: list[QuizCitation]


class FlashcardOutput(BaseModel):
    """Kết quả đầu ra hoàn chỉnh của một bộ thẻ ghi nhớ."""
    title: str
    description: str
    cards: list[FlashcardCardOutput]
