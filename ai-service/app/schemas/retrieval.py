"""Retrieval, source-preview and evidence models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field


class SearchRequest(BaseModel):
    """Yêu cầu tìm kiếm ngữ nghĩa các đoạn tài liệu liên quan trong khóa học."""
    course_id: int
    query: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=15)
    document_ids: list[int] = Field(default_factory=list)


class SourcePreviewRequest(BaseModel):
    """Yêu cầu xem trước mức độ hỗ trợ của tài liệu nguồn trước khi sinh học liệu."""
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    learning_object_type: Literal['quiz', 'flashcard', 'mindmap', 'slide']
    requested_count: int = Field(ge=2, le=20)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=8, ge=3, le=15)
    max_pages: int | None = Field(default=None, ge=1, le=10)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    # Whole-document mode only: '<document_id>:<section_key>' of the chosen chapters and every section
    # below them (resolved by Laravel). Empty means the whole documents.
    section_keys: list[str] = Field(default_factory=list, max_length=2000)


class EvidenceRequest(BaseModel):
    """Yêu cầu tổng hợp câu trả lời kèm dẫn chứng từ tài liệu khóa học."""
    course_id: int
    prompt: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=10)


class Citation(BaseModel):
    """Thông tin trích dẫn rút gọn gồm mã vector và vị trí trang nguồn."""
    vector_id: str
    source_locator: str | None = None


class EvidenceOutput(BaseModel):
    """Kết quả trả lời có dẫn chứng kèm danh sách trích dẫn và giới hạn phạm vi."""
    answer: str
    citations: list[Citation]
    limitations: str


class EvidenceDraft(BaseModel):
    """Bản nháp câu trả lời có dẫn chứng do mô hình AI sinh ra."""
    answer: str
    citation_indexes: list[int] = Field(min_length=1)
    limitations: str


class StudyQaHistoryTurn(BaseModel):
    """Một lượt hội thoại trong lịch sử hỏi đáp trợ lý học tập."""
    role: Literal['user', 'assistant']
    content: str = Field(min_length=1, max_length=1200)


class StudyQaRequest(BaseModel):
    """Yêu cầu hỏi đáp trợ lý học tập của sinh viên dựa trên tài liệu khóa học."""
    course_id: int
    question: str = Field(min_length=3, max_length=1500)
    top_k: int = Field(default=6, ge=1, le=12)
    context_hint: str | None = Field(default=None, max_length=1000)
    history: list[StudyQaHistoryTurn] = Field(default_factory=list, max_length=6)


class StudyQaCitation(BaseModel):
    """Trích dẫn chi tiết cho câu trả lời hỏi đáp gồm tài liệu, trang và đoạn trích."""
    vector_id: str
    document_id: int | None = None
    document_name: str | None = None
    source_locator: str | None = None
    heading_path: list[str] = Field(default_factory=list)
    excerpt: str


class StudyQaDraft(BaseModel):
    """Bản nháp phản hồi hỏi đáp kèm trạng thái có đủ căn cứ tài liệu hay không."""
    supported: bool
    answer: str = ''
    citation_indexes: list[int] = Field(default_factory=list)
    refusal_reason: str | None = None
