from __future__ import annotations

import json
from types import SimpleNamespace

from app.generators import study_qa
from app.schemas.retrieval import StudyQaHistoryTurn, StudyQaRequest


def test_study_qa_refuses_off_topic_without_calling_gemini(monkeypatch):
    monkeypatch.setattr(
        study_qa.retrieval,
        'search_collection',
        lambda req: {
            'matches': [
                {
                    'vector_id': 'v1',
                    'document_id': 1,
                    'document_name': 'giao-trinh.pdf',
                    'source_locator': 'Trang 3',
                    'heading_path': ['Chương 1'],
                    'content': 'Khái niệm thuật toán sắp xếp.',
                    'similarity': 0.12,
                }
            ]
        },
    )

    def fail_gemini():
        raise AssertionError('Gemini should not be called when similarity is below threshold')

    monkeypatch.setattr(study_qa.gemini, 'gemini_client', fail_gemini)

    result = study_qa.answer_study_question(StudyQaRequest(course_id=1, question='Cách nấu phở bò ngon?'))
    assert result['supported'] is False
    assert result['citations'] == []
    assert result['follow_up_questions'] == []
    assert 'ngoài phạm vi giáo trình' in result['refusal_reason']


def test_study_qa_returns_grounded_answer_with_history_and_context(monkeypatch):
    captured = {}

    def fake_search(req):
        captured['query'] = req.query
        return {
            'matches': [
                {
                    'vector_id': 'v10',
                    'document_id': 4,
                    'document_name': 'dsa.pdf',
                    'source_locator': 'Trang 12',
                    'heading_path': ['Chương 2', 'QuickSort'],
                    'content': 'QuickSort có độ phức tạp trung bình O(n log n) và xấu nhất O(n^2).',
                    'similarity': 0.85,
                }
            ]
        }

    monkeypatch.setattr(study_qa.retrieval, 'search_collection', fake_search)

    payload = {
        'supported': True,
        'answer': 'QuickSort đạt độ phức tạp trung bình $O(n \\log n)$ khi chọn pivot cân bằng.',
        'citation_indexes': [1],
        'refusal_reason': None,
    }
    fake_client = SimpleNamespace(
        models=SimpleNamespace(
            generate_content=lambda **kwargs: SimpleNamespace(text=json.dumps(payload))
        )
    )
    monkeypatch.setattr(study_qa.gemini, 'gemini_client', lambda: fake_client)

    result = study_qa.answer_study_question(
        StudyQaRequest(
            course_id=1,
            question='Cho ví dụ thêm?',
            context_hint='Slide: QuickSort và chia để trị',
            history=[StudyQaHistoryTurn(role='user', content='Độ phức tạp của QuickSort là gì?')],
        )
    )
    assert result['supported'] is True
    assert 'O(n' in result['answer']
    assert len(result['citations']) == 1
    assert result['citations'][0]['vector_id'] == 'v10'
    assert result['follow_up_questions'] == []
    assert 'QuickSort' in captured['query']


def test_study_qa_handles_gemini_unsupported_refusal(monkeypatch):
    monkeypatch.setattr(
        study_qa.retrieval,
        'search_collection',
        lambda req: {
            'matches': [
                {
                    'vector_id': 'v11',
                    'document_id': 4,
                    'document_name': 'dsa.pdf',
                    'source_locator': 'Trang 15',
                    'heading_path': ['Chương 2'],
                    'content': 'Nội dung về MergeSort.',
                    'similarity': 0.72,
                }
            ]
        },
    )
    payload = {
        'supported': False,
        'answer': '',
        'citation_indexes': [],
        'refusal_reason': 'Tài liệu hiện tại chỉ đề cập MergeSort, chưa có phần so sánh với TimSort.',
    }
    fake_client = SimpleNamespace(
        models=SimpleNamespace(
            generate_content=lambda **kwargs: SimpleNamespace(text=json.dumps(payload))
        )
    )
    monkeypatch.setattr(study_qa.gemini, 'gemini_client', lambda: fake_client)

    result = study_qa.answer_study_question(StudyQaRequest(course_id=1, question='So sánh TimSort?'))
    assert result['supported'] is False
    assert 'TimSort' in result['refusal_reason']
    assert result['citations'] == []
