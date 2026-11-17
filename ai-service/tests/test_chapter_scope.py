"""Chapter scope for whole-document generation, and LaTeX commands broken by JSON escapes."""
from __future__ import annotations

import json

from app.generators.document_outline import reliable_root_branches
from app.services import grounding, retrieval, vector_store


class FakeCollection:
    def __init__(self, rows: list[dict]) -> None:
        self.rows = rows

    def get(self, where=None, include=None):
        return {
            'ids': [row['id'] for row in self.rows],
            'documents': [row['content'] for row in self.rows],
            'metadatas': [row['metadata'] for row in self.rows],
        }


def chunk(vector_id: str, document_id: int, section_key: str, index: int) -> dict:
    return {'id': vector_id, 'content': f'chunk {vector_id}', 'metadata': {
        'course_id': '1', 'document_id': str(document_id), 'document_name': f'doc-{document_id}.pdf',
        'processing_run_id': '5', 'chunk_index': index, 'section_key': section_key, 'node_type': 'child',
    }}


def test_a_chapter_scope_keeps_only_the_chosen_sections(monkeypatch) -> None:
    rows = [
        chunk('17:5:0', 17, 'section-0001', 0),  # chapter 1
        chunk('17:5:1', 17, 'section-0021', 1),  # chapter 2
        chunk('17:5:2', 17, 'section-0030', 2),  # 2.3.1, inside chapter 2
        chunk('17:5:3', 17, 'section-0050', 3),  # chapter 3
        chunk('18:5:0', 18, 'section-0001', 0),  # another document, same key as chapter 1 of doc 17
    ]
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: FakeCollection(rows))

    everything = retrieval.document_collection_matches(1, [17, 18])
    chapter_two = retrieval.document_collection_matches(1, [17, 18], ['17:section-0021', '17:section-0030'])

    assert len(everything) == 5
    assert [match['vector_id'] for match in chapter_two] == ['17:5:1', '17:5:2']


def test_latex_commands_swallowed_by_json_escapes_are_restored() -> None:
    # What json.loads makes of Gemini's single-backslash LaTeX.
    raw = '{"back": "$\\frac{n!}{k!}$ và $\\bar{C}_n^k$, $a \\times b$, $x \\neq y$", "front": "Dòng 1\\nDòng 2"}'
    payload = grounding.restore_latex_escapes(json.loads(raw))

    assert payload['back'] == '$\\frac{n!}{k!}$ và $\\bar{C}_n^k$, $a \\times b$, $x \\neq y$'
    # A real line break outside a formula is kept.
    assert payload['front'] == 'Dòng 1\nDòng 2'


def test_evidence_numbers_copied_into_the_text_are_removed() -> None:
    payload = grounding.strip_evidence_markers({'bullet_points': [
        'Tập hợp là tập các đối tượng có cùng bản chất [28, 29].',
        'Lực lượng tập hợp là số phần tử của tập hợp [29]',
        'Các định lý gồm luật De Morgan [Evidence 31] [32].',
        '[1, 2]',
        'Ma trận $[1, 2]$',
    ], 'citation_indexes': [28, 29]})

    assert payload['bullet_points'] == [
        'Tập hợp là tập các đối tượng có cùng bản chất.',
        'Lực lượng tập hợp là số phần tử của tập hợp',
        'Các định lý gồm luật De Morgan.',
        '[1, 2]',
        'Ma trận $[1, 2]$',
    ]
    assert payload['citation_indexes'] == [28, 29]


def test_one_chosen_chapter_uses_its_numbered_subsections_as_main_branches() -> None:
    chapter = 'CHƯƠNG 2: LÝ THUYẾT TỔ HỢP'
    sections = [{'path': path} for path in (
        [chapter], [chapter, '2.1. TẬP HỢP'], [chapter, '2.1. TẬP HỢP', '2.1.1. Khái niệm'],
        [chapter, '2.2. MỘT SỐ NGUYÊN LÝ CƠ BẢN'], [chapter, 'BÀI TẬP'], [chapter, '27. Cung điện'],
    )]

    assert reliable_root_branches(sections) == ['2.1. TẬP HỢP', '2.2. MỘT SỐ NGUYÊN LÝ CƠ BẢN']
    # Several chapters keep the chapter-level rule.
    assert reliable_root_branches(sections + [{'path': ['CHƯƠNG 3: LÝ THUYẾT ĐỒ THỊ']}]) == [chapter, 'CHƯƠNG 3: LÝ THUYẾT ĐỒ THỊ']
