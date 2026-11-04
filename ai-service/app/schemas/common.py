"""Models shared by every learning-object type."""
from __future__ import annotations

from pydantic import BaseModel


class QuizCitation(BaseModel):
    """Authoritative citation mapped from retrieval metadata (used by all learning objects)."""
    vector_id: str
    source_locator: str | None = None
    document_id: int
    document_name: str
