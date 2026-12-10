"""Mindmap generation for topic retrieval and whole-document map-reduce, with quality repair."""
from __future__ import annotations

import json
from typing import Any

from pydantic import BaseModel

from app import config
from app.generators import document_outline
from app.generators.mindmap_skeleton import build_skeleton_draft
from app.generators.mindmap_structure import (
    mindmap_draft_stats,
    mindmap_markdown,
    mindmap_path_contract,
    mindmap_path_draft_to_tree,
    mindmap_quality_issues,
    normalize_mindmap_node,
)
from app.schemas.common import topic_data_block, TOPIC_REFUSAL_RULE, TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT
from app.schemas.mindmap import (
    MindmapDraft,
    MindmapGenerationRequest,
    MindmapPathDraft,
    MindmapPayload,
    MindmapTopicPathDraft,
)
from app.schemas.retrieval import SearchRequest
from app.services import grounding, retrieval, topic_guard
from app.services.retrieval import limit_matches_to_source_pages
from rag_pipeline import PipelineError


def repair_mindmap_if_needed(
    draft: MindmapDraft,
    request: MindmapGenerationRequest,
    matches: list[dict[str, Any]],
    grounded_context: str,
    stage: str,
    outline_node_count: int | None = None,
    expected_branches: list[str] | None = None,
) -> tuple[MindmapDraft, bool]:
    """Sửa lại bản nháp mindmap nếu chưa đạt yêu cầu chất lượng hoặc thiếu nhánh gốc chuẩn."""
    issues = mindmap_quality_issues(draft, request, len(matches), outline_node_count, expected_branches)
    if not issues:
        return draft, False
    config.LOGGER.warning('Mindmap quality repair requested stage=%s issues=%s', stage, '; '.join(issues))

    current_node_count, current_depth, _ = mindmap_draft_stats(draft.root)
    maximum_path_items = min(120, max(16, round(request.target_node_count * 1.5)))
    repair_instruction = (
        'Repair the Vietnamese mindmap below using only the grounded evidence. Preserve correct content and citations, '
        'but expand missing instructional detail and remove duplicates. The requested node count is a planning guide, '
        'not an exact quota: include as many nodes as the evidence genuinely needs.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Maximum depth: {request.depth}.\n'
        f'- Quality problems detected by the server: {"; ".join(issues)}.\n'
        f'- The current draft has {current_node_count} nodes at depth {current_depth}. Primarily regroup and enrich that '
        f'evidence-backed structure; return no more than {maximum_path_items} hierarchy paths. This is a usability '
        'guardrail, not a demand to produce exactly that many items.\n'
        '- Every major branch must contain its supported subtopics, and every node must use valid citation_indexes from '
        'the numbered evidence. Never invent filler merely to increase the count.\n\n'
        + (f'- Preserve these canonical root branches exactly and in source order: {json.dumps(expected_branches, ensure_ascii=False)}.\n\n' if expected_branches else '')
        + f'Current mindmap JSON:\n{json.dumps(draft.model_dump(), ensure_ascii=False)}\n\n'
        + f'{mindmap_path_contract(request.depth)}\n\nGrounded evidence:\n{grounded_context}'
    )

    def quality_validator(model: BaseModel) -> None:
        """Kiểm tra bản nháp đường dẫn mindmap sau khi sửa có đạt ngưỡng chất lượng hay không."""
        if not isinstance(model, MindmapPathDraft):
            raise TypeError('Mindmap quality validation requires MindmapPathDraft.')
        candidate = mindmap_path_draft_to_tree(model)
        remaining = mindmap_quality_issues(candidate, request, len(matches), outline_node_count, expected_branches)
        if remaining:
            config.LOGGER.warning('Mindmap quality repair rejected stage=%s issues=%s', stage, '; '.join(remaining))
            raise PipelineError(
                'LEARNING_OBJECT_QUALITY_INSUFFICIENT',
                'Gemini returned a mindmap that does not adequately cover the available source structure.',
                'quality_validation',
                502,
            )

    repaired_raw, _, _ = grounding.grounded_generation_cached(
        repair_instruction,
        MindmapPathDraft,
        f'{stage}-quality-repair',
        len(matches),
        'mindmap quality repair',
        quality_validator,
    )
    repaired = mindmap_path_draft_to_tree(MindmapPathDraft.model_validate(repaired_raw))
    remaining = mindmap_quality_issues(repaired, request, len(matches), outline_node_count)
    if remaining:
        config.LOGGER.warning('Mindmap quality repair failed post-validation stage=%s issues=%s', stage, '; '.join(remaining))
        raise PipelineError(
            'LEARNING_OBJECT_QUALITY_INSUFFICIENT',
            'Gemini returned a mindmap that does not adequately cover the available source structure.',
            'quality_validation',
            502,
        )
    return repaired, True


def generate_whole_document_mindmap(request: MindmapGenerationRequest) -> dict[str, Any]:
    """Sinh mindmap bao quát toàn bộ tài liệu từ cây khung mục lục hoặc quy trình map-reduce."""
    matches = retrieval.document_collection_matches(request.course_id, request.document_ids, request.section_keys)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'The selected documents do not contain processed chunks.', 'generation', 422)
    topic_guard.ensure_topic_in_documents(request.course_id, request.document_ids, request.topic)

    # Hierarchical data: branches come from the stored outline, so every section in scope is present.
    summaries = document_outline.section_summary_nodes(matches)
    skeleton = build_skeleton_draft(request, matches, summaries) if summaries else None
    if skeleton is not None:
        draft, evidence_matches, stats = skeleton
        root = normalize_mindmap_node(draft.root, evidence_matches, [], request.depth)
        payload = MindmapPayload(title=draft.title, description=draft.description, root=root, markdown='\n'.join(mindmap_markdown(root)))
        return {
            'mindmap': payload.model_dump(),
            'retrieval': {
                'query': request.topic,
                'scope_mode': 'whole_document',
                'match_count': len(matches),
                'document_count': len({match['document_id'] for match in matches}),
                'outline_source': 'section_tree',
                **stats,
                'embedding_model': config.EMBEDDING_MODEL,
                'collection': config.COLLECTION_NAME,
            },
            'generation_model': config.GENERATION_MODEL,
        }

    outline_context, evidence_matches, outline_meta = document_outline.build_whole_document_outline(
        topic=request.topic, difficulty=request.difficulty, depth=request.depth, matches=matches,
        cache_namespace='shared-document-outline',
    )
    branches = outline_meta['canonical_branches']
    canonical_requirement = (
        '- The following persisted hierarchy is authoritative. '
        f'Use exactly these headings verbatim as the root\'s main branches, in this order: {" | ".join(branches)}. '
        'Enrich below them rather than replacing them with conceptual categories:\n'
        f'{outline_meta["canonical_outline"]}\n'
    ) if branches else ''
    reduce_instruction = (
        'Create the final Vietnamese whole-document mindmap by merging all numbered section outlines below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Maximum depth: {request.depth}.\n'
        f'- Use approximately {request.target_node_count} nodes only as a planning guide. The real requirement is to '
        'represent every supported major chapter and the meaningful subtopics needed to understand it.\n'
        '- Preserve the document hierarchy and order where pedagogically meaningful. Merge duplicates, but retain every major chapter.\n'
        + canonical_requirement
        + '- Each node must cite one or more valid Evidence numbers shown in brackets as citation_indexes. Never invent an index.\n'
        '- Do not stop at a flat list of chapter names. Expand major branches with supported definitions, arguments, '
        'relationships, examples, formulas, and conclusions.\n'
        '- Labels must be concise but specific. Do not invent filler to reach a numeric target.\n'
        '- Do not add knowledge absent from the outlines.\n'
        f'- {TOPIC_REFUSAL_RULE_WHOLE_DOCUMENT}\n\n'
        f'{mindmap_path_contract(request.depth)}\n\nSection outlines:\n{outline_context}'
    )
    raw_final_paths, final_cached, final_citation_repaired = grounding.grounded_generation_cached(
        reduce_instruction,
        MindmapTopicPathDraft,
        'mindmap-reduce',
        len(evidence_matches),
        'whole-document mindmap',
    )
    final_draft = mindmap_path_draft_to_tree(MindmapPathDraft.model_validate(raw_final_paths))
    final_draft, repaired = repair_mindmap_if_needed(
        final_draft, request, evidence_matches, outline_context, 'whole-document-mindmap',
        outline_meta['outline_node_count'], outline_meta['canonical_branches'],
    )
    root = normalize_mindmap_node(final_draft.root, evidence_matches, [], request.depth)
    payload = MindmapPayload(
        title=final_draft.title,
        description=final_draft.description,
        root=root,
        markdown='\n'.join(mindmap_markdown(root)),
    )
    return {
        'mindmap': payload.model_dump(),
        'retrieval': {
            'query': request.topic,
            'scope_mode': 'whole_document',
            'match_count': len(matches),
            'document_count': len({match['document_id'] for match in matches}),
            'batch_count': outline_meta['batch_count'],
            'cached_batch_count': outline_meta['cached_batch_count'],
            'citation_repair_batch_count': outline_meta['citation_repair_batch_count'],
            'reduce_cache_hit': final_cached,
            'citation_repair_applied': final_citation_repaired or outline_meta['citation_repair_batch_count'] > 0,
            'quality_repair_applied': repaired,
            'outline_node_count': outline_meta['outline_node_count'],
            'canonical_section_count': outline_meta['canonical_section_count'],
            'structure_source': outline_meta['structure_source'],
            'outline_source': outline_meta.get('outline_source', 'map_reduce'),
            'embedding_model': config.EMBEDDING_MODEL,
            'collection': config.COLLECTION_NAME,
        },
        'generation_model': config.GENERATION_MODEL,
    }


def generate_topic_mindmap(request: MindmapGenerationRequest) -> dict[str, Any]:
    """Sinh mindmap phân cấp theo chủ đề dựa trên các đoạn tài liệu truy xuất được."""
    retrieved = retrieval.search_collection(SearchRequest(
        course_id=request.course_id, query=request.topic, top_k=request.top_k, document_ids=request.document_ids,
    ))
    matches = limit_matches_to_source_pages(retrieved['matches'], request.max_pages)
    if not matches:
        raise PipelineError('NO_GROUNDED_CONTEXT', 'No processed chunks matched this mindmap topic.', 'generation', 422)
    topic_guard.ensure_topic_supported(request.topic, retrieved['matches'])
    context = '\n\n'.join(
        f'[Source {index}] [Hierarchy] {" > ".join(match.get("heading_path") or []) or "not detected"}\n{match["content"]}'
        for index, match in enumerate(matches, start=1)
    )
    topic_branches = list(dict.fromkeys(
        match['heading_path'][0] for match in matches if match.get('heading_path')
    ))
    structure_requirement = (
        '7. Preserve these relevant source hierarchy branches verbatim and in source order: '
        f'{json.dumps(topic_branches, ensure_ascii=False)}. Add concepts below them.\n\n'
    ) if topic_branches else ''
    instruction = (
        'Create a Vietnamese hierarchical knowledge mindmap using only the numbered source chunks below.\n'
        + topic_data_block(request.topic)
        + f'- Difficulty: {request.difficulty} | Maximum tree depth: {request.depth}\n'
        f'- Context is limited to at most {request.max_pages} distinct source pages or locators.\n\n'
        'REQUIREMENTS:\n'
        '1. Return one meaningful root and 2-6 main branches. Expand each supported main branch with the definitions, '
        'relationships, examples, formulas, or implications required to understand it; never stop at a flat heading list when details exist. Never exceed the requested depth.\n'
        '2. Every node must include valid citation_indexes referencing its supporting [Source] numbers.\n'
        '3. Do not return node IDs or source metadata; the server assigns authoritative IDs and citations.\n'
        '4. Correct malformed notation and wrap mathematical expressions in standard LaTeX $...$ or $$...$$.\n'
        '5. Avoid duplicate branches and do not add facts absent from the context.\n'
        f'6. {TOPIC_REFUSAL_RULE}\n\n'
        + structure_requirement
        + f'{mindmap_path_contract(request.depth)}\n\nSource chunks:\n{context}'
    )
    raw_draft, citation_repaired = grounding.grounded_generation_direct(
        instruction,
        MindmapTopicPathDraft,
        len(matches),
        'topic mindmap',
        'MINDMAP_GENERATION_FAILED',
        'Gemini could not generate a valid mindmap.',
    )
    draft = mindmap_path_draft_to_tree(MindmapPathDraft.model_validate(raw_draft))

    draft, repaired = repair_mindmap_if_needed(
        draft, request, matches, context, 'topic-mindmap', None, topic_branches,
    )
    root = normalize_mindmap_node(draft.root, matches, [], request.depth)
    payload = MindmapPayload(
        title=draft.title, description=draft.description, root=root,
        markdown='\n'.join(mindmap_markdown(root)),
    )
    return {
        'mindmap': payload.model_dump(),
        'retrieval': {'query': retrieved['query'], 'scope_mode': 'topic', 'match_count': len(matches), 'max_pages': request.max_pages,
                      'citation_repair_applied': citation_repaired,
                      'quality_repair_applied': repaired,
                      'structure_source': 'persisted_outline' if topic_branches else 'provider_inferred',
                      'embedding_model': retrieved['embedding_model'], 'collection': retrieved['collection']},
        'generation_model': config.GENERATION_MODEL,
    }
