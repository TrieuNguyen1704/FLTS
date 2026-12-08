"""Retrieval, source-preview and evidence models."""
from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, Field


class SearchRequest(BaseModel):
    course_id: int
    query: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=15)
    document_ids: list[int] = Field(default_factory=list)


class SourcePreviewRequest(BaseModel):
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
    course_id: int
    prompt: str = Field(min_length=3, max_length=2000)
    top_k: int = Field(default=5, ge=1, le=10)


class Citation(BaseModel):
    vector_id: str
    source_locator: str | None = None


class EvidenceOutput(BaseModel):
    answer: str
    citations: list[Citation]
    limitations: str


class EvidenceDraft(BaseModel):
    answer: str
    citation_indexes: list[int] = Field(min_length=1)
    limitations: str


class StudyQaHistoryTurn(BaseModel):
    role: Literal['user', 'assistant']
    content: str = Field(min_length=1, max_length=1200)


class StudyQaRequest(BaseModel):
    course_id: int
    question: str = Field(min_length=3, max_length=1500)
    top_k: int = Field(default=6, ge=1, le=12)
    context_hint: str | None = Field(default=None, max_length=1000)
    history: list[StudyQaHistoryTurn] = Field(default_factory=list, max_length=6)


class StudyQaCitation(BaseModel):
    vector_id: str
    document_id: int | None = None
    document_name: str | None = None
    source_locator: str | None = None
    heading_path: list[str] = Field(default_factory=list)
    excerpt: str


class StudyQaDraft(BaseModel):
    supported: bool
    answer: str = ''
    citation_indexes: list[int] = Field(default_factory=list)
    refusal_reason: str | None = None
