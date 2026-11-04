from __future__ import annotations

from app.generators import document_outline
from app.generators import flashcard as flashcard_generator
from app.services import grounding
from app.generators import quiz as quiz_generator
from app.generators import slides as slide_generator
from app.schemas.flashcard import FlashcardDraft, FlashcardGenerationRequest
from app.schemas.quiz import QuizGenerationRequest
from app.schemas.slide import SlideGenerationRequest


def evidence_matches() -> list[dict]:
    return [{
        'vector_id': f'11:20:{index}',
        'content': f'Grounded concept {index + 1}',
        'document_id': 11,
        'document_name': 'course.pdf',
        'source_locator': f'page {index + 1}',
    } for index in range(6)]


def context_result(*_args, **_kwargs):
    return evidence_matches(), '[Batch outline 1]\n- [Evidence 1] Concept', {
        'scope_mode': 'whole_document', 'match_count': 30, 'batch_count': 2,
    }


def test_whole_document_quiz_uses_distributed_grounded_evidence(monkeypatch) -> None:
    monkeypatch.setattr(document_outline, 'whole_document_generation_context', context_result)
    monkeypatch.setattr(grounding, 'grounded_generation_cached', lambda *_args, **_kwargs: ({
        'title': 'Course quiz', 'description': '',
        'questions': [{
            'question': f'Question {index + 1}?',
            'options': ['A', 'B', 'C', 'D'],
            'correct_index': index % 4,
            'explanation': 'Grounded explanation.',
            'citation_indexes': [index + 1],
        } for index in range(3)],
    }, False, False))

    result = quiz_generator.generate_whole_document_quiz(QuizGenerationRequest(
        course_id=4, topic='Entire course', question_count=3,
        document_ids=[11], scope_mode='whole_document',
    ))

    assert result['retrieval']['scope_mode'] == 'whole_document'
    assert [item['citations'][0]['vector_id'] for item in result['quiz']['questions']] == [
        '11:20:0', '11:20:1', '11:20:2',
    ]


def test_whole_document_flashcards_and_slides_preserve_requested_shape(monkeypatch) -> None:
    monkeypatch.setattr(document_outline, 'whole_document_generation_context', context_result)

    def generated(_instruction, schema, _stage, *_args, **_kwargs):
        if schema is FlashcardDraft:
            return ({
                'title': 'Course cards', 'description': '',
                'cards': [{
                    'front': f'Concept {index + 1}?', 'back': f'Answer {index + 1}', 'hint': 'Recall it',
                    'citation_indexes': [(index % 4) + 1],
                } for index in range(5)],
            }, False, False)
        return ({
            'title': 'Course slides', 'description': '',
            'slides': [{
                'title': f'Slide {index + 1}',
                'layout': 'title' if index == 0 else 'summary' if index == 4 else 'bullet_points',
                'bullet_points': ['Point one', 'Point two', 'Point three'],
                'speaker_notes': 'Grounded teaching notes.',
                'citation_indexes': [(index % 4) + 1],
            } for index in range(5)],
        }, False, False)

    monkeypatch.setattr(grounding, 'grounded_generation_cached', generated)
    flashcards = flashcard_generator.generate_whole_document_flashcards(FlashcardGenerationRequest(
        course_id=4, topic='Entire course', card_count=5, document_ids=[11], scope_mode='whole_document',
    ))
    slides = slide_generator.generate_whole_document_slides(SlideGenerationRequest(
        course_id=4, topic='Entire course', slide_count=5, document_ids=[11], scope_mode='whole_document',
    ))

    assert len(flashcards['flashcards']['cards']) == 5
    assert len(slides['slides']['slides']) == 5
    assert flashcards['retrieval']['quality_repair_applied'] is False
    assert slides['retrieval']['quality_repair_applied'] is False
