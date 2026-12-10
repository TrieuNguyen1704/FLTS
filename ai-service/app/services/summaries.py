"""Bottom-up section summaries for hierarchical chunking (đoạn con – mục cha – tóm tắt mục).

* A section that owns child chunks and has no summarized subsection is summarized from its own text.
* A parent section is summarized from its subsections' summaries plus its own introductory text.

Each summary carries key points that cite the section's own child chunks by number; the numbers are
mapped to real vector IDs by the caller, so whole-document generation can build an outline whose
evidence is source text, never AI-written summaries. Results are cached in ``ai_cache`` by the full
instruction (which contains the section text), so a retried ingestion does not call Gemini again.
"""
from __future__ import annotations

import hashlib
import re
from concurrent.futures import ThreadPoolExecutor
from typing import Any

from app import config
from app.schemas.summary import SectionSummaryDraft
from app.services import grounding
from rag_pipeline import PipelineError

SUMMARY_STRATEGY = 'section-summary-v1'


def _body(chunk: dict[str, Any]) -> str:
    """Lấy phần nội dung thân của chunk con sau khi bỏ tiền tố tiêu đề mục."""
    return str(chunk['content'])[int(chunk.get('body_start') or 0):].strip()


def summary_length(word_count: int) -> tuple[int, int, int]:
    """Tính độ dài tóm tắt mục tiêu và khoảng số lượng ý chính tỷ lệ theo số từ của mục."""
    words = max(80, min(400, word_count // 25))
    key_points_max = max(3, min(12, word_count // 250))
    return words, 2 if word_count < 500 else 3, key_points_max


def summary_instruction(
    *, document_name: str, path: list[str], own_chunks: list[dict[str, Any]],
    child_summaries: list[tuple[str, str]], word_count: int,
) -> str:
    """Tạo prompt yêu cầu mô hình tóm tắt một mục từ các đoạn nguồn và tóm tắt mục con (nếu có)."""
    words, minimum_points, maximum_points = summary_length(word_count)
    sources = '\n\n'.join(f'[Source {index}]\n{_body(chunk)}' for index, chunk in enumerate(own_chunks, start=1))
    subsections = '\n\n'.join(f'[Subsection] {title}\n{summary}' for title, summary in child_summaries)
    if own_chunks:
        point_rule = (
            f'- key_points: {minimum_points}-{maximum_points} distinct ideas taken from the numbered Sources, one '
            'Vietnamese sentence each. citation_indexes must list the Source numbers that state the idea '
            f'(integers 1-{len(own_chunks)} only).\n'
        )
    else:
        point_rule = '- key_points: return an empty list; this section has no numbered Sources of its own.\n'
    return (
        f'[{config.SUMMARY_PROMPT_VERSION}] You summarize one section of a university textbook for a retrieval index.\n'
        f'- Document: {document_name}\n'
        f'- Section path: {" > ".join(path) or "(untitled section)"}\n'
        '- Summarize ONLY the content present in the text below. Do not add outside knowledge, examples, '
        'evaluations or conclusions that the text does not state. Keep the textbook\'s own terms.\n'
        f'- summary: Vietnamese, about {words} words, covering every main idea in order.\n'
        + point_rule
        + ('- The subsection summaries are context for the overall summary only; never cite them.\n' if child_summaries else '')
        + (f'\nSubsection summaries:\n{subsections}\n' if child_summaries else '')
        + (f'\nSources:\n{sources}\n' if own_chunks else '')
    )


def summary_instruction_with_citation_rule(instruction: str, available_sources: int) -> str:
    """Bổ sung quy tắc giới hạn chỉ số trích dẫn hợp lệ vào prompt tóm tắt để sửa lỗi trích dẫn."""
    return (
        f'{instruction}\nCITATION RULE: citation_indexes may contain only integers from 1 through '
        f'{available_sources}. Never cite subsection summaries, page, section or chapter numbers; leave '
        'citation_indexes empty when no numbered Source states the idea.\n'
    )


def build_section_summaries(
    sections: list[dict[str, Any]],
    chunks: list[dict[str, Any]],
    *,
    document_name: str,
    own_words: dict[str, int] | None = None,
) -> tuple[dict[str, dict[str, Any]], dict[str, int]]:
    """Tạo bản tóm tắt theo thứ tự từ dưới lên cho các mục trong tài liệu và trả về thống kê lượt gọi."""
    by_key = {section['section_key']: section for section in sections}
    own_chunks: dict[str, list[dict[str, Any]]] = {}
    for chunk in chunks:
        if chunk.get('section_key'):
            own_chunks.setdefault(chunk['section_key'], []).append(chunk)
    children: dict[str, list[str]] = {}
    for section in sections:
        parent = section.get('parent_key')
        if parent in by_key:
            children.setdefault(parent, []).append(section['section_key'])

    def depth(key: str) -> int:
        """Tính độ sâu phân cấp của một mục để xử lý từ lá lên gốc."""
        level = 0
        cursor = by_key[key].get('parent_key')
        while cursor in by_key and level < 50:
            level += 1
            cursor = by_key[cursor].get('parent_key')
        return level

    results: dict[str, dict[str, Any]] = {}
    stats = {'summarized_sections': 0, 'cached_summaries': 0, 'generated_summaries': 0, 'citation_repairs': 0}
    levels = sorted({depth(key) for key in by_key}, reverse=True)

    def summarize(key: str) -> tuple[str, dict[str, Any] | None, bool, bool]:
        """Sinh hoặc lấy từ cache bản tóm tắt và các ý chính có trích dẫn cho một mục."""
        section = by_key[key]
        ordered_children = sorted(children.get(key, []), key=lambda value: by_key[value]['order_index'])
        child_summaries = [
            (by_key[child]['title'], results[child]['summary']) for child in ordered_children if child in results
        ]
        mine = own_chunks.get(key, [])
        if not mine and not child_summaries:
            return key, None, False, False
        word_count = sum(len(_body(chunk).split()) for chunk in mine) or (own_words or {}).get(key, 0)
        word_count += sum(len(summary.split()) for _, summary in child_summaries) * 4
        instruction = summary_instruction(
            document_name=document_name,
            path=list(section.get('heading_path') or [section['title']]),
            own_chunks=mine,
            child_summaries=child_summaries,
            word_count=word_count,
        )
        try:
            payload, was_cached, repaired = grounding.grounded_generation_cached(
                instruction, SectionSummaryDraft, 'section-summary', len(mine), 'section summary',
            )
        except PipelineError as exc:
            if exc.code != 'UNGROUNDABLE_CITATION':
                raise
            # Learning objects reject an ungroundable citation, but a section summary is an index aid:
            # one stubborn section must not abort a whole document. Accept the corrected draft without
            # the citation check; out-of-range numbers are dropped below (never re-mapped), so a key
            # point keeps only the sources it really cites and one without any is not used as evidence.
            config.LOGGER.warning('Section summary kept without out-of-range citations section=%s', key)
            payload, was_cached = grounding.structured_generation_cached(
                summary_instruction_with_citation_rule(instruction, len(mine)),
                SectionSummaryDraft, 'section-summary-lenient',
            )
            repaired = True
        draft = SectionSummaryDraft.model_validate(payload)
        key_points = []
        for point in draft.key_points:
            indexes = [index for index in dict.fromkeys(point.citation_indexes) if 1 <= index <= len(mine)]
            key_points.append({
                'text': re.sub(r'\s+', ' ', point.text).strip(),
                'chunk_indexes': [int(mine[index - 1]['chunk_index']) for index in indexes],
            })
        return key, {
            'summary': re.sub(r'\s+', ' ', draft.summary).strip(),
            'key_points': key_points,
            'summary_hash': hashlib.sha256(instruction.encode('utf-8')).hexdigest(),
            'summary_source': 'children' if child_summaries else 'text',
            'own_chunk_count': len(mine),
        }, was_cached, repaired

    with ThreadPoolExecutor(max_workers=config.SUMMARY_CONCURRENCY) as executor:
        for level in levels:
            keys = sorted((key for key in by_key if depth(key) == level), key=lambda value: by_key[value]['order_index'])
            for key, record, was_cached, repaired in executor.map(summarize, keys):
                if record is None:
                    continue
                results[key] = record
                stats['summarized_sections'] += 1
                stats['cached_summaries'] += int(was_cached)
                stats['generated_summaries'] += int(not was_cached)
                stats['citation_repairs'] += int(repaired)
    return results, stats


def summary_content(section: dict[str, Any], summary: str) -> str:
    """Ghép đường dẫn tiêu đề mục và nội dung tóm tắt thành văn bản để nhúng vector."""
    path = ' > '.join(section.get('heading_path') or [section['title']])
    return f'Section: {path}\n\nTóm tắt: {summary}'
