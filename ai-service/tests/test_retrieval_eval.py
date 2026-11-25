"""S3a: the retrieval metrics count a hit only on the right document and an answer page."""
from __future__ import annotations

import pytest

from evaluation.retrieval_eval import first_hit_rank, locate, summarize


def test_first_hit_needs_the_right_document_and_an_answer_page() -> None:
    hits = [
        {'document_id': '9', 'page_start': 60, 'page_end': 60},   # right page, wrong document
        {'document_id': '21', 'page_start': 58, 'page_end': 59},  # right document, wrong pages
        {'document_id': '21', 'page_start': 59, 'page_end': 61},  # covers page 60
    ]
    assert first_hit_rank(hits, 21, {60}) == 3
    assert first_hit_rank(hits, 21, {116, 118}) is None
    assert first_hit_rank([{'document_id': '21', 'page_start': None, 'page_end': None}], 21, {1}) is None


def test_summary_scores_answerable_rows_and_guard_separately() -> None:
    rows = [
        {'file': 'a', 'type': 'definition', 'difficulty': 'easy', 'rank': 1, 'guard': 'full'},
        {'file': 'a', 'type': 'paraphrase', 'difficulty': 'hard', 'rank': 4, 'guard': 'none'},
        {'file': 'a', 'type': 'fact', 'difficulty': 'easy', 'rank': None, 'guard': 'partial'},
        {'file': 'a', 'type': 'off_topic', 'difficulty': 'easy', 'rank': None, 'guard': 'none'},
    ]
    summary = summarize(rows)
    assert summary['overall'] == {'n': 3, 'hit@1': 0.333, 'hit@3': 0.333, 'hit@5': 0.667, 'hit@10': 0.667, 'mrr@10': 0.417}
    assert summary['by_type']['paraphrase']['hit@3'] == 0
    assert summary['guard'] == {'off_topic_blocked': '1/1', 'on_topic_wrongly_blocked': '1/3'}


def test_documents_are_found_by_file_name_and_ambiguity_is_refused() -> None:
    metadatas = [
        {'course_id': '8', 'document_id': '21', 'document_name': '[studocu.com] - Giáo trình Bài Giảng Triết Học Mác Lênin.pdf'},
        {'course_id': '22', 'document_id': '50', 'document_name': 'vat-ly-thien-van__6.chuong3_luong-giac-cau.pdf'},
        {'course_id': '22', 'document_id': '51', 'document_name': 'vat-ly-thien-van__2.chuong1_mo-dau.pdf'},
    ]
    assert locate({'triết học mác lênin', 'chuong3_luong-giac-cau'}, metadatas) == {
        'triết học mác lênin': (8, 21, metadatas[0]['document_name']),
        'chuong3_luong-giac-cau': (22, 50, metadatas[1]['document_name']),
    }
    with pytest.raises(SystemExit):
        locate({'vat-ly-thien-van'}, metadatas)
