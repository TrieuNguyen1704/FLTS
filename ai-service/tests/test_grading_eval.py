"""S3a: grading sheets list every item once per grader, and the summary checks what graders typed."""
from __future__ import annotations

import csv
from pathlib import Path

from evaluation.grading_eval import load_rubric, make_sheets, read_scores, summarize

EXPORT = [
    {'id': 112, 'type': 'quiz', 'topic': 'Vật chất và ý thức', 'payload': {'questions': [
        {'question_text': 'Lênin định nghĩa vật chất là gì?', 'explanation': 'Trang 60.',
         'options': [{'option_text': 'Thực tại khách quan', 'is_correct': True}, {'option_text': 'Ý niệm', 'is_correct': False}],
         'citations': [{'source_locator': 'page 60'}, {'source_locator': 'page 60'}]},
        {'question_text': 'Ý thức là gì?', 'options': [], 'citations': [{'source_locator': 'pages 71-72'}]},
    ]}},
    {'id': 113, 'type': 'mindmap', 'topic': 'Tổng quan', 'payload': {'root': {'label': 'Triết học', 'children': [
        {'label': 'Chương 1', 'children': [], 'citations': [{'source_locator': 'page 3'}]}]}}},
]


def _fill(path: Path, scores: list[list[str]], comments: list[str]) -> None:
    with path.open(encoding='utf-8-sig', newline='') as handle:
        rows = list(csv.reader(handle))
    for row, values, comment in zip(rows[1:], scores, comments):
        row[5:5 + len(values)] = values
        row[-1] = comment
    with path.open('w', encoding='utf-8-sig', newline='') as handle:
        csv.writer(handle).writerows(rows)


def test_sheets_list_each_item_with_its_content_and_pages(tmp_path: Path) -> None:
    written = make_sheets(EXPORT, ['Vuong', 'Khoa'], tmp_path, load_rubric())
    assert sorted(p.relative_to(tmp_path).as_posix() for p in written) == [
        'Khoa/mindmap.csv', 'Khoa/quiz.csv', 'Vuong/mindmap.csv', 'Vuong/quiz.csv']
    rows = list(csv.reader((tmp_path / 'Vuong' / 'quiz.csv').open(encoding='utf-8-sig')))
    assert rows[0][5] == 'Đúng nguồn [grounded]' and len(rows[0]) == 5 + 5 + 1
    assert rows[1][2] == 'Q1' and '✓ (đáp án đúng)' in rows[1][3] and rows[1][4] == '60'
    assert rows[2][4] == '71-72'
    from evaluation.grading_eval import _pages
    assert _pages([{'document_name': 'chuong1.pdf', 'source_locator': 'page 5'}, {'document_name': 'chuong3.pdf', 'source_locator': 'pages 6-8'}]) \
        == 'chuong1.pdf tr.5; chuong3.pdf tr.6-8'
    mindmap = list(csv.reader((tmp_path / 'Vuong' / 'mindmap.csv').open(encoding='utf-8-sig')))
    assert mindmap[1][2] == 'all' and '  - Chương 1' in mindmap[1][3]


def test_export_saved_by_powershell_as_utf16_is_read(tmp_path: Path) -> None:
    from evaluation.grading_eval import read_export
    (tmp_path / 'ps.json').write_text('[{"id": 1, "topic": "Vật chất"}]', encoding='utf-16')
    (tmp_path / 'bash.json').write_text('[{"id": 1, "topic": "Vật chất"}]', encoding='utf-8')
    assert read_export(tmp_path / 'ps.json') == read_export(tmp_path / 'bash.json') == [{'id': 1, 'topic': 'Vật chất'}]


def test_summary_averages_checks_input_and_measures_agreement(tmp_path: Path) -> None:
    make_sheets(EXPORT[:1], ['Vuong', 'Khoa'], tmp_path, load_rubric())
    _fill(tmp_path / 'Vuong' / 'quiz.csv', [['5', '5', '4', '5', '2'], ['4', '4', '4', '4', '4']], ['Phương án B lộ', ''])
    _fill(tmp_path / 'Khoa' / 'quiz.csv', [['5', '4', '4', '3', '1'], ['4', '7', '', '4', '4']], ['', ''])
    scores, problems = read_scores(sorted(tmp_path.rglob('*.csv')))
    assert any('không phải số 1–5' in p for p in problems)
    assert any('thiếu điểm' in p for p in problems)
    assert any('chưa ghi nhận xét' in p for p in problems)  # Khoa gave Q1 a 1 without a comment
    summary = summarize(scores)
    assert summary['by_type']['quiz']['grounded'] == {'mean': 4.5, 'n': 4}
    # Pairs scored by both: (5,5)(5,4)(4,4)(5,3)(2,1) for Q1 and (4,4)(4,4)(4,4) for Q2 → 5 equal, 7 within one point.
    assert summary['agreement'] == {'pairs': 8, 'exact': 0.625, 'within_1': 0.875}
    assert len(summary['low_scores']) == 2
