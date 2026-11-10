"""Whole-document map stage: batch every chunk and build a reusable grounded outline."""
from __future__ import annotations

import re
from typing import Any

from app import config
from app.generators.mindmap_structure import (
    draft_node_evidence_lines,
    mindmap_draft_stats,
    mindmap_path_contract,
    mindmap_path_draft_to_tree,
)
from app.schemas.mindmap import MindmapPathDraft
from app.services import grounding, retrieval, topic_guard
from rag_pipeline import CHAPTER_HEADING, PipelineError


def context_batches(matches: list[dict[str, Any]], max_characters: int = 60000) -> list[list[dict[str, Any]]]:
    batches: list[list[dict[str, Any]]] = []
    current: list[dict[str, Any]] = []
    current_size = 0
    for match in matches:
        size = len(match['content']) + 120
        if current and current_size + size > max_characters:
            batches.append(current)
            current = []
            current_size = 0
        current.append(match)
        current_size += size
    if current:
        batches.append(current)
    return batches


def canonical_document_outline(matches: list[dict[str, Any]]) -> tuple[list[dict[str, Any]], str]:
    """Return the persisted source hierarchy in document order, without LLM inference."""
    sections: list[dict[str, Any]] = []
    seen: set[tuple[int, str]] = set()
    for match in matches:
        path = [str(value).strip() for value in match.get('heading_path') or [] if str(value).strip()]
        section_key = str(match.get('section_key') or '')
        if not path or not section_key:
            continue
        identity = (match['document_id'], section_key)
        if identity in seen:
            continue
        seen.add(identity)
        sections.append({
            'document_id': match['document_id'],
            'document_name': match['document_name'],
            'section_key': section_key,
            'path': path,
            'source_locator': match.get('source_locator'),
        })
    lines = [
        f'- {section["document_name"]}: {" > ".join(section["path"])}'
        + (f' ({section["source_locator"]})' if section.get('source_locator') else '')
        for section in sections
    ]
    return sections, '\n'.join(lines)


def reliable_root_branches(canonical_sections: list[dict[str, Any]]) -> list[str]:
    """Root branches the mindmap must preserve.

    Inferred outlines can still promote a stray line to the root. When the document has explicit
    chapters, only those are enforced, so the quality gate never demands that noise be kept.
    """
    roots = list(dict.fromkeys(section['path'][0] for section in canonical_sections if section.get('path')))
    chapters = [root for root in roots if CHAPTER_HEADING.match(root)]
    if len(chapters) < 2:
        return roots
    numbered: dict[int, str] = {}
    unnumbered: list[str] = []
    for chapter in chapters:
        ordinal = chapter_ordinal(chapter)
        if ordinal is None:
            unnumbered.append(chapter)
        elif len(chapter) > len(numbered.get(ordinal, '')):
            # A table of contents and a body heading split over two lines give "Chương 1" and
            # "Chương 1: Đối tượng…"; keep one branch per chapter, the more descriptive label.
            numbered[ordinal] = chapter
    # Table-of-contents chunks can surface a later chapter first; the chapter number is the source order.
    # Unnumbered chapters open ("Chương nhập môn") or close ("Chương kết luận") the book in practice.
    closing = [chapter for chapter in unnumbered if re.search(r'(?i)kết luận|conclusion', chapter)]
    opening = [chapter for chapter in unnumbered if chapter not in closing]
    return opening + [numbered[ordinal] for ordinal in sorted(numbered)] + closing


def chapter_ordinal(title: str) -> int | None:
    match = re.match(r'^\S+\s+(\d{1,3}|[IVXLCDM]{1,7})\b', title.strip())
    if not match:
        return None
    value = match.group(1)
    if value.isdigit():
        return int(value)
    numerals = {'I': 1, 'V': 5, 'X': 10, 'L': 50, 'C': 100, 'D': 500, 'M': 1000}
    total = 0
    for index, character in enumerate(value):
        current = numerals[character]
        total += -current if index + 1 < len(value) and numerals[value[index + 1]] > current else current
    return total


def structure_aware_context_batches(matches: list[dict[str, Any]], max_characters: int = 60000) -> list[list[dict[str, Any]]]:
    """Prefer section boundaries while retaining the bounded provider context size."""
    if not any(match.get('section_key') for match in matches):
        return context_batches(matches) if max_characters == 60000 else context_batches(matches, max_characters)
    batches: list[list[dict[str, Any]]] = []
    current: list[dict[str, Any]] = []
    current_size = 0
    current_section = None
    for match in matches:
        size = len(match['content']) + 160
        section = (match['document_id'], match.get('section_key'))
        section_changed = current_section is not None and section != current_section
        if current and current_size + size > max_characters and section_changed:
            batches.append(current)
            current, current_size = [], 0
        elif current and current_size + size > max_characters * 1.25:
            batches.append(current)
            current, current_size = [], 0
        current.append(match)
        current_size += size
        current_section = section
    if current:
        batches.append(current)
    return batches


def build_whole_document_outline(
    *, topic: str, difficulty: str, depth: int, matches: list[dict[str, Any]], cache_namespace: str = 'document-outline',
) -> tuple[str, list[dict[str, Any]], dict[str, Any]]:
    """Map every consecutive source batch into a grounded reusable document outline."""
    canonical_sections, canonical_outline = canonical_document_outline(matches)
    batches = structure_aware_context_batches(matches)
    outline_sections: list[str] = []
    evidence_matches: list[dict[str, Any]] = []
    evidence_indexes: dict[str, int] = {}
    cached_batches = 0
    citation_repair_batches = 0
    outline_node_count = 0

    for batch_number, batch in enumerate(batches, start=1):
        context = '\n\n'.join(
            f'[Source {index}] {match["document_name"]} — {match.get("source_locator") or "unknown location"}'
            f'\n[Hierarchy] {" > ".join(match.get("heading_path") or []) or "not detected"}\n{match["content"]}'
            for index, match in enumerate(batch, start=1)
        )
        instruction = (
            'Analyze this consecutive section of a teaching document and create a detailed Vietnamese knowledge outline. '
            'This outline will be reused to produce several learning-object types; it is not the final output.\n'
            f'- Requested theme: {topic} | Difficulty: {difficulty}.\n'
            f'- Batch {batch_number}/{len(batches)}; use up to {min(max(depth, 3), 4)} hierarchy levels.\n'
            '- Preserve every supported chapter/section heading and expand it with definitions, arguments, relationships, '
            'formulas, examples, and conclusions found in this batch.\n'
            '- Do not merely list chapter names. When the source is substantive, produce a useful multi-level outline '
            'with roughly 6-16 nodes; use fewer only when the batch truly contains little instructional content.\n'
            '- Every node must cite supplied Source numbers only. Do not invent facts or omit a major heading.\n\n'
            + (f'Canonical source outline (preserve these paths and order):\n{canonical_outline}\n\n' if canonical_outline else '')
            + f'{mindmap_path_contract(min(max(depth, 3), 4))}\n\nSource chunks:\n{context}'
        )
        raw_path_draft, was_cached, citation_repaired = grounding.grounded_generation_cached(
            instruction,
            MindmapPathDraft,
            f'{cache_namespace}-map-{batch_number}',
            len(batch),
            f'mindmap outline batch {batch_number}',
        )
        cached_batches += int(was_cached)
        citation_repair_batches += int(citation_repaired)
        draft = mindmap_path_draft_to_tree(MindmapPathDraft.model_validate(raw_path_draft))
        outline_node_count += mindmap_draft_stats(draft.root)[0]
        lines: list[str] = []
        for child in draft.root.children or [draft.root]:
            lines.extend(draft_node_evidence_lines(child, batch, evidence_matches, evidence_indexes))
        outline_sections.append(f'[Batch outline {batch_number}]\n' + '\n'.join(lines))

    return '\n\n'.join(outline_sections), evidence_matches, {
        'batch_count': len(batches),
        'cached_batch_count': cached_batches,
        'citation_repair_batch_count': citation_repair_batches,
        'outline_node_count': outline_node_count,
        'canonical_section_count': len(canonical_sections),
        'canonical_outline': canonical_outline,
        'canonical_branches': reliable_root_branches(canonical_sections),
        'structure_source': 'persisted_outline' if canonical_sections else 'provider_inferred',
    }


def whole_document_generation_context(
    *, course_id: int, document_ids: list[int], topic: str, difficulty: str, object_type: str,
) -> tuple[list[dict[str, Any]], str, dict[str, Any]]:
    all_matches = retrieval.document_collection_matches(course_id, document_ids)
    if not all_matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'The selected documents do not contain processed chunks.', 'generation', 422)
    # Fail fast, before the map stage reads every chunk, when the theme is unrelated to the documents.
    topic_guard.ensure_topic_in_documents(course_id, document_ids, topic)
    outline, evidence_matches, outline_meta = build_whole_document_outline(
        topic=topic,
        difficulty=difficulty,
        depth=4,
        matches=all_matches,
        cache_namespace='shared-document-outline',
    )
    if not evidence_matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'The document outline contains no grounded evidence.', 'generation', 422)
    return evidence_matches, outline, {
        'query': topic,
        'scope_mode': 'whole_document',
        'match_count': len(all_matches),
        'evidence_count': len(evidence_matches),
        'document_count': len({match['document_id'] for match in all_matches}),
        'batch_count': outline_meta['batch_count'],
        'cached_batch_count': outline_meta['cached_batch_count'],
        'citation_repair_batch_count': outline_meta['citation_repair_batch_count'],
        'outline_node_count': outline_meta['outline_node_count'],
        'canonical_section_count': outline_meta['canonical_section_count'],
        'canonical_branches': outline_meta['canonical_branches'],
        'structure_source': outline_meta['structure_source'],
        'embedding_model': config.EMBEDDING_MODEL,
        'collection': config.COLLECTION_NAME,
        'learning_object_type': object_type,
    }
