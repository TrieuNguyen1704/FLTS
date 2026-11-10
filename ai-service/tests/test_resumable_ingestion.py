from __future__ import annotations

from types import SimpleNamespace

import pytest

from app import config
from app.services import gemini
from app.services import ingestion
from app.services import vector_store
from rag_pipeline import PipelineError


class MemoryCollection:
    def __init__(self) -> None:
        self.rows: dict[str, dict] = {}

    @staticmethod
    def _matches(metadata: dict, where: dict | None) -> bool:
        if not where:
            return True
        if '$and' in where:
            return all(MemoryCollection._matches(metadata, clause) for clause in where['$and'])
        return all(metadata.get(key) == value for key, value in where.items())

    def get(self, ids=None, where=None, include=None):
        selected_ids = list(self.rows)
        if ids is not None:
            requested = set(ids)
            selected_ids = [value for value in selected_ids if value in requested]
        selected_ids = [value for value in selected_ids if self._matches(self.rows[value]['metadata'], where)]
        return {
            'ids': selected_ids,
            'documents': [self.rows[value]['document'] for value in selected_ids],
            'metadatas': [self.rows[value]['metadata'] for value in selected_ids],
            'embeddings': [self.rows[value]['embedding'] for value in selected_ids],
        }

    def upsert(self, *, ids, documents, embeddings, metadatas):
        for vector_id, document, embedding, metadata in zip(ids, documents, embeddings, metadatas):
            self.rows[vector_id] = {
                'document': document,
                'embedding': embedding,
                'metadata': metadata,
            }

    def delete(self, ids=None, where=None):
        if ids is not None:
            for vector_id in ids:
                self.rows.pop(vector_id, None)
            return
        for vector_id in list(self.rows):
            if self._matches(self.rows[vector_id]['metadata'], where):
                del self.rows[vector_id]


def chunks(count: int) -> list[dict]:
    return [{
        'chunk_index': index,
        'content': f'chunk content {index}',
        'source_locator': f'page {index + 1}',
        'token_estimate': 4,
        'content_hash': f'{index:064x}',
    } for index in range(count)]


def test_failed_embedding_resumes_from_staged_batches_and_keeps_old_active_vectors(monkeypatch) -> None:
    active = MemoryCollection()
    staging = MemoryCollection()
    active.rows['7:old:0'] = {
        'document': 'last known good content',
        'embedding': [1.0] + [0.0] * 767,
        'metadata': {'course_id': '3', 'document_id': '7'},
    }
    source_chunks = chunks(81)
    # Flat mode is the pre-H1 pipeline (chunk_text); it must keep resuming from staged batches.
    monkeypatch.setattr(config, 'CHUNKING_MODE', 'flat')
    monkeypatch.setattr(ingestion, 'extract_document', lambda *_args, **_kwargs: SimpleNamespace(
        text='normalized source', page_count=81, metadata={'parser': 'test'},
    ))
    monkeypatch.setattr(ingestion, 'chunk_text', lambda _text: source_chunks)
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: active)
    monkeypatch.setattr(vector_store, 'chroma_staging_collection', lambda: staging)
    monkeypatch.setattr(config, 'EMBEDDING_BATCH_SIZE', 40)

    first_attempt_calls: list[int] = []

    def fail_second_batch(contents, _task_type):
        first_attempt_calls.append(len(contents))
        if len(first_attempt_calls) == 2:
            raise PipelineError('GEMINI_RATE_LIMITED', 'Rate limited.', 'embedding', 429)
        return [[float(index + 1)] + [0.0] * 767 for index in range(len(contents))]

    monkeypatch.setattr(gemini, 'embed', fail_second_batch)
    with pytest.raises(PipelineError) as error:
        ingestion.process_document_content(b'file', 'source.pdf', '7', '3', '10', 'pdf', 'application/pdf')

    assert error.value.code == 'GEMINI_RATE_LIMITED'
    assert first_attempt_calls == [40, 40]
    assert len(staging.rows) == 40
    assert list(active.rows) == ['7:old:0']

    resumed_calls: list[int] = []

    def resume_embedding(contents, _task_type):
        resumed_calls.append(len(contents))
        return [[float(index + 1)] + [0.0] * 767 for index in range(len(contents))]

    monkeypatch.setattr(gemini, 'embed', resume_embedding)
    result = ingestion.process_document_content(b'file', 'source.pdf', '7', '3', '11', 'pdf', 'application/pdf')

    assert resumed_calls == [40, 1]
    assert result['ingestion']['reused_chunks'] == 40
    assert result['ingestion']['embedded_chunks'] == 41
    assert len([value for value in active.rows if value.startswith('7:11:')]) == 81
    assert '7:old:0' in active.rows

    finalized = ingestion.finalize_document_ingestion(7, 11, result['ingestion']['checkpoint_id'])
    assert finalized['retired_vector_count'] == 1
    assert '7:old:0' not in active.rows
    assert len(staging.rows) == 0


def test_document_cleanup_removes_active_and_staging_vectors(monkeypatch) -> None:
    active = MemoryCollection()
    staging = MemoryCollection()
    for collection, vector_id in [(active, '8:1:0'), (staging, 'stage:8:key:0')]:
        collection.rows[vector_id] = {
            'document': 'content', 'embedding': [0.0] * 768,
            'metadata': {'course_id': '4', 'document_id': '8'},
        }
    monkeypatch.setattr(vector_store, 'chroma_collection', lambda: active)
    monkeypatch.setattr(vector_store, 'chroma_staging_collection', lambda: staging)

    assert vector_store.delete_document_vectors(8)['deleted'] is True
    assert active.rows == {}
    assert staging.rows == {}
