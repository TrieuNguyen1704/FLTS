"""Pure mindmap tree helpers: path-to-tree building, normalization, statistics and quality checks."""
from __future__ import annotations

import re
from typing import Any

from app import config
from app.schemas.mindmap import (
    MindmapDraft,
    MindmapDraftNode,
    MindmapGenerationRequest,
    MindmapNode,
    MindmapPathDraft,
)
from app.services.citations import authoritative_citations
from rag_pipeline import PipelineError


def normalize_mindmap_node(node: MindmapDraftNode, matches: list[dict[str, Any]], path: list[int], max_depth: int) -> MindmapNode:
    """Chuẩn hóa đệ quy nút bản nháp mindmap thành nút đầu ra kèm mã định danh và trích dẫn xác thực."""
    if len(path) + 1 > max_depth:
        raise PipelineError('MINDMAP_SCHEMA_INVALID', 'Gemini returned a mindmap deeper than requested.', 'generation', 502)
    node_id = 'root' if not path else 'node_' + '_'.join(str(value) for value in path)
    return MindmapNode(
        id=node_id,
        label=node.label.strip(),
        citations=authoritative_citations(node.citation_indexes, matches, 'mindmap'),
        children=[normalize_mindmap_node(child, matches, [*path, index], max_depth) for index, child in enumerate(node.children, start=1)],
    )


def mindmap_markdown(node: MindmapNode, level: int = 1) -> list[str]:
    """Chuyển cây mindmap đã chuẩn hóa thành danh sách dòng tiêu đề Markdown theo cấp độ."""
    lines = [f'{"#" * min(level, 6)} {node.label}']
    for child in node.children:
        lines.extend(mindmap_markdown(child, level + 1))
    return lines


def clean_mindmap_draft_node(node: dict[str, Any]) -> dict[str, Any]:
    """Loại bỏ các phần tử rỗng hoặc null trong danh sách nút con của bản nháp mindmap."""
    cleaned = dict(node)
    children = cleaned.get('children') or []
    cleaned['children'] = [clean_mindmap_draft_node(child) for child in children if isinstance(child, dict)]
    return cleaned


def mindmap_path_draft_to_tree(draft: MindmapPathDraft) -> MindmapDraft:
    """Dựng cây mindmap xác định từ danh sách đường dẫn phân cấp phẳng do mô hình trả về.

    Gộp các tiền tố trùng lặp và lan truyền chỉ số trích dẫn lên các nút cha.
    """
    if len(draft.items) > 120:
        config.LOGGER.warning('Mindmap hierarchy rejected because provider returned %s paths', len(draft.items))
        raise PipelineError(
            'MINDMAP_HIERARCHY_INVALID',
            'Gemini returned more than 120 mindmap paths.',
            'hierarchy_validation',
            502,
        )

    prepared_items: list[tuple[list[str], list[int]]] = []
    for item in draft.items:
        segments = [re.sub(r'\s+', ' ', value).strip() for value in item.path if value.strip()]
        if segments:
            prepared_items.append((segments, item.citation_indexes))
    if len(prepared_items) != len(draft.items):
        raise PipelineError(
            'MINDMAP_HIERARCHY_INVALID',
            'Gemini returned a mindmap path without a meaningful child node.',
            'hierarchy_validation',
            502,
        )

    root_label = draft.title.strip()
    first_segments = {segments[0].casefold() for segments, _ in prepared_items}
    if len(first_segments) == 1 and all(len(segments) > 1 for segments, _ in prepared_items):
        # Providers commonly repeat a course/topic wrapper in every path. Promote that shared
        # prefix to the actual root so the meaningful chapters become first-level branches.
        root_label = prepared_items[0][0][0]
        prepared_items = [(segments[1:], citations) for segments, citations in prepared_items]

    root: dict[str, Any] = {
        'label': root_label,
        'citation_indexes': [],
        'children': [],
        '_children_by_label': {},
    }

    for segments, item_citations in prepared_items:
        if segments and segments[0].casefold() == root_label.casefold():
            segments = segments[1:]
        if not segments:
            raise PipelineError(
                'MINDMAP_HIERARCHY_INVALID',
                'Gemini returned a mindmap path without a meaningful child node.',
                'hierarchy_validation',
                502,
            )

        node = root
        for segment in segments:
            normalized = re.sub(r'\W+', ' ', segment, flags=re.UNICODE).strip().casefold()
            if not normalized:
                raise PipelineError(
                    'MINDMAP_HIERARCHY_INVALID',
                    'Gemini returned an empty mindmap path segment.',
                    'hierarchy_validation',
                    502,
                )
            child = node['_children_by_label'].get(normalized)
            if child is None:
                child = {
                    'label': segment,
                    'citation_indexes': [],
                    'children': [],
                    '_children_by_label': {},
                }
                node['_children_by_label'][normalized] = child
                node['children'].append(child)
            child['citation_indexes'] = list(dict.fromkeys([*child['citation_indexes'], *item_citations]))
            node['citation_indexes'] = list(dict.fromkeys([*node['citation_indexes'], *item_citations]))
            node = child

    def strip_indexes(node: dict[str, Any]) -> dict[str, Any]:
        """Loại bỏ trường phụ trợ nội bộ và chuẩn hóa chỉ số trích dẫn cho từng nút cây."""
        citations = list(dict.fromkeys(node['citation_indexes']))
        if not citations:
            citations = [index for child in node['children'] for index in child['citation_indexes']]
            citations = list(dict.fromkeys(citations))
        return {
            'label': node['label'],
            'citation_indexes': citations,
            'children': [strip_indexes(child) for child in node['children']],
        }

    return MindmapDraft(
        title=draft.title,
        description=draft.description,
        root=MindmapDraftNode.model_validate(strip_indexes(root)),
    )


def mindmap_draft_stats(node: MindmapDraftNode) -> tuple[int, int, list[str]]:
    """Tính tổng số nút, độ sâu tối đa và danh sách nhãn đã chuẩn hóa của bản nháp mindmap."""
    child_stats = [mindmap_draft_stats(child) for child in node.children]
    count = 1 + sum(item[0] for item in child_stats)
    depth = 1 + max((item[1] for item in child_stats), default=0)
    labels = [re.sub(r'\W+', ' ', node.label, flags=re.UNICODE).strip().casefold()]
    for _, _, child_labels in child_stats:
        labels.extend(child_labels)
    return count, depth, labels


def mindmap_path_contract(max_depth: int) -> str:
    """Tạo đoạn mô tả quy ước đầu ra dạng đường dẫn phẳng cho prompt sinh mindmap."""
    return (
        '\nHIERARCHY OUTPUT CONTRACT:\n'
        '- Return a flat items array, not nested children. Each item.path is the full hierarchy from a main branch '
        'to one supported subtopic, for example ["Chapter II", "Dialectics", "Quantity and quality"].\n'
        f'- Use paths of 1-{max(1, max_depth - 1)} segments so the final tree, including its root, has at most '
        f'{max_depth} levels.\n'
        '- Reuse exactly the same spelling for shared path prefixes so the server can merge them into one branch.\n'
        '- Include separate paths for meaningful definitions, relationships, examples, formulas and conclusions; '
        'do not return only chapter-heading paths when supporting detail exists.\n'
        '- Every item must contain citation_indexes supporting that complete path. The server constructs the nested tree.'
    )


def mindmap_has_duplicate_siblings(node: MindmapDraftNode) -> bool:
    """Kiểm tra xem có nhãn con bị trùng lặp trong cùng một nhánh cha hay không."""
    labels = [re.sub(r'\W+', ' ', child.label, flags=re.UNICODE).strip().casefold() for child in node.children]
    if len(labels) != len(set(labels)):
        return True
    return any(mindmap_has_duplicate_siblings(child) for child in node.children)


def mindmap_quality_issues(
    draft: MindmapDraft,
    request: MindmapGenerationRequest,
    evidence_count: int,
    outline_node_count: int | None = None,
    expected_branches: list[str] | None = None,
) -> list[str]:
    """Đánh giá chất lượng cấu trúc, độ phủ nội dung và nhánh gốc chuẩn của bản nháp mindmap."""
    node_count, actual_depth, labels = mindmap_draft_stats(draft.root)
    if request.scope_mode == 'whole_document':
        evidence_goal = max(12, min(request.target_node_count, outline_node_count or request.target_node_count))
        minimum_nodes = max(8, round(evidence_goal * .6))
    else:
        evidence_goal = max(4, min(request.target_node_count, 1 + evidence_count * 2))
        minimum_nodes = max(4, round(evidence_goal * .5))

    issues: list[str] = []
    if len(draft.root.children) < 2:
        issues.append('the root has fewer than two meaningful main branches')
    if node_count < minimum_nodes:
        issues.append(f'the map has only {node_count} nodes; the available evidence supports at least about {minimum_nodes}')
    expected_depth = min(request.depth, 3) if evidence_goal >= 8 else 2
    if actual_depth < expected_depth:
        issues.append(f'the map depth is {actual_depth}; the evidence supports at least {expected_depth} levels')
    detailed_branches = sum(bool(child.children) for child in draft.root.children)
    if len(draft.root.children) >= 2 and evidence_goal >= 8 and detailed_branches < min(2, len(draft.root.children)):
        issues.append('major branches only name headings and do not contain supporting subtopics')
    if mindmap_has_duplicate_siblings(draft.root):
        issues.append('the hierarchy contains duplicate labels under the same parent branch')
    if expected_branches:
        normalize = lambda value: re.sub(r'\W+', ' ', value, flags=re.UNICODE).strip().casefold()
        actual = {normalize(child.label) for child in draft.root.children}
        expected = [normalize(value) for value in expected_branches]
        covered = sum(value in actual for value in expected)
        required = len(expected) if len(expected) <= 12 else max(1, round(len(expected) * .8))
        if covered < required:
            issues.append(
                f'the root preserves only {covered}/{len(expected)} canonical top-level document sections; '
                f'at least {required} are required in source order'
            )
    return issues


def draft_node_evidence_lines(
    node: MindmapDraftNode,
    batch: list[dict[str, Any]],
    evidence_matches: list[dict[str, Any]],
    evidence_indexes: dict[str, int],
    depth: int = 0,
) -> list[str]:
    """Xuất các dòng dàn ý gắn chỉ số bằng chứng xác thực cho từng nút trong một lô tài liệu."""
    node_evidence: list[int] = []
    for source_index in dict.fromkeys(node.citation_indexes):
        if source_index < 1 or source_index > len(batch):
            raise PipelineError(
                'UNGROUNDABLE_CITATION',
                'Gemini returned a map-stage citation outside its source batch.',
                'generation',
                502,
            )
        match = batch[source_index - 1]
        vector_id = str(match['vector_id'])
        if vector_id not in evidence_indexes:
            evidence_matches.append(match)
            evidence_indexes[vector_id] = len(evidence_matches)
        node_evidence.append(evidence_indexes[vector_id])

    evidence_label = ','.join(str(value) for value in node_evidence)
    lines = [f'{"  " * depth}- [Evidence {evidence_label}] {node.label}']
    for child in node.children:
        lines.extend(draft_node_evidence_lines(
            child, batch, evidence_matches, evidence_indexes, depth + 1,
        ))
    return lines
