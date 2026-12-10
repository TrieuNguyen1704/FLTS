"""Whole-document mindmap built from the persisted outline instead of letting the model pick the branches.

The heading tree (chapter > section > subsection) comes from the section summaries stored at ingestion,
down to the requested depth, so every section in scope appears every time. The model only writes the
mindmap title and short labels for the key points placed under the lowest headings.
"""
from __future__ import annotations

import re
from typing import Any

from pydantic import BaseModel, Field

from app.schemas.mindmap import MindmapDraft, MindmapDraftNode, MindmapGenerationRequest
from app.services import grounding

# Enough to explain one section in a mindmap leaf; more detail belongs in flashcards or slides.
MAX_POINTS_PER_SECTION = 4
LABEL_BATCH = 80
# Review questions and exercises are practice, not knowledge to map (flashcards and quizzes cover them).
EXERCISE_HEADING = re.compile(r'(?i)^(?:bài tập|câu hỏi ôn tập|câu hỏi thảo luận)\b')


class SkeletonLabels(BaseModel):
    title: str = Field(min_length=3, max_length=255)
    labels: list[str] = Field(default_factory=list)


class _Heading:
    def __init__(self, label: str) -> None:
        """Khởi tạo nút tiêu đề trong cây khung mindmap với nhãn và danh sách điểm chính rỗng."""
        self.label = label
        self.children: dict[str, _Heading] = {}
        self.vector_ids: list[str] = []
        self.points: list[dict[str, Any]] = []


def _shorten(text: str, limit: int = 90) -> str:
    """Rút gọn chuỗi văn bản theo ranh giới từ và giới hạn độ dài tối đa."""
    text = ' '.join(text.split()).rstrip('.')
    return text if len(text) <= limit else text[:limit].rsplit(' ', 1)[0] + '…'


def _scoped_summaries(matches: list[dict[str, Any]], summaries: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Lọc các bản tóm tắt mục thuộc phạm vi các đoạn đã chọn và các tiêu đề cha của chúng."""
    in_scope = {
        (match['document_id'], tuple(match['heading_path'][:length]))
        for match in matches for length in range(1, len(match.get('heading_path') or []) + 1)
    }
    return [node for node in summaries if (node['document_id'], tuple(node.get('heading_path') or [])) in in_scope]


def build_skeleton_draft(
    request: MindmapGenerationRequest, matches: list[dict[str, Any]], summaries: list[dict[str, Any]],
) -> tuple[MindmapDraft, list[dict[str, Any]], dict[str, Any]] | None:
    """Dựng bản nháp cây mindmap từ khung mục lục và tóm tắt mục, trả về None nếu thiếu cấu trúc."""
    nodes = [
        node for node in _scoped_summaries(matches, summaries)
        if not any(EXERCISE_HEADING.match(title) for title in node.get('heading_path') or [])
    ]
    paths = [list(node.get('heading_path') or []) for node in nodes]
    if not nodes:
        return None
    # One chapter (or one slide deck) in scope: it is the root and its sections are the main branches.
    drop = 1 if len({path[0] for path in paths if path}) == 1 and any(len(path) > 1 for path in paths) else 0
    root_label = paths[0][0] if drop else ''
    # Root is level 1, so headings fill levels 2..depth; deeper sections fold into their ancestor.
    heading_levels = max(1, request.depth - 1)

    root = _Heading(root_label)
    for node, path in zip(nodes, paths):
        path = path[drop:][:heading_levels]
        cursor = root
        for title in path:
            cursor = cursor.children.setdefault(title, _Heading(title))
        points = [point for point in node.get('key_points') or [] if str(point.get('text') or '').strip()]
        cursor.points.extend(points)
        cursor.vector_ids.extend(str(value) for point in points for value in point.get('vector_ids') or [])
    if len(root.children) < 2:
        return None

    by_vector = {str(match['vector_id']): match for match in matches}
    evidence: list[dict[str, Any]] = []
    evidence_index: dict[str, int] = {}

    def cite(vector_ids: list[str]) -> list[int]:
        """Ánh xạ danh sách vector_id sang chỉ số trích dẫn 1-based trong danh sách bằng chứng."""
        numbers = []
        for vector_id in vector_ids:
            match = by_vector.get(vector_id)
            if match is None:
                continue
            if vector_id not in evidence_index:
                evidence.append(match)
                evidence_index[vector_id] = len(evidence)
            numbers.append(evidence_index[vector_id])
        return list(dict.fromkeys(numbers))

    def descendants_ids(heading: _Heading) -> list[str]:
        """Thu thập toàn bộ vector_id của một tiêu đề và các tiêu đề con của nó."""
        ids = list(heading.vector_ids)
        for child in heading.children.values():
            ids.extend(descendants_ids(child))
        return ids

    # Key points go under the lowest headings that still have a level free below them.
    leaves: list[tuple[_Heading, int]] = []

    def collect(heading: _Heading, level: int) -> int:
        """Đếm số nút tiêu đề và gom các tiêu đề lá còn đủ độ sâu để gắn điểm chính."""
        count = 1
        for child in heading.children.values():
            count += collect(child, level + 1)
        if not heading.children and heading.points and level < request.depth:
            leaves.append((heading, level))
        return count

    heading_count = collect(root, 1)
    budget = max(len(leaves), request.target_node_count - heading_count)
    # At least two ideas per lowest section: a single leaf under each heading reads like a table of contents.
    per_leaf = min(MAX_POINTS_PER_SECTION, max(2, budget // len(leaves))) if leaves else 0
    chosen: dict[int, list[dict[str, Any]]] = {id(heading): heading.points[:per_leaf] for heading, _ in leaves}

    texts = [str(point['text']).strip() for points in chosen.values() for point in points]
    labels, title = _short_labels(request, root_label, texts)
    label_iter = iter(labels)

    def to_draft(heading: _Heading) -> MindmapDraftNode | None:
        """Chuyển đổi đệ quy cây tiêu đề và nhãn đã rút gọn thành nút bản nháp mindmap."""
        children = [draft for child in heading.children.values() if (draft := to_draft(child)) is not None]
        for point in chosen.get(id(heading), []):
            label = next(label_iter)
            numbers = cite([str(value) for value in point.get('vector_ids') or []])
            if numbers:
                children.append(MindmapDraftNode(label=label, citation_indexes=numbers[:3]))
        numbers = cite(heading.vector_ids)[:3] or cite(descendants_ids(heading))[:3]
        if not numbers:
            return None
        return MindmapDraftNode(label=heading.label or title, citation_indexes=numbers, children=children)

    draft_root = to_draft(root)
    if draft_root is None:
        return None
    draft = MindmapDraft(title=title, description=f'Mindmap theo mục lục của tài liệu: {title}.', root=draft_root)
    return draft, evidence, {'skeleton_heading_count': heading_count, 'skeleton_leaf_sections': len(leaves), 'points_per_section': per_leaf}


def _short_labels(request: MindmapGenerationRequest, root_label: str, texts: list[str]) -> tuple[list[str], str]:
    """Sinh tiêu đề mindmap và các nhãn ngắn gọn cho từng điểm chính theo từng lô."""
    labels: list[str] = []
    title = root_label or request.topic
    for start in range(0, max(1, len(texts)), LABEL_BATCH):
        batch = texts[start:start + LABEL_BATCH]
        numbered = '\n'.join(f'{index}. {text}' for index, text in enumerate(batch, start=1))
        instruction = (
            'You write labels for a Vietnamese study mindmap.\n'
            f'- title: a short Vietnamese name (2-8 words) for the subject of this mindmap. Topic typed by the lecturer: '
            f'{request.topic!r}' + (f'; the mindmap root is the section {root_label!r}' if root_label else '') + '.\n'
            f'- labels: exactly {len(batch)} entries, in order, one per numbered sentence below. Each label is a short '
            'Vietnamese phrase (at most 12 words) that keeps the key term of its sentence. Keep formulas in LaTeX $...$. '
            'Do not add facts, numbers or bracketed references.\n\n'
            f'Sentences:\n{numbered}'
        )
        try:
            payload, _ = grounding.structured_generation_cached(instruction, SkeletonLabels, 'mindmap-skeleton-labels')
            result = SkeletonLabels.model_validate(payload)
        except Exception:  # Labels are cosmetic: a failed call falls back to shortened sentences.
            result = SkeletonLabels(title=title if len(title) >= 3 else 'Mindmap', labels=[])
        if start == 0 and result.title.strip():
            title = result.title.strip()
        good = len(result.labels) == len(batch) and all(label.strip() for label in result.labels)
        labels.extend(
            re.sub(r'\s+', ' ', label).strip() if good else _shorten(text)
            for label, text in zip(result.labels if good else batch, batch)
        )
    return labels, title
