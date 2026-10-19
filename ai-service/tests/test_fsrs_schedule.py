from datetime import datetime, timezone

from fastapi.testclient import TestClient

import main


def test_fsrs_schedule_requires_internal_token(monkeypatch):
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    response = TestClient(main.APP).post('/internal/v1/fsrs/schedule', json={
        'rating': 3,
        'reviewed_at': '2026-10-17T10:00:00Z',
    })
    assert response.status_code == 401


def test_fsrs_schedule_returns_serializable_next_state(monkeypatch):
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    client = TestClient(main.APP)
    response = client.post('/internal/v1/fsrs/schedule', headers={'Authorization': 'Bearer test-token'}, json={
        'rating': 3,
        'reviewed_at': datetime(2026, 10, 17, 10, 0, tzinfo=timezone.utc).isoformat(),
        'desired_retention': 0.9,
    })
    assert response.status_code == 200
    payload = response.json()
    assert payload['state'] in {'learning', 'review', 'relearning'}
    assert payload['interval_seconds'] > 0
    assert payload['card']['due'] == payload['due_at']


def test_fsrs_schedule_rejects_invalid_rating(monkeypatch):
    monkeypatch.setenv('AI_SERVICE_TOKEN', 'test-token')
    response = TestClient(main.APP).post('/internal/v1/fsrs/schedule', headers={'Authorization': 'Bearer test-token'}, json={
        'rating': 5,
        'reviewed_at': '2026-10-17T10:00:00Z',
    })
    assert response.status_code == 422
