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
# Topic guard (see app/services/topic_guard.py). Values are cosine similarities (1 - Chroma cosine
# distance) of the best retrieved chunk, calibrated on 2026-11-09 with gemini-embedding-2 over five
# real course documents (evaluation/topic_guard_set.json, results in evaluation/results/):
#   on-topic 0.5296-0.7722, off-topic 0.4382-0.5341 -> the ranges overlap, so the Gemini judge decides.
# The floor only rejects clearly unrelated topics without a provider call: 0.48 keeps ~0.05 margin
# below the lowest valid topic. "High" relevance starts above the highest off-topic value.
TOPIC_MIN_SIMILARITY = float(os.getenv('TOPIC_MIN_SIMILARITY', '0.48'))
TOPIC_HIGH_SIMILARITY = float(os.getenv('TOPIC_HIGH_SIMILARITY', '0.60'))
TOPIC_JUDGE_ENABLED = os.getenv('TOPIC_JUDGE_ENABLED', '1') != '0'
