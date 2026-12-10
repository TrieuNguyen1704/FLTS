"""Learning-object generation endpoints; each dispatches on scope_mode (topic or whole_document)."""
from __future__ import annotations

from typing import Any

from fastapi import APIRouter, Depends

from app.generators import flashcard, mindmap, quiz, slides
from app.schemas.flashcard import FlashcardGenerationRequest
from app.schemas.mindmap import MindmapGenerationRequest
from app.schemas.quiz import QuizGenerationRequest
from app.schemas.slide import SlideGenerationRequest
from app.security import require_service_token

router = APIRouter(dependencies=[Depends(require_service_token)])


@router.post('/internal/v1/generation/quiz')
def generate_quiz(request: QuizGenerationRequest) -> dict[str, Any]:
    """Sinh bộ câu hỏi trắc nghiệm theo toàn bộ tài liệu hoặc theo chủ đề."""
    if request.scope_mode == 'whole_document':
        return quiz.generate_whole_document_quiz(request)
    return quiz.generate_topic_quiz(request)


@router.post('/internal/v1/learning-objects/generate-flashcards')
def generate_flashcards(request: FlashcardGenerationRequest) -> dict[str, Any]:
    """Sinh bộ thẻ ghi nhớ (flashcard) theo toàn bộ tài liệu hoặc theo chủ đề."""
    if request.scope_mode == 'whole_document':
        return flashcard.generate_whole_document_flashcards(request)
    return flashcard.generate_topic_flashcards(request)


@router.post('/internal/v1/learning-objects/generate-mindmap')
def generate_mindmap(request: MindmapGenerationRequest) -> dict[str, Any]:
    """Sinh sơ đồ tư duy (mindmap) theo toàn bộ tài liệu hoặc theo chủ đề."""
    if request.scope_mode == 'whole_document':
        return mindmap.generate_whole_document_mindmap(request)
    return mindmap.generate_topic_mindmap(request)


@router.post('/internal/v1/learning-objects/generate-slides')
def generate_slides(request: SlideGenerationRequest) -> dict[str, Any]:
    """Sinh dàn ý bài giảng dạng slide theo toàn bộ tài liệu hoặc theo chủ đề."""
    if request.scope_mode == 'whole_document':
        return slides.generate_whole_document_slides(request)
    return slides.generate_topic_slides(request)
