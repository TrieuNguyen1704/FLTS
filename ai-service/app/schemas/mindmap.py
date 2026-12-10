"""Mindmap request, provider-draft and response models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict, Field

from app.schemas.common import QuizCitation, require_topic_supported, topic_supported_field


class MindmapGenerationRequest(BaseModel):
    """Yêu cầu sinh sơ đồ tư duy từ tài liệu khóa học."""
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    depth: int = Field(default=3, ge=2, le=5)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    # Whole-document mode only: '<document_id>:<section_key>' of the chosen chapters and every section
    # below them (resolved by Laravel). Empty means the whole documents.
    section_keys: list[str] = Field(default_factory=list, max_length=2000)
    target_node_count: int = Field(default=30, ge=10, le=120)


class MindmapDraftNode(BaseModel):
    """Nút nháp trong cây sơ đồ tư duy kèm chỉ mục trích dẫn và danh sách nút con."""
    label: str = Field(min_length=1, max_length=500)
    citation_indexes: list[int] = Field(min_length=1)
    # Internal trees are validated by the adaptive quality gate. Keeping an old provider-facing
    # eight-child cap here would raise an unhandled validation error before that gate can regroup
    # an overly flat whole-document outline.
    children: list['MindmapDraftNode'] = Field(default_factory=list)


class MindmapDraft(BaseModel):
    """Bản nháp sơ đồ tư duy dạng cây do mô hình AI sinh ra."""
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    root: MindmapDraftNode


class MindmapPathItem(BaseModel):
    """Biểu diễn phẳng một nhánh đường dẫn của sơ đồ tư duy để tránh schema đệ quy."""
    path: list[str] = Field(min_length=1, max_length=5)
    citation_indexes: list[int] = Field(min_length=1)


class MindmapPathDraft(BaseModel):
    """Bản nháp sơ đồ tư duy dạng danh sách đường dẫn."""
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    # A large maxItems combined with the nested path array makes Gemini's constrained-decoding
    # grammar exceed its complexity budget. The server enforces the upper bound after parsing.
    items: list[MindmapPathItem] = Field(min_length=2)


class MindmapTopicPathDraft(MindmapPathDraft):
    """Bản nháp sơ đồ tư duy bổ sung cờ topic_supported mà vẫn giữ tương thích cache cũ."""
    model_config = ConfigDict(json_schema_extra=require_topic_supported)

    topic_supported: bool = topic_supported_field()


class MindmapNode(BaseModel):
    """Nút sơ đồ tư duy hoàn chỉnh kèm trích dẫn đã ánh xạ."""
    id: str
    label: str
    citations: list[QuizCitation]
    children: list['MindmapNode'] = Field(default_factory=list)


class MindmapPayload(BaseModel):
    """Kết quả đầu ra hoàn chỉnh của sơ đồ tư duy gồm cây nút và văn bản Markdown."""
    title: str
    description: str
    root: MindmapNode
    markdown: str
