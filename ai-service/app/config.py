"""Environment-driven settings for the AI service.

Other modules read these values as ``config.NAME`` at call time, so a test can patch one attribute
here instead of every module that uses it.
"""
from __future__ import annotations

import logging
import os

# Uvicorn configures this logger in the container, so provider failures are retained for operators without reaching browsers.
LOGGER = logging.getLogger('uvicorn.error')
COLLECTION_NAME = os.getenv('CHROMA_COLLECTION', 'flts_document_chunks')
STAGING_COLLECTION_NAME = os.getenv('CHROMA_STAGING_COLLECTION', f'{COLLECTION_NAME}_staging')
EMBEDDING_MODEL = os.getenv('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-2')
GENERATION_MODEL = os.getenv('GEMINI_GENERATION_MODEL', 'gemini-3.5-flash-lite')
EMBEDDING_BATCH_SIZE = int(os.getenv('GEMINI_EMBEDDING_BATCH_SIZE', '40'))
EMBEDDING_MAX_RETRIES = int(os.getenv('GEMINI_EMBEDDING_MAX_RETRIES', '4'))
EMBEDDING_RETRY_BASE_SECONDS = float(os.getenv('GEMINI_EMBEDDING_RETRY_BASE_SECONDS', '5'))
EMBEDDING_RETRY_MAX_SECONDS = float(os.getenv('GEMINI_EMBEDDING_RETRY_MAX_SECONDS', '60'))
GENERATION_MAX_RETRIES = int(os.getenv('GEMINI_GENERATION_MAX_RETRIES', '3'))
GENERATION_RETRY_BASE_SECONDS = float(os.getenv('GEMINI_GENERATION_RETRY_BASE_SECONDS', '3'))
# Interactive retrieval/evidence must respond promptly. Long retries are reserved for the queue worker.
EMBEDDING_QUERY_MAX_RETRIES = int(os.getenv('GEMINI_QUERY_MAX_RETRIES', '1'))
HIERARCHICAL_CACHE_PATH = os.getenv('AI_CACHE_PATH', '/data/hierarchical-cache.sqlite3')
HIERARCHICAL_PROMPT_VERSION = 'document-outline-v3'
