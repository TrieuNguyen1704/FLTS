from __future__ import annotations

import json
from types import SimpleNamespace

from fastapi.testclient import TestClient

import main
from app import config
from app.generators import document_outline
from app.services import gemini
from app.services import grounding
from app.generators import mindmap as mindmap_generator
from app.generators import mindmap_structure
from app.services import retrieval
from app.services import topic_guard
from app.services import vector_store
from app.schemas.mindmap import MindmapDraft, MindmapDraftNode, MindmapGenerationRequest, MindmapPathDraft
from app.schemas.retrieval import SourcePreviewRequest


def source_matches() -> dict:
    return {
        'query': 'Không gian vector', 'embedding_model': 'gemini-embedding-2',
        'collection': 'flts_document_chunks',
        'matches': [{
            'vector_id': f'7:14:{index}', 'content': f'Grounded page {index + 1}.',
            'score': .9, 'document_id': 7, 'document_name': 'linear-algebra.pdf',
            'source_locator': f'page {index + 1}',
        } for index in range(4)],
    }


class MindmapModels:
    def __init__(self, citation_index: int = 1, too_deep: bool = False) -> None:
        self.citation_index = citation_index
        self.too_deep = too_deep

    def generate_content(self, **_: object) -> object:
        definition_path = ['Định nghĩa', 'Phép cộng $u+v$']
        if self.too_deep:
            definition_path = ['Định nghĩa', 'Cấp ba', 'Cấp bốn']
        return SimpleNamespace(text=json.dumps({
            'title': 'Không gian vector', 'description': 'Sơ đồ có căn cứ.',
            'items': [
                {'path': definition_path, 'citation_indexes': [self.citation_index]},
                {'path': ['Tính chất'], 'citation_indexes': [2]},
            ],
        }))


def test_mindmap_maps_authoritative_citations_ids_and_limits_pages(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    monkeypatch.setattr(retrieval, 'search_collection', lambda _: source_matches())
    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=MindmapModels()))
    response = TestClient(main.app).post(
        '/internal/v1/learning-objects/generate-mindmap',
        headers={'Authorization': 'Bearer test-token'},
        json={'course_id': 4, 'topic': 'Không gian vector', 'depth': 3, 'top_k': 8, 'max_pages': 2},
    )
    assert response.status_code == 200, response.text
    payload = response.json()
    root = payload['mindmap']['root']
    assert root['id'] == 'root'
    assert root['children'][0]['id'] == 'node_1'
    assert root['children'][0]['children'][0]['id'] == 'node_1_1'
    assert root['children'][0]['citations'][0] == {
        'vector_id': '7:14:0', 'source_locator': 'page 1',
        'document_id': 7, 'document_name': 'linear-algebra.pdf',
    }
    assert payload['retrieval']['match_count'] == 2
    assert payload['mindmap']['markdown'].startswith('# Không gian vector')


def test_mindmap_rejects_untrusted_citation_and_excess_depth(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    monkeypatch.setattr(retrieval, 'search_collection', lambda _: source_matches())
    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=MindmapModels(citation_index=3)))
    client = TestClient(main.app)
    response = client.post('/internal/v1/learning-objects/generate-mindmap', headers={'Authorization': 'Bearer test-token'}, json={
        'course_id': 4, 'topic': 'Vector space', 'depth': 3, 'max_pages': 2,
    })
    assert response.status_code == 502
    assert response.json()['detail']['code'] == 'UNGROUNDABLE_CITATION'

    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=MindmapModels(too_deep=True)))
    response = client.post('/internal/v1/learning-objects/generate-mindmap', headers={'Authorization': 'Bearer test-token'}, json={
        'course_id': 4, 'topic': 'Vector space', 'depth': 2, 'max_pages': 3,
    })
    assert response.status_code == 502
    assert response.json()['detail']['code'] == 'MINDMAP_SCHEMA_INVALID'


def test_mindmap_validates_parameters_before_provider_call(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    response = TestClient(main.app).post(
        '/internal/v1/learning-objects/generate-mindmap', headers={'Authorization': 'Bearer test-token'},
        json={'course_id': 4, 'topic': 'x', 'depth': 8, 'max_pages': 20},
    )
    assert response.status_code == 422


def test_mindmap_null_child_placeholders_are_removed_before_validation() -> None:
    cleaned = mindmap_structure.clean_mindmap_draft_node({
        'label': 'Root', 'citation_indexes': [1],
        'children': [None, {'label': 'Child', 'citation_indexes': [1], 'children': [None]}],
    })
    assert len(cleaned['children']) == 1
    assert cleaned['children'][0]['children'] == []


def test_whole_document_mindmap_covers_all_chunks_and_reports_resume_metadata(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    matches = source_matches()['matches']
    monkeypatch.setattr(retrieval, 'document_collection_matches', lambda _course, _documents, _sections=None: matches)
    # The whole-document topic gate embeds the theme; this test covers map-reduce, not the gate.
    monkeypatch.setattr(topic_guard, 'ensure_topic_in_documents', lambda *_args: matches)
    monkeypatch.setattr(document_outline, 'context_batches', lambda values: [values[:2], values[2:]])

    def generated(_instruction, _schema, stage, *_args, **_kwargs):
        if '-map-' in stage:
            return ({
                'title': stage,
                'description': '',
                'items': [
                    {'path': [f'{stage} section', f'{stage} concept A'], 'citation_indexes': [1]},
                    {'path': [f'{stage} section', f'{stage} concept B'], 'citation_indexes': [2]},
                ],
            }, stage.endswith('map-1'), False)
        return ({
            'title': 'Complete map',
            'description': 'Whole-document synthesis',
            'items': [
                {'path': ['First section', 'First definition'], 'citation_indexes': [1]},
                {'path': ['First section', 'First relationship'], 'citation_indexes': [1]},
                {'path': ['First section', 'First example'], 'citation_indexes': [1]},
                {'path': ['Second section', 'Second definition'], 'citation_indexes': [3]},
                {'path': ['Second section', 'Second application'], 'citation_indexes': [3]},
                {'path': ['Second section', 'Second conclusion'], 'citation_indexes': [3]},
            ],
        }, False, False)

    monkeypatch.setattr(grounding, 'grounded_generation_cached', generated)
    response = TestClient(main.app).post(
        '/internal/v1/learning-objects/generate-mindmap',
        headers={'Authorization': 'Bearer test-token'},
        json={
            'course_id': 4,
            'topic': 'Entire textbook',
            'depth': 4,
            'scope_mode': 'whole_document',
            'target_node_count': 40,
            'document_ids': [7],
        },
    )
    assert response.status_code == 200, response.text
    payload = response.json()
    assert payload['retrieval']['scope_mode'] == 'whole_document'
    assert payload['retrieval']['match_count'] == 4
    assert payload['retrieval']['batch_count'] == 2
    assert payload['retrieval']['cached_batch_count'] == 1
    assert payload['mindmap']['root']['children'][1]['citations'][0]['vector_id'] == '7:14:2'


def test_mindmap_quality_repairs_a_flat_summary_without_forcing_exact_target(monkeypatch) -> None:
    request = MindmapGenerationRequest(
        course_id=4, topic='Complete course', difficulty='hard', depth=5,
        scope_mode='whole_document', target_node_count=30, document_ids=[7],
    )
    shallow = MindmapDraft(
        title='Too shallow', description='',
        root=MindmapDraftNode(label='Course', citation_indexes=[1], children=[
            MindmapDraftNode(label='Chapter one', citation_indexes=[1]),
            MindmapDraftNode(label='Chapter two', citation_indexes=[2]),
        ]),
    )
    repaired_payload = {
        'title': 'Useful course map', 'description': '',
        'items': [
            {'path': ['Chapter one', f'Concept 1{suffix}'], 'citation_indexes': [1]}
            for suffix in ['A', 'B', 'C']
        ] + [
            {'path': ['Chapter two', f'Concept 2{suffix}'], 'citation_indexes': [2]}
            for suffix in ['A', 'B', 'C']
        ] + [
            {'path': ['Chapter three', f'Concept 3{suffix}'], 'citation_indexes': [3]}
            for suffix in ['A', 'B', 'C']
        ],
    }
    monkeypatch.setattr(grounding, 'grounded_generation_cached', lambda *_args, **_kwargs: (repaired_payload, False, False))

    repaired, changed = mindmap_generator.repair_mindmap_if_needed(
        shallow, request, source_matches()['matches'], 'grounded outline', 'quality-test', 18,
    )

    assert changed is True
    assert mindmap_structure.mindmap_draft_stats(repaired.root)[:2] == (13, 3)
    assert len(repaired.root.children) == 3


def test_whole_document_preview_reports_total_scope_instead_of_topic_cap() -> None:
    request = SourcePreviewRequest(
        course_id=4,
        topic='Entire textbook',
        learning_object_type='mindmap',
        requested_count=4,
        document_ids=[7],
        scope_mode='whole_document',
    )
    retrieved = source_matches()
    retrieved['total_scope_chunks'] = 83

    preview = retrieval.build_source_preview(request, retrieved, {
        'topic_supported': 'full', 'topic_reason': 'Chủ đề bao quát toàn bộ tài liệu.', 'topic_check': None,
    })

    assert preview['assessment'] == 'sufficient'
    assert preview['retrieval']['total_scope_chunks'] == 83
    assert '83 đoạn' in preview['message']
    assert 'toàn bộ phạm vi' in preview['message']


def test_legacy_chunk_recovers_page_locator_from_extracted_text() -> None:
    match = vector_store.match_from_chroma(
        '7:14:3',
        '[Page 12] First section. [Page 13] Continued section.',
        {'document_id': '7', 'document_name': 'legacy.pdf', 'chunk_index': 3},
        .91,
    )

    assert match['source_locator'] == 'pages 12-13'
    assert match['page_start'] == 12
    assert match['page_end'] == 13


def test_map_reduce_preserves_evidence_for_each_nested_node() -> None:
    batch = source_matches()['matches'][:2]
    evidence_matches = []
    evidence_indexes = {}
    node = MindmapDraftNode(
        label='Parent',
        citation_indexes=[1],
        children=[MindmapDraftNode(label='Nested detail', citation_indexes=[2])],
    )

    lines = mindmap_structure.draft_node_evidence_lines(node, batch, evidence_matches, evidence_indexes)

    assert lines == ['- [Evidence 1] Parent', '  - [Evidence 2] Nested detail']
    assert [match['vector_id'] for match in evidence_matches] == ['7:14:0', '7:14:1']


def test_hierarchical_generation_keeps_provider_client_alive(monkeypatch, tmp_path) -> None:
    state = {'closed': False, 'calls': 0}

    class LifecycleSensitiveModels:
        def generate_content(self, **_kwargs):
            assert state['closed'] is False
            state['calls'] += 1
            return SimpleNamespace(text=json.dumps({
                'title': 'Stable hierarchy',
                'description': '',
                'root': {
                    'label': 'Root',
                    'citation_indexes': [1],
                    'children': [
                        {'label': 'Branch', 'citation_indexes': [1], 'children': []},
                    ],
                },
            }))

    models = LifecycleSensitiveModels()

    class LifecycleSensitiveClient:
        def __init__(self) -> None:
            self.models = models

        def __del__(self) -> None:
            state['closed'] = True

    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'generation-cache.sqlite3'))
    monkeypatch.setattr(gemini, 'gemini_client', LifecycleSensitiveClient)

    payload, cache_hit = grounding.structured_generation_cached('grounded input', MindmapDraft, 'map-1')

    assert cache_hit is False
    assert payload['title'] == 'Stable hierarchy'
    assert state['calls'] == 1


def test_grounded_cache_evicts_only_poisoned_entry_before_reusing_it(monkeypatch, tmp_path) -> None:
    cache_path = tmp_path / 'generation-cache.sqlite3'
    instruction = 'Two numbered sources'
    stage = 'map-1'
    poisoned = {
        'title': 'Poisoned', 'description': '',
        'root': {'label': 'Root', 'citation_indexes': [84], 'children': []},
    }
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(cache_path))
    key = grounding.structured_generation_cache_key(instruction, MindmapDraft, stage)
    with grounding.hierarchical_cache_connection() as connection:
        connection.execute(
            'INSERT INTO generation_cache(cache_key,payload_json,created_at) VALUES (?,?,?)',
            (key, json.dumps(poisoned), '2026-10-23T00:00:00+00:00'),
        )

    state = {'calls': 0}

    class ValidModels:
        def generate_content(self, **_kwargs):
            state['calls'] += 1
            return SimpleNamespace(text=json.dumps({
                'title': 'Grounded', 'description': '',
                'root': {'label': 'Root', 'citation_indexes': [2], 'children': []},
            }))

    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=ValidModels()))
    payload, cache_hit, repaired = grounding.grounded_generation_cached(
        instruction, MindmapDraft, stage, 2, 'test map',
    )

    assert cache_hit is False
    assert repaired is False
    assert payload['root']['citation_indexes'] == [2]
    assert state['calls'] == 1
    with grounding.hierarchical_cache_connection() as connection:
        rows = connection.execute('SELECT payload_json FROM generation_cache').fetchall()
    assert len(rows) == 1
    assert json.loads(rows[0][0])['root']['citation_indexes'] == [2]


def test_grounded_generation_repairs_fresh_out_of_range_citation_once(monkeypatch, tmp_path) -> None:
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'generation-cache.sqlite3'))
    state = {'calls': 0}

    class RepairingModels:
        def generate_content(self, **_kwargs):
            state['calls'] += 1
            citation = 84 if state['calls'] == 1 else 1
            return SimpleNamespace(text=json.dumps({
                'title': 'Hierarchy', 'description': '',
                'root': {'label': 'Root', 'citation_indexes': [citation], 'children': []},
            }))

    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=RepairingModels()))
    payload, cache_hit, repaired = grounding.grounded_generation_cached(
        'Only source 1 exists', MindmapDraft, 'map-1', 1, 'test map',
    )

    assert cache_hit is False
    assert repaired is True
    assert payload['root']['citation_indexes'] == [1]
    assert state['calls'] == 2
    with grounding.hierarchical_cache_connection() as connection:
        assert connection.execute('SELECT COUNT(*) FROM generation_cache').fetchone()[0] == 1


def test_topic_generation_uses_the_same_bounded_citation_repair(monkeypatch) -> None:
    state = {'calls': 0}

    class TopicRepairModels:
        def generate_content(self, **_kwargs):
            state['calls'] += 1
            citation = 9 if state['calls'] == 1 else 2
            return SimpleNamespace(text=json.dumps({
                'title': 'Topic map', 'description': '',
                'root': {'label': 'Root', 'citation_indexes': [citation], 'children': [
                    {'label': 'Branch one', 'citation_indexes': [1], 'children': []},
                    {'label': 'Branch two', 'citation_indexes': [2], 'children': []},
                ]},
            }))

    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=TopicRepairModels()))
    payload, repaired = grounding.grounded_generation_direct(
        'Only two sources exist', MindmapDraft, 2, 'topic mindmap',
        'MINDMAP_GENERATION_FAILED', 'Could not generate mindmap.',
    )

    assert repaired is True
    assert payload['root']['citation_indexes'] == [2]
    assert state['calls'] == 2


def test_path_draft_builds_a_deterministic_deep_tree_and_merges_prefixes() -> None:
    draft = MindmapPathDraft(
        title='Course map',
        items=[
            {'path': ['Chapter one', 'Topic A', 'Definition'], 'citation_indexes': [1]},
            {'path': ['Chapter one', 'Topic A', 'Example'], 'citation_indexes': [2]},
            {'path': ['Chapter two', 'Topic B'], 'citation_indexes': [3]},
        ],
    )

    tree = mindmap_structure.mindmap_path_draft_to_tree(draft)

    assert mindmap_structure.mindmap_draft_stats(tree.root)[:2] == (7, 4)
    assert [child.label for child in tree.root.children] == ['Chapter one', 'Chapter two']
    assert [child.label for child in tree.root.children[0].children[0].children] == ['Definition', 'Example']
    assert tree.root.children[0].citation_indexes == [1, 2]


def test_path_draft_promotes_a_repeated_course_wrapper_and_allows_reused_labels_across_chapters() -> None:
    request = MindmapGenerationRequest(
        course_id=8,
        topic='Whole course',
        depth=5,
        scope_mode='whole_document',
        target_node_count=10,
        document_ids=[11],
    )
    draft = MindmapPathDraft(
        title='Course overview',
        items=[
            {'path': ['Philosophy', 'Chapter one', 'Concept', 'Definition A'], 'citation_indexes': [1]},
            {'path': ['Philosophy', 'Chapter one', 'Example', 'Example A'], 'citation_indexes': [1]},
            {'path': ['Philosophy', 'Chapter two', 'Concept', 'Definition B'], 'citation_indexes': [2]},
            {'path': ['Philosophy', 'Chapter two', 'Example', 'Example B'], 'citation_indexes': [2]},
        ],
    )

    tree = mindmap_structure.mindmap_path_draft_to_tree(draft)

    assert tree.root.label == 'Philosophy'
    assert [child.label for child in tree.root.children] == ['Chapter one', 'Chapter two']
    assert mindmap_structure.mindmap_quality_issues(tree, request, evidence_count=4, outline_node_count=10) == []


def test_provider_generation_retries_temporary_unavailable_errors(monkeypatch) -> None:
    state = {'calls': 0, 'delays': []}

    class TemporarilyUnavailableModels:
        def generate_content(self, **_kwargs):
            state['calls'] += 1
            if state['calls'] < 3:
                raise RuntimeError('503 UNAVAILABLE: model is experiencing high demand')
            return SimpleNamespace(text='{}')

    monkeypatch.setattr(config, 'GENERATION_MAX_RETRIES', 3)
    monkeypatch.setattr(config, 'GENERATION_RETRY_BASE_SECONDS', 2)
    monkeypatch.setattr(gemini, 'gemini_client', lambda: SimpleNamespace(models=TemporarilyUnavailableModels()))
    monkeypatch.setattr(gemini.time, 'sleep', lambda delay: state['delays'].append(delay))

    response = gemini.generate_structured_content('prompt', MindmapPathDraft, 'test-stage')

    assert response.text == '{}'
    assert state == {'calls': 3, 'delays': [2, 4]}


def test_canonical_outline_is_rebuilt_from_persisted_chunk_metadata_in_source_order() -> None:
    matches = source_matches()['matches']
    matches[0].update({'section_key': 's1', 'heading_path': ['Chương I', 'Mục 1.1']})
    matches[1].update({'section_key': 's1', 'heading_path': ['Chương I', 'Mục 1.1']})
    matches[2].update({'section_key': 's2', 'heading_path': ['Chương II', 'Mục 2.1']})
    matches[3].update({'section_key': 's3', 'heading_path': ['Chương II', 'Mục 2.2']})

    sections, outline = document_outline.canonical_document_outline(matches)

    assert [section['section_key'] for section in sections] == ['s1', 's2', 's3']
    assert outline.index('Chương I > Mục 1.1') < outline.index('Chương II > Mục 2.1')


def test_mindmap_quality_rejects_missing_canonical_chapter_branch() -> None:
    request = MindmapGenerationRequest(
        course_id=8, topic='Giáo trình', depth=4, scope_mode='whole_document',
        target_node_count=10, document_ids=[11],
    )
    draft = MindmapDraft(
        title='Giáo trình',
        root=MindmapDraftNode(label='Giáo trình', citation_indexes=[1], children=[
            MindmapDraftNode(label='Chương I', citation_indexes=[1], children=[
                MindmapDraftNode(label='Mục 1.1', citation_indexes=[1]),
                MindmapDraftNode(label='Mục 1.2', citation_indexes=[1]),
                MindmapDraftNode(label='Mục 1.3', citation_indexes=[1]),
            ]),
            MindmapDraftNode(label='Chủ đề do AI tự nhóm', citation_indexes=[2], children=[
                MindmapDraftNode(label='Khái niệm A', citation_indexes=[2]),
                MindmapDraftNode(label='Khái niệm B', citation_indexes=[2]),
                MindmapDraftNode(label='Khái niệm C', citation_indexes=[2]),
            ]),
        ]),
    )

    issues = mindmap_structure.mindmap_quality_issues(
        draft, request, evidence_count=4, outline_node_count=10,
        expected_branches=['Chương I', 'Chương II'],
    )

    assert any('canonical top-level document sections' in issue for issue in issues)


def test_reliable_root_branches_enforces_chapters_once_and_in_chapter_order() -> None:
    from app.generators.document_outline import reliable_root_branches

    sections = [{'path': [root]} for root in [
        'CHƯƠNG 3: LÝ THUYẾT ĐỒ THỊ',          # a table-of-contents chunk surfaced chapter 3 first
        'Chương 1', 'phần tử của A đều thuộc B',
        'Chương 1: Đối tượng nghiên cứu', 'CHƯƠNG II', 'Chương nhập môn',
    ]]
    assert reliable_root_branches(sections) == [
        'Chương nhập môn', 'Chương 1: Đối tượng nghiên cứu', 'CHƯƠNG II', 'CHƯƠNG 3: LÝ THUYẾT ĐỒ THỊ',
    ]
    # Without explicit chapters the persisted roots are still enforced as before.
    assert reliable_root_branches([{'path': ['Giới thiệu']}, {'path': ['Ứng dụng']}]) == ['Giới thiệu', 'Ứng dụng']
    # A slide deck without headings has one file-named section; it must not become a required branch.
    assert reliable_root_branches([{'path': ['lap-trinh-php bai-giang']}]) == []
