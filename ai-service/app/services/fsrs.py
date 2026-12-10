"""FSRS spaced-repetition scheduling (no Gemini or ChromaDB involvement)."""
from __future__ import annotations

import json
from datetime import timezone
from typing import Any

from fsrs import Card as FsrsCard, Rating as FsrsRating, Scheduler as FsrsScheduler

from app.schemas.fsrs import FsrsScheduleRequest


def schedule_review(request: FsrsScheduleRequest) -> dict[str, Any]:
    """Tính toán lịch ôn tập lặp lại ngắt quãng FSRS cho một lượt đánh giá mà không gọi Gemini hay ChromaDB."""
    reviewed_at = request.reviewed_at.astimezone(timezone.utc)
    card = FsrsCard.from_json(json.dumps(request.card)) if request.card else FsrsCard()
    scheduler = FsrsScheduler(desired_retention=request.desired_retention, enable_fuzzing=False)
    updated, review_log = scheduler.review_card(card, FsrsRating(request.rating), review_datetime=reviewed_at)
    return {
        'card': json.loads(updated.to_json()),
        'review_log': json.loads(review_log.to_json()),
        'state': updated.state.name.lower(),
        'due_at': updated.due.isoformat(),
        'stability': updated.stability,
        'difficulty': updated.difficulty,
        'retrievability': scheduler.get_card_retrievability(updated, current_datetime=reviewed_at),
        'interval_seconds': max(0, int((updated.due - reviewed_at).total_seconds())),
    }
