"""Interactive slide generation for topic retrieval and whole-document scope."""
from __future__ import annotations

import re
from typing import Any

from app import config
from app.generators import document_outline
from app.generators.quality import generated_item_quality_issues, repair_structured_items_if_needed
from app.schemas.common import topic_data_block, TOPIC_REFUSAL_RULE, TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT, WHOLE_DOCUMENT_TEXT_RULES
from app.schemas.retrieval import SearchRequest
from app.schemas.slide import SlideDraft, SlideGenerationRequest, SlideItem, SlidePayload
from app.services import grounding, retrieval, topic_guard
from app.services.citations import authoritative_citations
from app.services.retrieval import limit_matches_to_source_pages
from rag_pipeline import PipelineError


def generate_topic_slides(request: SlideGenerationRequest) -> dict[str, Any]:
    """Sinh bộ slide bài giảng theo chủ đề dựa trên các đoạn tài liệu truy xuất được."""
    retrieved = retrieval.search_collection(SearchRequest(
        course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this slide topic.', 'generation', 422)
    topic_guard.ensure_topic_supported(request.topic, retrieved['matches'])
    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create a Vietnamese interactive lecture slide deck using only the numbered source chunks below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Slide count: {request.slide_count}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Return exactly the requested number of slides in a coherent teaching sequence.\n'
        '2. Each slide has a concise title, 3-5 concise bullet_points, practical speaker_notes, and valid citation_indexes.\n'
        '3. Use title for the opening slide, summary for the final slide, and bullet_points for the remaining slides.\n'
        '4. Do not return source metadata; the server maps citation_indexes to authoritative retrieval metadata.\n'
        '5. Correct malformed notation and wrap mathematical expressions in standard LaTeX $...$ or $$...$$.\n'
        '6. Do not add facts absent from the context, and do not repeat the same concept across several slides.\n'
        f'7. {TOPIC_REFUSAL_RULE}\n\n'
        f'Source chunks:\n{context}'
    )
    raw_draft, citation_repaired = grounding.grounded_generation_direct(
        instruction,
        SlideDraft,
        len(matches),
        'topic slide',
        'SLIDE_GENERATION_FAILED',
        'Gemini could not generate valid slides.',
    )
    draft = SlideDraft.model_validate(raw_draft)

    if len(draft.slides) != request.slide_count:
        raise PipelineError('SLIDE_SCHEMA_INVALID', 'Gemini returned a different number of slides than requested.', 'generation', 502)
    normalized_titles = [re.sub(r'\W+', ' ', item.title, flags=re.UNICODE).strip().casefold() for item in draft.slides]
    if len(set(normalized_titles)) != len(normalized_titles):
        raise PipelineError('SLIDE_SCHEMA_INVALID', 'Gemini returned duplicate slide topics.', 'generation', 502)
    slides = [SlideItem(
        slide_number=index,
        title=slide.title.strip(), layout=slide.layout,
        bullet_points=[point.strip() for point in slide.bullet_points],
        speaker_notes=slide.speaker_notes.strip(),
        citations=authoritative_citations(slide.citation_indexes, matches, 'slide'),
    ) for index, slide in enumerate(draft.slides, start=1)]
    payload = SlidePayload(title=draft.title, description=draft.description, slides=slides)
    return {
        'slides': payload.model_dump(),
        'retrieval': {'query': retrieved['query'], 'match_count': len(matches), 'max_pages': request.max_pages,
                      'citation_repair_applied': citation_repaired,
                      'embedding_model': retrieved['embedding_model'], 'collection': retrieved['collection']},
        'generation_model': config.GENERATION_MODEL,
    }


def generate_whole_document_slides(request: SlideGenerationRequest) -> dict[str, Any]:
    """Sinh bộ slide bài giảng bao quát toàn bộ tài liệu từ dàn ý đã trích xuất."""
    matches, outline, retrieval_meta = document_outline.whole_document_generation_context(
        course_id=request.course_id, document_ids=request.document_ids, topic=request.topic,
        difficulty=request.difficulty, object_type='slide', section_keys=request.section_keys,
    )
    instruction = (
        'Create a coherent Vietnamese lecture slide deck from the complete grounded document outline below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Slides: {request.slide_count}.\n'
        '- Build a teaching sequence that covers distinct major sections: orientation, key concepts and relationships, '
        'supported applications/examples, then synthesis. Do not repeat one concept across multiple slides.\n'
        '- Every slide needs 3-5 concise bullet_points, useful speaker_notes, and valid citation_indexes referencing '
        '[Evidence] numbers. Use title layout first, summary last, and bullet_points between them.\n'
        '- Return exactly the requested slide count and remain strictly grounded.\n'
        + WHOLE_DOCUMENT_TEXT_RULES
        + f'- {TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT}\n\n'
        f'Complete document outline:\n{outline}'
    )
    raw, cache_hit, citation_repaired = grounding.grounded_generation_cached(
        instruction, SlideDraft, 'whole-document-slides', len(matches), 'whole-document slides',
    )
    draft = SlideDraft.model_validate(raw)

    def quality(candidate: SlideDraft) -> list[str]:
        """Kiểm tra chất lượng và tính hợp lệ của chỉ số trích dẫn cho bản nháp slide."""
        issues = generated_item_quality_issues(
            [item.title for item in candidate.slides], [item.citation_indexes for item in candidate.slides],
            request.slide_count, len(matches),
        )
        if any(index < 1 or index > len(matches) for item in candidate.slides for index in item.citation_indexes):
            issues.append('one or more citations are outside the grounded evidence set')
        return issues

    draft, repaired = repair_structured_items_if_needed(
        draft=draft, schema=SlideDraft, issues=quality(draft), instruction=instruction,
        stage='whole-document-slides', quality_check=quality,
        available_sources=len(matches), object_name='slide',
    )
    slides = [SlideItem(
        slide_number=index, title=item.title.strip(), layout=item.layout,
        bullet_points=[point.strip() for point in item.bullet_points], speaker_notes=item.speaker_notes.strip(),
        citations=authoritative_citations(item.citation_indexes, matches, 'slide'),
    ) for index, item in enumerate(draft.slides, start=1)]
    retrieval_meta.update({
        'final_cache_hit': cache_hit,
        'citation_repair_applied': citation_repaired,
        'quality_repair_applied': repaired,
    })
    return {
        'slides': SlidePayload(title=draft.title, description=draft.description, slides=slides).model_dump(),
        'retrieval': retrieval_meta,
        'generation_model': config.GENERATION_MODEL,
    }
