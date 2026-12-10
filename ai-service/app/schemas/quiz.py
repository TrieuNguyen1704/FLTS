"""Quiz request, provider-draft and response models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict, Field

from app.schemas.common import QuizCitation, require_topic_supported, topic_supported_field


class QuizGenerationRequest(BaseModel):
    """Yêu cầu sinh bộ câu hỏi trắc nghiệm từ tài liệu khóa học."""
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    question_count: int = Field(default=5, ge=3, le=20)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=8, ge=3, le=15)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    # Whole-document mode only: '<document_id>:<section_key>' of the chosen chapters and every section
    # below them (resolved by Laravel). Empty means the whole documents.
    section_keys: list[str] = Field(default_factory=list, max_length=2000)


class QuizQuestionDraft(BaseModel):
    """Bản nháp một câu hỏi trắc nghiệm bốn lựa chọn kèm giải thích và trích dẫn."""
    question: str = Field(min_length=3, max_length=2000)
    options: list[str] = Field(min_length=4, max_length=4)
    correct_index: int = Field(ge=0, le=3)
    explanation: str = Field(min_length=3, max_length=4000)
    citation_indexes: list[int] = Field(min_length=1)


class QuizDraft(BaseModel):
    """Bản nháp bộ câu hỏi trắc nghiệm kèm cờ kiểm tra tính phù hợp của chủ đề."""
    model_config = ConfigDict(json_schema_extra=require_topic_supported)

    topic_supported: bool = topic_supported_field()
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    questions: list[QuizQuestionDraft] = Field(min_length=3, max_length=20)


class QuizQuestionOutput(BaseModel):
    """Câu hỏi trắc nghiệm hoàn chỉnh trả về cho backend kèm trích dẫn đã ánh xạ."""
    question: str
    options: list[str]
    correct_index: int
    explanation: str
    citations: list[QuizCitation]


class QuizOutput(BaseModel):
    """Kết quả đầu ra hoàn chỉnh của một bộ câu hỏi trắc nghiệm."""
    title: str
    description: str
    questions: list[QuizQuestionOutput]
