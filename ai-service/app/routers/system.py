"""Unauthenticated health endpoint used by Docker Compose."""
from __future__ import annotations

import os
from typing import Any

from fastapi import APIRouter

from app import config

router = APIRouter()


@router.get('/health')
def health() -> dict[str, Any]:
    """Kiểm tra trạng thái hoạt động của dịch vụ AI và cấu hình mô hình hiện tại."""
    return {
        'status': 'ok', 'service': 'fastapi-rag', 'embedding_model': config.EMBEDDING_MODEL,
        'generation_model': config.GENERATION_MODEL, 'vector_store': 'chromadb',
        'gemini_configured': bool(os.getenv('GEMINI_API_KEY')),
    }
