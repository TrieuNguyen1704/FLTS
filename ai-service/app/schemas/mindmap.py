"""Mindmap request, provider-draft and response models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field

from app.schemas.common import QuizCitation


class MindmapGenerationRequest(BaseModel):
    course_id: int
    topic: str = Field(min_length=3, max_length=500)
    difficulty: Literal['easy', 'medium', 'hard'] = 'medium'
    depth: int = Field(default=3, ge=2, le=5)
    document_ids: list[int] = Field(default_factory=list)
    top_k: int = Field(default=10, ge=3, le=15)
    max_pages: int = Field(default=5, ge=1, le=10)
    scope_mode: Literal['topic', 'whole_document'] = 'topic'
    target_node_count: int = Field(default=30, ge=10, le=120)


class MindmapDraftNode(BaseModel):
    label: str = Field(min_length=1, max_length=500)
    citation_indexes: list[int] = Field(min_length=1)
    # Internal trees are validated by the adaptive quality gate. Keeping an old provider-facing
    # eight-child cap here would raise an unhandled validation error before that gate can regroup
    # an overly flat whole-document outline.
    children: list['MindmapDraftNode'] = Field(default_factory=list)


class MindmapDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    root: MindmapDraftNode


class MindmapPathItem(BaseModel):
    """Provider-friendly hierarchy representation without a recursive JSON schema."""
    path: list[str] = Field(min_length=1, max_length=5)
    citation_indexes: list[int] = Field(min_length=1)


class MindmapPathDraft(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    description: str = Field(default='', max_length=2000)
    # A large maxItems combined with the nested path array makes Gemini's constrained-decoding
    # grammar exceed its complexity budget. The server enforces the upper bound after parsing.
    items: list[MindmapPathItem] = Field(min_length=2)


class MindmapNode(BaseModel):
    id: str
    label: str
    citations: list[QuizCitation]
    children: list['MindmapNode'] = Field(default_factory=list)


class MindmapPayload(BaseModel):
    title: str
    description: str
    root: MindmapNode
    markdown: str
