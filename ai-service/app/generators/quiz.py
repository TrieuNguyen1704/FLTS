"""Quiz generation for topic retrieval and whole-document scope."""
from __future__ import annotations

import re
from typing import Any

from app import config
from app.generators import document_outline
from app.generators.quality import generated_item_quality_issues, repair_structured_items_if_needed
from app.schemas.common import topic_data_block, TOPIC_REFUSAL_RULE, TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT, WHOLE_DOCUMENT_TEXT_RULES, QuizCitation
from app.schemas.quiz import QuizDraft, QuizGenerationRequest, QuizOutput, QuizQuestionOutput
from app.schemas.retrieval import SearchRequest
from app.services import grounding, retrieval, topic_guard
from app.services.citations import authoritative_citations
from rag_pipeline import PipelineError


def generate_topic_quiz(request: QuizGenerationRequest) -> dict[str, Any]:
    """Sinh bộ câu hỏi trắc nghiệm theo chủ đề dựa trên các đoạn tài liệu truy xuất được."""
    retrieved = retrieval.search_collection(SearchRequest(
        course_id=request.course_id,
        query=request.topic,
        top_k=request.top_k,
        document_ids=request.document_ids,
    ))
    matches = retrieved['matches']
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this quiz topic.', 'generation', 422)
    topic_guard.ensure_topic_supported(request.topic, matches)
    context = '\n\n'.join(
        f'[Source {index}] [Hierarchy] {" > ".join(match.get("heading_path") or []) or "not detected"}\n{match["content"]}'
        for index, match in enumerate(matches, start=1)
    )
    instruction = (
        'Create a Vietnamese single-choice educational quiz using only the numbered source chunks below.\n'
        + topic_data_block(request.topic)
        + f'- Question count: {request.question_count} | Difficulty: {request.difficulty}\n\n'
        'REQUIREMENTS:\n'
        '1. Grounding: Rely strictly on the conceptual facts in the provided source chunks. Each question must include valid citation_indexes referencing the supporting [Source] numbers.\n'
        '2. Formula & Notation Auditing (Auto-Correction): Textbooks may contain typos, font encoding artifacts, missing brackets, or malformed expressions. NEVER copy broken or garbled formulas verbatim. Intelligently detect, correct, and restore all mathematical, logical, chemical, or technical notations to their canonical, mathematically sound forms.\n'
        '3. LaTeX Formatting: Enclose all mathematical notations, equations, variables, set operations, and expressions in standard LaTeX using $...$ (or $$...$$ for block display) in question text, options, and explanations.\n'
        '4. Natural Presentation: Use clear, unambiguous, high-quality Vietnamese. Ensure questions and options are pedagogically sound and logically consistent.\n'
        '5. Strict Structure: Each question must have exactly four distinct options, one zero-based correct_index (0-3), and an evidence-backed explanation.\n\n'
        '6. Coverage: Questions must assess distinct supported concepts or reasoning skills; do not paraphrase the same fact repeatedly.\n'
        f'7. {TOPIC_REFUSAL_RULE}\n\n'
        f'Source chunks:\n{context}'
    )
    raw_draft, citation_repaired = grounding.grounded_generation_direct(
        instruction,
        QuizDraft,
        len(matches),
        'topic quiz',
        'QUIZ_GENERATION_FAILED',
        'Gemini could not generate a valid quiz.',
    )
    draft = QuizDraft.model_validate(raw_draft)

    if len(draft.questions) != request.question_count:
        raise PipelineError('QUIZ_SCHEMA_INVALID', 'Gemini returned a different number of questions than requested.', 'generation', 502)
    normalized_questions = [re.sub(r'\W+', ' ', item.question, flags=re.UNICODE).strip().casefold() for item in draft.questions]
    if len(set(normalized_questions)) != len(normalized_questions):
        raise PipelineError('QUIZ_SCHEMA_INVALID', 'Gemini returned duplicate quiz questions.', 'generation', 502)
    output_questions: list[QuizQuestionOutput] = []
    for question in draft.questions:
        if len({option.strip().casefold() for option in question.options}) != 4 or any(not option.strip() for option in question.options):
            raise PipelineError('QUIZ_SCHEMA_INVALID', 'Every quiz question must contain four distinct non-empty options.', 'generation', 502)
        if any(index < 1 or index > len(matches) for index in question.citation_indexes):
            raise PipelineError('UNGROUNDABLE_CITATION', 'Gemini returned a quiz citation outside the retrieved source set.', 'generation', 502)
        selected_indexes = list(dict.fromkeys(question.citation_indexes))
        citations = [QuizCitation(
            vector_id=matches[index - 1]['vector_id'],
            source_locator=matches[index - 1]['source_locator'],
            document_id=matches[index - 1]['document_id'],
            document_name=matches[index - 1]['document_name'],
        ) for index in selected_indexes]
        output_questions.append(QuizQuestionOutput(
            question=question.question,
            options=question.options,
            correct_index=question.correct_index,
            explanation=question.explanation,
            citations=citations,
        ))
    output = QuizOutput(title=draft.title, description=draft.description, questions=output_questions)
    return {
        'quiz': output.model_dump(),
        'retrieval': {
            'query': retrieved['query'],
            'match_count': len(matches),
            'citation_repair_applied': citation_repaired,
            'embedding_model': retrieved['embedding_model'],
            'collection': retrieved['collection'],
        },
        'generation_model': config.GENERATION_MODEL,
    }


def generate_whole_document_quiz(request: QuizGenerationRequest) -> dict[str, Any]:
    """Sinh bộ câu hỏi trắc nghiệm bao quát toàn bộ tài liệu từ dàn ý đã trích xuất."""
    matches, outline, retrieval_meta = document_outline.whole_document_generation_context(
        course_id=request.course_id, document_ids=request.document_ids, topic=request.topic,
        difficulty=request.difficulty, object_type='quiz', section_keys=request.section_keys,
    )
    instruction = (
        'Create a Vietnamese single-choice quiz from the complete grounded document outline below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Questions: {request.question_count}.\n'
        '- Distribute questions across distinct major sections instead of repeatedly testing one definition. Difficulty must '
        'change the cognitive work: easy recalls, medium applies/explains, hard compares or reasons across supported ideas.\n'
        '- Each question has exactly four distinct options, one correct_index, an evidence-backed explanation, and valid '
        'citation_indexes referencing [Evidence] numbers. Do not invent knowledge or citations.\n'
        '- Return exactly the requested number of questions, but prioritize meaningful curricular coverage over superficial wording variation.\n'
        + WHOLE_DOCUMENT_TEXT_RULES
        + f'- {TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT}\n\n'
        f'Complete document outline:\n{outline}'
    )
    raw, cache_hit, citation_repaired = grounding.grounded_generation_cached(
        instruction, QuizDraft, 'whole-document-quiz', len(matches), 'whole-document quiz',
    )
    draft = QuizDraft.model_validate(raw)

    def quality(candidate: QuizDraft) -> list[str]:
        """Kiểm tra chất lượng, tính hợp lệ của trích dẫn và số lượng lựa chọn cho bản nháp quiz."""
        issues = generated_item_quality_issues(
            [item.question for item in candidate.questions],
            [item.citation_indexes for item in candidate.questions],
            request.question_count,
            len(matches),
        )
        if any(index < 1 or index > len(matches) for item in candidate.questions for index in item.citation_indexes):
            issues.append('one or more citations are outside the grounded evidence set')
        if any(len({option.strip().casefold() for option in item.options}) != 4 for item in candidate.questions):
            issues.append('one or more questions do not have four distinct options')
        return issues

    draft, repaired = repair_structured_items_if_needed(
        draft=draft, schema=QuizDraft, issues=quality(draft), instruction=instruction,
        stage='whole-document-quiz', quality_check=quality,
        available_sources=len(matches), object_name='quiz',
    )
    output = QuizOutput(
        title=draft.title,
        description=draft.description,
        questions=[QuizQuestionOutput(
            question=item.question.strip(), options=[option.strip() for option in item.options],
            correct_index=item.correct_index, explanation=item.explanation.strip(),
            citations=authoritative_citations(item.citation_indexes, matches, 'quiz'),
        ) for item in draft.questions],
    )
    retrieval_meta.update({
        'final_cache_hit': cache_hit,
        'citation_repair_applied': citation_repaired,
        'quality_repair_applied': repaired,
    })
    return {'quiz': output.model_dump(), 'retrieval': retrieval_meta, 'generation_model': config.GENERATION_MODEL}
