"""Grounded structured generation: SQLite result cache, citation validation and bounded repair.

The cache key formula is unchanged from the original single-file service, so entries already
stored in the ``ai_cache`` volume remain valid.
"""
from __future__ import annotations

import hashlib
import json
import os
import re
import sqlite3
from datetime import datetime, timezone
from typing import Any, Callable

from pydantic import BaseModel

from app import config
from app.generators.mindmap_structure import clean_mindmap_draft_node
from app.schemas.flashcard import FlashcardDraft
from app.schemas.mindmap import MindmapDraft, MindmapDraftNode, MindmapPathDraft
from app.schemas.quiz import QuizDraft
from app.schemas.slide import SlideDraft
from app.schemas.summary import SectionSummaryDraft
from app.services import gemini
from rag_pipeline import PipelineError


def hierarchical_cache_connection() -> sqlite3.Connection:
    """Mở kết nối SQLite tới cache sinh dữ liệu phân cấp và tạo bảng nếu chưa tồn tại."""
    directory = os.path.dirname(config.HIERARCHICAL_CACHE_PATH)
    if directory:
        os.makedirs(directory, exist_ok=True)
    connection = sqlite3.connect(config.HIERARCHICAL_CACHE_PATH, timeout=30)
    connection.execute(
        'CREATE TABLE IF NOT EXISTS generation_cache ('
        'cache_key TEXT PRIMARY KEY, payload_json TEXT NOT NULL, created_at TEXT NOT NULL)'
    )
    return connection


def structured_generation_cache_key(instruction: str, schema: type[BaseModel], stage: str) -> str:
    """Tạo khóa cache SHA-256 ổn định từ mô hình, phiên bản prompt, giai đoạn, schema và instruction."""
    return hashlib.sha256(json.dumps({
        'model': config.GENERATION_MODEL,
        'prompt_version': config.HIERARCHICAL_PROMPT_VERSION,
        'stage': stage,
        'schema': schema.__name__,
        'instruction': instruction,
    }, sort_keys=True, ensure_ascii=False).encode('utf-8')).hexdigest()


# Gemini sometimes writes LaTeX with a single backslash inside JSON strings, so "\\frac", "\\bar" and
# "\\times" parse as form feed, backspace and tab. Those characters never belong in learning material.
LATEX_CONTROL_ESCAPES = {'\x0c': '\\f', '\x08': '\\b', '\t': '\\t', '\r': '\\r'}


def restore_latex_escapes(value: Any) -> Any:
    """Khôi phục các ký tự điều khiển bị JSON escape nhầm trong lệnh LaTeX (như \\frac, \\bar, \\times, \\neq)."""
    if isinstance(value, str):
        value = re.sub('[\x0c\x08\t\r](?=[A-Za-z])', lambda match: LATEX_CONTROL_ESCAPES[match.group()], value)
        return re.sub(r'\$[^$]+\$', lambda match: re.sub('\n(?=[A-Za-z])', lambda _: '\\n', match.group()), value)
    if isinstance(value, list):
        return [restore_latex_escapes(item) for item in value]
    if isinstance(value, dict):
        return {key: restore_latex_escapes(item) for key, item in value.items()}
    return value


# Evidence numbers copied into the text ("... ký hiệu bằng chữ in hoa [28, 29].") duplicate the
# citations the server already stores per item, and mean nothing to learners.
TRAILING_EVIDENCE_MARKERS = re.compile(r'(?<=\S)(?:\s*\[(?:(?:Evidence|Source)\s*)?\d+(?:\s*,\s*\d+)*\])+(?=[.;:!?]?\s*$)')


def strip_evidence_markers(value: Any) -> Any:
    """Loại bỏ các nhãn trích dẫn thừa ở cuối câu (như [28, 29]) mà mô hình sao chép vào nội dung."""
    if isinstance(value, str):
        return TRAILING_EVIDENCE_MARKERS.sub('', value)
    if isinstance(value, list):
        return [strip_evidence_markers(item) for item in value]
    if isinstance(value, dict):
        return {key: strip_evidence_markers(item) for key, item in value.items()}
    return value


def validated_structured_payload(
    payload: dict[str, Any],
    schema: type[BaseModel],
    semantic_validator: Callable[[BaseModel], None] | None = None,
) -> dict[str, Any]:
    """Làm sạch, kiểm tra cấu trúc Pydantic và xác thực ràng buộc nghiệp vụ trước khi dùng kết quả từ mô hình."""
    payload = strip_evidence_markers(restore_latex_escapes(payload))
    if schema is MindmapDraft:
        payload = dict(payload)
        payload['root'] = clean_mindmap_draft_node(payload['root'])
    model = schema.model_validate(payload)
    # A refusal carries placeholder items; reject it before citation validation, which would
    # otherwise spend a second provider call "repairing" placeholder citations.
    if getattr(model, 'topic_supported', True) is False:
        raise PipelineError(
            'NO_GROUNDED_CONTEXT',
            'Gemini reported that the supplied sources do not cover the requested topic.',
            'topic_validation',
            422,
        )
    if semantic_validator is not None:
        semantic_validator(model)
    return model.model_dump()


def structured_generation_cached(
    instruction: str,
    schema: type[BaseModel],
    stage: str,
    semantic_validator: Callable[[BaseModel], None] | None = None,
) -> tuple[dict[str, Any], bool]:
    """Sinh dữ liệu JSON có cấu trúc qua Gemini với cache SQLite, tự loại bỏ bản ghi cache không hợp lệ."""
    cache_key = structured_generation_cache_key(instruction, schema, stage)
    with hierarchical_cache_connection() as connection:
        cached = connection.execute(
            'SELECT payload_json FROM generation_cache WHERE cache_key = ?', (cache_key,)
        ).fetchone()
        if cached:
            try:
                validated = validated_structured_payload(json.loads(cached[0]), schema, semantic_validator)
                return validated, True
            except (PipelineError, ValueError, TypeError, KeyError) as exc:
                # Schema-valid JSON can still be unsafe for the current evidence set. Delete only
                # this fingerprint so other completed map batches remain resumable.
                connection.execute('DELETE FROM generation_cache WHERE cache_key = ?', (cache_key,))
                config.LOGGER.warning(
                    'Evicted invalid hierarchical cache entry stage=%s key=%s reason=%s',
                    stage, cache_key[:12], exc,
                )

    try:
        # Keep the owning Client alive for the complete SDK call. Accessing `.models` on a
        # temporary Client lets its destructor close the shared HTTP transport before an
        # internal retry can send the request (observed as "client has been closed").
        response = gemini.generate_structured_content(instruction, schema, stage)
        payload = json.loads(response.text)
        # Domain validation deliberately runs before INSERT. This prevents a structurally valid
        # but ungroundable Gemini response from poisoning every later retry.
        validated = validated_structured_payload(payload, schema, semantic_validator)
    except PipelineError:
        raise
    except Exception as exc:
        config.LOGGER.exception('Gemini hierarchical %s generation failed', stage)
        if gemini.is_rate_limited(exc):
            raise PipelineError(
                'GEMINI_RATE_LIMITED',
                'Gemini is temporarily rate limited. Completed hierarchy batches are cached; retry later to continue.',
                'generation',
                429,
            ) from exc
        if gemini.is_provider_unavailable(exc):
            raise PipelineError(
                'GEMINI_UNAVAILABLE',
                'Gemini is temporarily unavailable. Completed hierarchy batches are cached; retry later to continue.',
                'generation',
                503,
            ) from exc
        raise PipelineError('MINDMAP_GENERATION_FAILED', 'Gemini could not generate a valid hierarchy.', 'generation', 502) from exc

    with hierarchical_cache_connection() as connection:
        connection.execute(
            'INSERT OR REPLACE INTO generation_cache(cache_key, payload_json, created_at) VALUES (?, ?, ?)',
            (cache_key, json.dumps(validated, ensure_ascii=False), datetime.now(timezone.utc).isoformat()),
        )
    return validated, False


def structured_citation_groups(draft: BaseModel) -> list[list[int]]:
    """Thu thập toàn bộ danh sách chỉ số trích dẫn từ các mục hoặc nút trong bản nháp có cấu trúc."""
    if isinstance(draft, MindmapPathDraft):
        return [item.citation_indexes for item in draft.items]
    if isinstance(draft, MindmapDraft):
        groups: list[list[int]] = []

        def visit(node: MindmapDraftNode) -> None:
            """Duyệt đệ quy cây mindmap để thu thập citation_indexes của từng nút."""
            groups.append(node.citation_indexes)
            for child in node.children:
                visit(child)

        visit(draft.root)
        return groups
    if isinstance(draft, QuizDraft):
        return [item.citation_indexes for item in draft.questions]
    if isinstance(draft, FlashcardDraft):
        return [item.citation_indexes for item in draft.cards]
    if isinstance(draft, SlideDraft):
        return [item.citation_indexes for item in draft.slides]
    if isinstance(draft, SectionSummaryDraft):
        return [item.citation_indexes for item in draft.key_points]
    raise TypeError(f'Citation validation is not implemented for {type(draft).__name__}.')


def grounded_citation_validator(available_sources: int, object_name: str) -> Callable[[BaseModel], None]:
    """Tạo hàm kiểm tra đảm bảo mọi chỉ số trích dẫn trong bản nháp nằm trong phạm vi 1..available_sources."""
    def validate(draft: BaseModel) -> None:
        """Kiểm tra và báo lỗi UNGROUNDABLE_CITATION nếu phát hiện chỉ số trích dẫn ngoài phạm vi nguồn."""
        invalid = sorted({
            index
            for indexes in structured_citation_groups(draft)
            for index in indexes
            if index < 1 or index > available_sources
        })
        if invalid:
            preview = ', '.join(str(index) for index in invalid[:8])
            raise PipelineError(
                'UNGROUNDABLE_CITATION',
                f'Gemini returned {object_name} citation indexes outside 1-{available_sources}: {preview}.',
                'grounding_validation',
                502,
            )

    return validate


def grounded_generation_cached(
    instruction: str,
    schema: type[BaseModel],
    stage: str,
    available_sources: int,
    object_name: str,
    semantic_validator: Callable[[BaseModel], None] | None = None,
) -> tuple[dict[str, Any], bool, bool]:
    """Sinh JSON có kiểm chứng trích dẫn (có cache) và tự động sinh lại tối đa một lần nếu sai chỉ số nguồn."""
    citation_validator = grounded_citation_validator(available_sources, object_name)

    def validator(draft: BaseModel) -> None:
        """Kết hợp kiểm tra chỉ số trích dẫn và hàm kiểm tra ngữ nghĩa tùy chọn."""
        citation_validator(draft)
        if semantic_validator is not None:
            semantic_validator(draft)

    try:
        payload, cache_hit = structured_generation_cached(instruction, schema, stage, validator)
        return payload, cache_hit, False
    except PipelineError as exc:
        if exc.code != 'UNGROUNDABLE_CITATION':
            raise

    config.LOGGER.warning(
        'Regenerating %s stage=%s after provider returned an out-of-range citation (allowed=1-%s)',
        object_name, stage, available_sources,
    )
    strict_instruction = (
        f'{instruction}\n\nGROUNDING CORRECTION REQUIRED:\n'
        f'- citation_indexes may contain only integers from 1 through {available_sources}.\n'
        '- Check every nested item before returning JSON. Do not copy section, page, vector, or outline numbers into citation_indexes.\n'
        '- If a statement cannot cite one of these numbered sources, remove that statement rather than inventing a citation.'
    )
    payload, cache_hit = structured_generation_cached(
        strict_instruction,
        schema,
        f'{stage}-citation-repair',
        validator,
    )
    return payload, cache_hit, True


def grounded_generation_direct(
    instruction: str,
    schema: type[BaseModel],
    available_sources: int,
    object_name: str,
    failure_code: str,
    failure_message: str,
    semantic_validator: Callable[[BaseModel], None] | None = None,
) -> tuple[dict[str, Any], bool]:
    """Sinh JSON có kiểm chứng trích dẫn trực tiếp (không cache) cho chế độ theo chủ đề, thử lại 1 lần nếu sai nguồn."""
    citation_validator = grounded_citation_validator(available_sources, object_name)

    def validator(draft: BaseModel) -> None:
        """Kết hợp kiểm tra chỉ số trích dẫn và hàm kiểm tra ngữ nghĩa tùy chọn."""
        citation_validator(draft)
        if semantic_validator is not None:
            semantic_validator(draft)

    current_instruction = instruction
    for attempt in range(2):
        try:
            response = gemini.generate_structured_content(current_instruction, schema, f'topic-{object_name}')
            payload = validated_structured_payload(json.loads(response.text), schema, validator)
            return payload, attempt == 1
        except PipelineError as exc:
            if exc.code != 'UNGROUNDABLE_CITATION' or attempt == 1:
                raise
            config.LOGGER.warning(
                'Regenerating topic %s after provider returned an out-of-range citation (allowed=1-%s)',
                object_name, available_sources,
            )
            current_instruction = (
                f'{instruction}\n\nGROUNDING CORRECTION REQUIRED:\n'
                f'- citation_indexes may contain only integers from 1 through {available_sources}.\n'
                '- Check every item and nested node before returning JSON. Remove unsupported content instead of inventing a citation.'
            )
        except Exception as exc:
            config.LOGGER.exception('Gemini %s generation request failed', object_name)
            if gemini.is_rate_limited(exc):
                raise PipelineError(
                    'GEMINI_RATE_LIMITED',
                    'Gemini is temporarily rate limited. Please retry shortly.',
                    'generation',
                    429,
                ) from exc
            if gemini.is_provider_unavailable(exc):
                raise PipelineError(
                    'GEMINI_UNAVAILABLE',
                    'Gemini is temporarily unavailable. Please retry shortly.',
                    'generation',
                    503,
                ) from exc
            raise PipelineError(failure_code, failure_message, 'generation', 502) from exc

    raise PipelineError(failure_code, failure_message, 'generation', 502)
