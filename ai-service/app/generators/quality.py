"""Shared quality gate and bounded repair for item-based learning objects (quiz, flashcard, slides)."""
from __future__ import annotations

import json
import re
from typing import Any

from pydantic import BaseModel

from app.services import grounding
from rag_pipeline import PipelineError


def generated_item_quality_issues(
    labels: list[str], citation_groups: list[list[int]], requested_count: int, available_evidence: int,
) -> list[str]:
    """Kiểm tra số lượng, độ trùng lặp và độ phủ nguồn trích dẫn của các mục được sinh."""
    normalized = [re.sub(r'\W+', ' ', label, flags=re.UNICODE).strip().casefold() for label in labels]
    issues: list[str] = []
    if len(labels) != requested_count:
        issues.append(f'expected {requested_count} items but received {len(labels)}')
    if len(set(normalized)) != len(normalized):
        issues.append('items contain duplicate or near-identical titles/prompts')
    cited = {index for group in citation_groups for index in group}
    minimum_sources = min(max(1, available_evidence), max(2, min(requested_count, 4)))
    if len(cited) < minimum_sources:
        issues.append(f'items rely on only {len(cited)} evidence locations; use at least {minimum_sources} when supported')
    return issues


def repair_structured_items_if_needed(
    *, draft: BaseModel, schema: type[BaseModel], issues: list[str], instruction: str, stage: str,
    quality_check: Any, available_sources: int, object_name: str,
) -> tuple[BaseModel, bool]:
    """Sửa lại bản nháp học liệu có cấu trúc nếu phát hiện lỗi chất lượng hoặc thiếu độ phủ nguồn."""
    if not issues:
        return draft, False
    repair_instruction = (
        f'{instruction}\n\nThe server rejected the first draft for these quality reasons: {"; ".join(issues)}.\n'
        'Repair the draft while staying strictly grounded. Preserve useful items, remove repetition, and broaden evidence '
        'coverage across the supplied sections. Return the required JSON schema only.\n\n'
        f'First draft JSON:\n{json.dumps(draft.model_dump(), ensure_ascii=False)}'
    )
    raw, _, _ = grounding.grounded_generation_cached(
        repair_instruction,
        schema,
        f'{stage}-quality-repair',
        available_sources,
        f'{object_name} quality repair',
    )
    repaired = schema.model_validate(raw)
    if quality_check(repaired):
        raise PipelineError(
            'LEARNING_OBJECT_QUALITY_INSUFFICIENT',
            'Gemini returned learning material that does not adequately cover the available evidence.',
            'quality_validation',
            502,
        )
    return repaired, True
