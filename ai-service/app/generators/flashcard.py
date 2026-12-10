"""Flashcard generation for topic retrieval and whole-document scope."""
from __future__ import annotations

from typing import Any

from app import config
from app.generators import document_outline
from app.generators.quality import generated_item_quality_issues, repair_structured_items_if_needed
from app.schemas.common import topic_data_block, TOPIC_REFUSAL_RULE, TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT, WHOLE_DOCUMENT_TEXT_RULES, QuizCitation
from app.schemas.flashcard import FlashcardCardOutput, FlashcardDraft, FlashcardGenerationRequest, FlashcardOutput
from app.schemas.retrieval import SearchRequest
from app.services import grounding, retrieval, topic_guard
from app.services.citations import authoritative_citations
from app.services.retrieval import limit_matches_to_source_pages
from rag_pipeline import PipelineError


def generate_topic_flashcards(request: FlashcardGenerationRequest) -> dict[str, Any]:
    """Sinh bộ thẻ ghi nhớ theo chủ đề từ các đoạn tài liệu truy xuất được."""
    retrieved = retrieval.search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this flashcard topic.', 'generation', 422)
    topic_guard.ensure_topic_supported(request.topic, retrieved['matches'])

    context = '\n\n'.join(f'[Source {index}] {match["content"]}' for index, match in enumerate(matches, start=1))
    instruction = (
        'Create Vietnamese study flashcards using only the numbered source chunks below.\n'
        + topic_data_block(request.topic)
        + f'- Card count: {request.card_count} | Difficulty: {request.difficulty}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Each card must test one useful concept, definition, theorem, formula, or relationship grounded in the supplied sources.\n'
        '2. front must be a concise retrieval question or concept prompt; back must be a complete, self-contained answer.\n'
        '3. hint must help recall without revealing the full answer.\n'
        '4. Every card must contain valid citation_indexes referencing the supporting [Source] numbers; never invent a source number.\n'
        '5. Correct malformed technical notation and wrap every mathematical expression in standard LaTeX $...$ or $$...$$.\n'
        '6. Avoid duplicate cards, distribute cards across distinct supported concepts, and return exactly the requested number of cards.\n'
        f'7. {TOPIC_REFUSAL_RULE}\n\n'
        f'Source chunks:\n{context}'
    )
    raw_draft, citation_repaired = grounding.grounded_generation_direct(
        instruction,
        FlashcardDraft,
        len(matches),
        'topic flashcard',
        'FLASHCARD_GENERATION_FAILED',
        'Gemini could not generate valid flashcards.',
    )
    draft = FlashcardDraft.model_validate(raw_draft)

    if len(draft.cards) != request.card_count:
        raise PipelineError('FLASHCARD_SCHEMA_INVALID', 'Gemini returned a different number of cards than requested.', 'generation', 502)
    normalized_fronts = [card.front.strip().casefold() for card in draft.cards]
    if len(set(normalized_fronts)) != len(normalized_fronts):
        raise PipelineError('FLASHCARD_SCHEMA_INVALID', 'Gemini returned duplicate flashcards.', 'generation', 502)

    output_cards: list[FlashcardCardOutput] = []
    for card_index, card in enumerate(draft.cards, start=1):
        if any(index < 1 or index > len(matches) for index in card.citation_indexes):
            raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a flashcard citation outside the retrieved source set.', 'generation', 502)
        selected_indexes = list(dict.fromkeys(card.citation_indexes))
        citations = [QuizCitation(
            vector_id=matches[index - 1]['vector_id'],
            source_locator=matches[index - 1]['source_locator'],
            document_id=matches[index - 1]['document_id'],
            document_name=matches[index - 1]['document_name'],
        ) for index in selected_indexes]
        output_cards.append(FlashcardCardOutput(
            id=card_index,
            front=card.front.strip(),
            back=card.back.strip(),
            hint=card.hint.strip(),
            citations=citations,
        ))

    output = FlashcardOutput(title=draft.title, description=draft.description, cards=output_cards)
    return {
        'flashcards': output.model_dump(),
        'retrieval': {
            'query': retrieved['query'],
            'match_count': len(matches),
            'max_pages': request.max_pages,
            'citation_repair_applied': citation_repaired,
            'embedding_model': retrieved['embedding_model'],
            'collection': retrieved['collection'],
        },
        'generation_model': config.GENERATION_MODEL,
    }


def generate_whole_document_flashcards(request: FlashcardGenerationRequest) -> dict[str, Any]:
    """Sinh bộ thẻ ghi nhớ bao quát toàn bộ tài liệu từ dàn ý đã trích xuất."""
    matches, outline, retrieval_meta = document_outline.whole_document_generation_context(
        course_id=request.course_id, document_ids=request.document_ids, topic=request.topic,
        difficulty=request.difficulty, object_type='flashcard', section_keys=request.section_keys,
    )
    instruction = (
        'Create Vietnamese retrieval-practice flashcards from the complete grounded document outline below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Cards: {request.card_count}.\n'
        '- Cover distinct major sections and a balanced mix of concepts, relationships, formulas, and applications. '
        'Do not create several cards that test the same fact with different wording.\n'
        '- front is a concise recall prompt, back is a complete answer, hint aids recall without revealing the answer, '
        'and citation_indexes must reference valid [Evidence] numbers only.\n'
        '- Return exactly the requested card count and remain strictly grounded.\n'
        + WHOLE_DOCUMENT_TEXT_RULES
        + f'- {TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT}\n\n'
        f'Complete document outline:\n{outline}'
    )
    raw, cache_hit, citation_repaired = grounding.grounded_generation_cached(
        instruction, FlashcardDraft, 'whole-document-flashcard', len(matches), 'whole-document flashcard',
    )
    draft = FlashcardDraft.model_validate(raw)

    def quality(candidate: FlashcardDraft) -> list[str]:
        """Kiểm tra chất lượng và tính hợp lệ của chỉ số trích dẫn cho bản nháp flashcard."""
        issues = generated_item_quality_issues(
            [item.front for item in candidate.cards], [item.citation_indexes for item in candidate.cards],
            request.card_count, len(matches),
        )
        if any(index < 1 or index > len(matches) for item in candidate.cards for index in item.citation_indexes):
            issues.append('one or more citations are outside the grounded evidence set')
        return issues

    draft, repaired = repair_structured_items_if_needed(
        draft=draft, schema=FlashcardDraft, issues=quality(draft), instruction=instruction,
        stage='whole-document-flashcard', quality_check=quality,
        available_sources=len(matches), object_name='flashcard',
    )
    cards = [FlashcardCardOutput(
        id=index, front=item.front.strip(), back=item.back.strip(), hint=item.hint.strip(),
        citations=authoritative_citations(item.citation_indexes, matches, 'flashcard'),
    ) for index, item in enumerate(draft.cards, start=1)]
    retrieval_meta.update({
        'final_cache_hit': cache_hit,
        'citation_repair_applied': citation_repaired,
        'quality_repair_applied': repaired,
    })
    return {
        'flashcards': FlashcardOutput(title=draft.title, description=draft.description, cards=cards).model_dump(),
        'retrieval': retrieval_meta,
        'generation_model': config.GENERATION_MODEL,
    }
