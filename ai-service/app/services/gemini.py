"""Gemini client, provider error classification, retry policy, structured generation and embeddings."""
from __future__ import annotations

import os
import re
import threading
import time
from typing import Any

from google import genai
from google.genai import types
from pydantic import BaseModel

from app import config
from rag_pipeline import PipelineError


def gemini_client() -> genai.Client:
    """Khởi tạo Gemini client từ biến môi trường GEMINI_API_KEY, báo lỗi nếu chưa cấu hình."""
    api_key = os.getenv('GEMINI_API_KEY', '')
    if not api_key:
        raise PipelineError('GEMINI_NOT_CONFIGURED', 'GEMINI_API_KEY is not configured for the local AI service.', 'embedding', 503)
    return genai.Client(api_key=api_key)


def extract_provider_retry_delay(err_str: str) -> float | None:
    """Trích xuất thời gian chờ thử lại (giây) từ thông báo lỗi của nhà cung cấp Gemini nếu có."""
    match = re.search(r'retry in\s+([0-9.]+)\s*s', err_str, re.IGNORECASE)
    if match:
        try:
            return float(match.group(1)) + 2.0
        except ValueError:
            pass
    match_delay = re.search(r'retryDelay[\'":\s]+([0-9.]+)', err_str, re.IGNORECASE)
    if match_delay:
        try:
            return float(match_delay.group(1)) + 2.0
        except ValueError:
            pass
    return None


def embedding_retry_delay(err_str: str, failed_attempt: int) -> float:
    """Tính thời gian chờ theo hàm mũ nhưng không sớm hơn khuyến nghị thử lại từ Gemini."""
    exponential_delay = config.EMBEDDING_RETRY_BASE_SECONDS * (2 ** max(0, failed_attempt - 1))
    provider_delay = extract_provider_retry_delay(err_str) or 0.0
    return min(config.EMBEDDING_RETRY_MAX_SECONDS, max(exponential_delay, provider_delay))


def is_rate_limited(exception: Exception) -> bool:
    """Kiểm tra ngoại lệ có phải do vượt giới hạn tần suất (429 / RESOURCE_EXHAUSTED) hay không."""
    message = str(exception)
    return 'RESOURCE_EXHAUSTED' in message or '429' in message


def is_provider_unavailable(exception: Exception) -> bool:
    """Kiểm tra ngoại lệ có phải lỗi tạm thời từ phía máy chủ Gemini (503/500) hay không."""
    message = str(exception)
    return any(marker in message for marker in ('503', 'UNAVAILABLE', 'high demand', 'INTERNAL'))


USAGE_LOCK = threading.Lock()
# Process-wide provider usage, read before/after an ingestion to report calls and tokens (cost).
USAGE: dict[str, int] = {
    'generation_calls': 0, 'prompt_tokens': 0, 'output_tokens': 0,
    'embedding_requests': 0, 'embedding_items': 0, 'embedding_characters': 0,
}


def record_usage(**values: int) -> None:
    """Cộng dồn số liệu sử dụng API (lượt gọi, token, ký tự) vào bộ đếm an toàn đa luồng."""
    with USAGE_LOCK:
        for key, value in values.items():
            USAGE[key] = USAGE.get(key, 0) + int(value or 0)


def usage_snapshot() -> dict[str, int]:
    """Trả về bản sao bộ đếm mức sử dụng Gemini hiện tại của tiến trình."""
    with USAGE_LOCK:
        return dict(USAGE)


def usage_since(before: dict[str, int]) -> dict[str, int]:
    """Tính phần chênh lệch mức sử dụng Gemini kể từ mốc snapshot trước đó."""
    after = usage_snapshot()
    return {key: after.get(key, 0) - before.get(key, 0) for key in after}


def generate_structured_content(instruction: str, schema: type[BaseModel], stage: str):
    """Gọi Gemini sinh dữ liệu JSON có cấu trúc tuân theo schema Pydantic chỉ định."""
    return _generate(instruction, types.GenerateContentConfig(
        response_mime_type='application/json',
        response_json_schema=schema.model_json_schema(),
    ), stage)


def read_page_image(image: bytes, mime_type: str, instruction: str) -> str:
    """Chuyển ảnh trang tài liệu thành văn bản bằng mô hình sinh nội dung (OCR cho trang không có lớp chữ)."""
    response = _generate([types.Part.from_bytes(data=image, mime_type=mime_type), instruction], None, 'ocr')
    return response.text or ''


def _generate(contents: Any, generation_config: types.GenerateContentConfig | None, stage: str):
    """Gọi API sinh nội dung và thử lại khi gặp lỗi 5xx tạm thời mà không nuốt lỗi quota hay dữ liệu."""
    attempts = max(1, config.GENERATION_MAX_RETRIES)
    client = gemini_client()
    for attempt in range(attempts):
        try:
            response = client.models.generate_content(
                model=config.GENERATION_MODEL,
                contents=contents,
                config=generation_config,
            )
            usage = getattr(response, 'usage_metadata', None)
            record_usage(
                generation_calls=1,
                prompt_tokens=getattr(usage, 'prompt_token_count', 0) or 0,
                output_tokens=getattr(usage, 'candidates_token_count', 0) or 0,
            )
            return response
        except Exception as exc:
            if not is_provider_unavailable(exc) or attempt + 1 >= attempts:
                raise
            delay = config.GENERATION_RETRY_BASE_SECONDS * (2 ** attempt)
            config.LOGGER.warning(
                'Gemini generation temporarily unavailable stage=%s attempt=%s/%s; retrying in %.1fs',
                stage, attempt + 1, attempts, delay,
            )
            time.sleep(delay)
    raise RuntimeError('Generation retry loop exhausted unexpectedly.')


def embed(contents: list[str], task_type: str) -> list[list[float]]:
    """Tạo vector embedding 768 chiều theo từng lô cho danh sách văn bản bằng Gemini với cơ chế thử lại."""
    if not contents:
        return []
    config_kwargs: dict[str, Any] = {'task_type': task_type}
    if 'gemini-embedding' in config.EMBEDDING_MODEL:
        config_kwargs['output_dimensionality'] = 768
    client = gemini_client()
    vectors: list[list[float]] = []
    batch_size = config.EMBEDDING_BATCH_SIZE
    total_batches = (len(contents) + batch_size - 1) // batch_size
    try:
        for idx in range(0, len(contents), batch_size):
            batch = contents[idx:idx + batch_size]
            batch_num = idx // batch_size + 1
            print(f'Embedding batch {batch_num}/{total_batches} ({len(batch)} items)...', flush=True)
            formatted_contents = [types.Content(parts=[types.Part.from_text(text=item)]) for item in batch]
            max_retries = config.EMBEDDING_QUERY_MAX_RETRIES if task_type == 'RETRIEVAL_QUERY' else config.EMBEDDING_MAX_RETRIES
            for attempt in range(max_retries):
                try:
                    response = client.models.embed_content(
                        model=config.EMBEDDING_MODEL,
                        contents=formatted_contents,
                        config=types.EmbedContentConfig(**config_kwargs),
                    )
                    for item in response.embeddings:
                        vectors.append(list(item.values))
                    record_usage(
                        embedding_requests=1, embedding_items=len(batch),
                        embedding_characters=sum(len(value) for value in batch),
                    )
                    time.sleep(1.0)
                    break
                except Exception as exc:
                    err_str = str(exc)
                    if is_rate_limited(exc):
                        if attempt + 1 >= max_retries:
                            raise PipelineError(
                                'GEMINI_RATE_LIMITED',
                                'Gemini is temporarily rate limited. Please retry shortly.',
                                'embedding',
                                429,
                            ) from exc
                        delay = embedding_retry_delay(err_str, attempt + 1)
                        print(f'Rate limit reached on batch {batch_num} (attempt {attempt + 1}/{max_retries}). Waiting {delay:.1f}s...', flush=True)
                        time.sleep(delay)
                    else:
                        raise
            else:
                raise RuntimeError(f'Failed to embed batch {batch_num} after {max_retries} attempts.')
    except PipelineError:
        raise
    except Exception as exc:
        # Keep provider diagnostics in internal logs instead of returning them to Laravel for persistence.
        config.LOGGER.exception('Gemini embedding request failed')
        raise PipelineError('EMBEDDING_FAILED', 'Gemini could not create document embeddings.', 'embedding', 502) from exc
    if len(vectors) != len(contents) or any(len(vector) != 768 for vector in vectors):
        raise PipelineError('EMBEDDING_DIMENSION_INVALID', 'Gemini did not return the expected 768-dimensional embeddings.', 'embedding', 502)
    return vectors
