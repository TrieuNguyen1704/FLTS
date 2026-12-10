"""Lecturer evidence answer grounded in retrieved course chunks."""
from __future__ import annotations

import json
from typing import Any

from google.genai import types

from app import config
from app.schemas.retrieval import Citation, EvidenceDraft, EvidenceOutput, EvidenceRequest, SearchRequest
from app.services import gemini, retrieval
from rag_pipeline import PipelineError


def generate_evidence(request: EvidenceRequest) -> dict[str, Any]:
    """Truy xuất ngữ cảnh liên quan và sinh câu trả lời kèm trích dẫn nguồn xác thực cho giảng viên."""
    retrieved = retrieval.search_collection(SearchRequest(course_id=request.course_id, query=request.prompt, top_k=request.top_k))
    matches = retrieved['matches']
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this request.', 'generation', 422)
    context = '\n\n'.join(
        f'[Source {index}] [Hierarchy] {" > ".join(match.get("heading_path") or []) or "not detected"}\n{match["content"]}'
        for index, match in enumerate(matches, start=1)
    )
    instruction = (
        'Answer only from the source chunks below. Return Vietnamese JSON following the schema. '
        'citation_indexes must contain one or more supplied Source numbers and must not invent any number. '\
        f'\n\nQuestion: {request.prompt}\n\nSource chunks:\n{context}'
    )
    try:
        client = gemini.gemini_client()
        response = client.models.generate_content(
            model=config.GENERATION_MODEL,
            contents=instruction,
            config=types.GenerateContentConfig(response_mime_type='application/json', response_json_schema=EvidenceDraft.model_json_schema()),
        )
        draft = EvidenceDraft.model_validate(json.loads(response.text))
    except PipelineError:
        raise
    except Exception as exc:
        print(f'Gemini evidence-generation failure type: {type(exc).__name__}', flush=True)
        config.LOGGER.exception('Gemini evidence-generation request failed')
        if gemini.is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Please retry shortly.', 'generation', 429) from exc
        raise PipelineError('GENERATION_FAILED', 'Gemini could not generate grounded evidence.', 'generation', 502) from exc
    if any(index < 1 or index > len(matches) for index in draft.citation_indexes):
        raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a citation outside the retrieved source set.', 'generation', 502)
    selected_indexes = list(dict.fromkeys(draft.citation_indexes))
    output = EvidenceOutput(
        answer=draft.answer,
        limitations=draft.limitations,
        citations=[Citation(vector_id=matches[index - 1]['vector_id'], source_locator=matches[index - 1]['source_locator']) for index in selected_indexes],
    )
    return {'evidence': output.model_dump(), 'retrieval': retrieved}
