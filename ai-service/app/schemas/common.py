"""Models shared by every learning-object type."""
from __future__ import annotations

from typing import Any

from pydantic import BaseModel, Field


class QuizCitation(BaseModel):
    """Authoritative citation mapped from retrieval metadata (used by all learning objects)."""
    vector_id: str
    source_locator: str | None = None
    document_id: int
    document_name: str


TOPIC_SUPPORTED_DESCRIPTION = (
    'false when the supplied sources do not actually teach the requested topic; the draft is then discarded.'
)


def topic_supported_field() -> Any:
    """Draft field that lets Gemini refuse a topic the sources do not cover.

    The Python default keeps older cached payloads and fixtures valid; ``require_topic_supported``
    still lists it as required in the JSON schema sent to Gemini, so the provider always answers it.
    """
    return Field(default=True, description=TOPIC_SUPPORTED_DESCRIPTION)


def require_topic_supported(schema: dict[str, Any]) -> None:
    required = schema.setdefault('required', [])
    if 'topic_supported' not in required:
        required.insert(0, 'topic_supported')


TOPIC_REFUSAL_RULE = (
    'Topic check: set topic_supported to false when the supplied sources do not actually teach the requested '
    'topic (for example it belongs to another subject, is an everyday or personal statement, or only shares a few '
    'words with the sources). In that case do not invent content; fill the required fields with short placeholders, '
    'which the server discards. Otherwise set topic_supported to true.'
)
TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT = (
    'Topic check: the topic is mainly a label for the whole documents. A broad theme (overview, review, chapter or part '
    'name) or a generic label that names no subject (for example "Tổng quan", "Chương 1", "Homework 1") is supported. '
    'Set topic_supported to false only when the topic names a specific subject the documents do not teach, or is an '
    'everyday, personal, joking or offensive statement; then fill the required fields with short placeholders, which '
    'the server discards. Otherwise set topic_supported to true.'
)
