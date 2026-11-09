from __future__ import annotations

from fastapi.testclient import TestClient

import main
from app.services import retrieval, topic_guard


def retrieval_matches() -> dict:
    return {
        'query': 'vector space',
        'embedding_model': 'gemini-embedding-2',
        'collection': 'flts_document_chunks',
        'matches': [
            {
                'vector_id': '7:1:0',
                'content': 'A vector space is a set equipped with vector addition and scalar multiplication.',
                'score': 0.82,
                'document_id': 7,
                'document_name': 'linear-algebra.pdf',
                'source_locator': 'Page 3',
            },
            {
                'vector_id': '7:1:1',
                'content': 'The vector space axioms describe closure, identity, inverses, and distributivity.',
                'score': 0.73,
                'document_id': 7,
                'document_name': 'linear-algebra.pdf',
                'source_locator': 'Page 4',
            },
            {
                'vector_id': '7:1:2',
                'content': 'A worked example checks whether a subset is a subspace.',
                'score': 0.58,
                'document_id': 7,
                'document_name': 'linear-algebra.pdf',
                'source_locator': 'Page 5',
            },
        ],
    }


def test_source_preview_limits_pages_and_returns_deterministic_assessment(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    monkeypatch.setattr(retrieval, 'search_collection', lambda request: retrieval_matches())
    monkeypatch.setattr(topic_guard, 'judge_topic', lambda *_args, **_kwargs: topic_guard.TopicJudgement(
        topic_supported='full', reason='Tài liệu trình bày trực tiếp về không gian vector.',
    ))

    response = TestClient(main.app).post(
        '/internal/v1/retrieval/source-preview',
        headers={'Authorization': 'Bearer test-token'},
        json={
            'course_id': 4,
            'topic': 'vector space',
            'learning_object_type': 'flashcard',
            'requested_count': 5,
            'document_ids': [7],
            'top_k': 8,
            'max_pages': 2,
        },
    )

    assert response.status_code == 200, response.text
    payload = response.json()
    assert payload['assessment'] == 'sufficient'
    assert payload['suggested_max_output'] == 5
    assert payload['match_count'] == 2
    assert payload['document_count'] == 1
    assert payload['source_locator_count'] == 2
    assert payload['matches'][0]['relevance'] == 'high'
    assert payload['matches'][0]['excerpt'].startswith('A vector space')
    assert payload['retrieval']['max_pages'] == 2


def test_source_preview_marks_unrelated_results_insufficient(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    result = retrieval_matches()
    result['matches'] = [{**result['matches'][0], 'score': 0.31}]
    monkeypatch.setattr(retrieval, 'search_collection', lambda request: result)

    response = TestClient(main.app).post(
        '/internal/v1/retrieval/source-preview',
        headers={'Authorization': 'Bearer test-token'},
        json={
            'course_id': 4,
            'topic': 'unrelated topic',
            'learning_object_type': 'quiz',
            'requested_count': 5,
            'top_k': 5,
        },
    )

    assert response.status_code == 200
    assert response.json()['assessment'] == 'insufficient'
    assert response.json()['suggested_max_output'] == 0


def test_source_preview_requires_internal_token_and_valid_parameters(monkeypatch) -> None:
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    client = TestClient(main.app)
    unauthorized = client.post('/internal/v1/retrieval/source-preview', json={})
    assert unauthorized.status_code == 401

    invalid = client.post(
        '/internal/v1/retrieval/source-preview',
        headers={'Authorization': 'Bearer test-token'},
        json={
            'course_id': 4,
            'topic': 'x',
            'learning_object_type': 'unknown',
            'requested_count': 40,
            'top_k': 30,
        },
    )
    assert invalid.status_code == 422
