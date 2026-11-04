"""Map provider citation indexes to authoritative retrieval metadata."""
from __future__ import annotations

from typing import Any

from app.schemas.common import QuizCitation
from rag_pipeline import PipelineError


def authoritative_citations(indexes: list[int], matches: list[dict[str, Any]], object_name: str) -> list[QuizCitation]:
    """Map provider indexes to trusted retrieval metadata; provider-supplied source metadata is never persisted."""
    if any(index < 1 or index > len(matches) for index in indexes):
        raise PipelineError('UNGROUNDABLE_CITATION', f'Gemini returned a {object_name} citation outside the retrieved source set.', 'generation', 502)
    return [QuizCitation(
        vector_id=matches[index - 1]['vector_id'],
        source_locator=matches[index - 1]['source_locator'],
        document_id=matches[index - 1]['document_id'],
        document_name=matches[index - 1]['document_name'],
    ) for index in dict.fromkeys(indexes)]
