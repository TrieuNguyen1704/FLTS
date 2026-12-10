"""ChromaDB collections, chunk metadata mapping and vector cleanup."""
from __future__ import annotations

import json
import os
import re
from typing import Any

import chromadb

from app import config
from rag_pipeline import PipelineError


def chroma_collection():
    """Kết nối và trả về collection ChromaDB chính dùng cho tìm kiếm vector."""
    try:
        client = chromadb.HttpClient(host=os.getenv('CHROMA_HOST', 'chroma'), port=int(os.getenv('CHROMA_PORT', '8000')))
        return client.get_or_create_collection(name=config.COLLECTION_NAME, metadata={'hnsw:space': 'cosine'})
    except Exception as exc:
        raise PipelineError('VECTOR_STORE_UNAVAILABLE', 'ChromaDB is not available.', 'vectorizing', 503) from exc


def chroma_staging_collection():
    """Kết nối collection tạm của ChromaDB để cách ly các lô embedding chưa hoàn tất khỏi truy vấn."""
    try:
        client = chromadb.HttpClient(host=os.getenv('CHROMA_HOST', 'chroma'), port=int(os.getenv('CHROMA_PORT', '8000')))
        return client.get_or_create_collection(name=config.STAGING_COLLECTION_NAME, metadata={'hnsw:space': 'cosine'})
    except Exception as exc:
        raise PipelineError('VECTOR_STORE_UNAVAILABLE', 'ChromaDB staging is not available.', 'vectorizing', 503) from exc


def redact_sensitive_text(value: str) -> str:
    """Che địa chỉ email nhạy cảm trong chuỗi văn bản trước khi trả về."""
    return re.sub(r'(?i)\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b', '[redacted-email]', value)


def chunk_metadata(chunk: dict[str, Any], *, course_id: str, document_id: str, filename: str,
                   mime_type: str, processing_run_id: str = '', checkpoint_id: str = '') -> dict[str, Any]:
    """Tuần tự hóa metadata cấu trúc của chunk thành các giá trị vô hướng hợp lệ để lưu vào ChromaDB."""
    metadata = {
        'course_id': str(course_id),
        'document_id': str(document_id),
        'document_name': filename,
        'source_locator': chunk.get('source_locator') or '',
        'source_start': chunk.get('source_start') or '',
        'source_end': chunk.get('source_end') or '',
        'page_start': int(chunk.get('page_start') or -1),
        'page_end': int(chunk.get('page_end') or -1),
        'section_title': chunk.get('section_title') or '',
        'section_key': chunk.get('section_key') or '',
        'heading_path': json.dumps(chunk.get('heading_path') or [], ensure_ascii=False),
        'chunking_strategy': chunk.get('chunking_strategy') or 'paragraph-window-v1',
        'content_hash': chunk.get('content_hash') or '',
        'chunk_index': int(chunk['chunk_index']),
        'mime_type': mime_type,
        'processing_run_id': str(processing_run_id),
        'checkpoint_id': checkpoint_id,
    }
    if chunk.get('node_type'):
        metadata.update({
            'node_type': str(chunk['node_type']),
            'section_order': int(chunk.get('section_order') if chunk.get('section_order') is not None else -1),
            'section_level': int(chunk.get('section_level') or 0),
            'parent_section_key': chunk.get('parent_section_key') or '',
            'body_start': int(chunk.get('body_start') or 0),
            'overlap_chars': int(chunk.get('overlap_chars') or 0),
        })
        if chunk.get('key_points') is not None:
            metadata['key_points'] = json.dumps(chunk['key_points'], ensure_ascii=False)
    return metadata


def match_from_chroma(vector_id: str, content: str, metadata: dict[str, Any], score: float) -> dict[str, Any]:
    """Chuyển đổi bản ghi kết quả từ ChromaDB thành định dạng chunk chuẩn hóa kèm thông tin trang và mục."""
    page_start = int(metadata.get('page_start') or -1)
    page_end = int(metadata.get('page_end') or -1)
    locator = metadata.get('source_locator') or None
    # Chunks ingested before structure-v2 do not have page metadata. Their extracted
    # text still contains page markers, so keep citations useful without reprocessing
    # or mutating the existing vector collection.
    if not locator:
        page_markers = [int(value) for value in re.findall(r'\[Page\s+(\d+)\]', content, flags=re.IGNORECASE)]
        if page_markers:
            page_start = page_markers[0]
            page_end = page_markers[-1]
            locator = f'page {page_start}' if page_start == page_end else f'pages {page_start}-{page_end}'
    try:
        heading_path = json.loads(metadata.get('heading_path') or '[]')
    except (TypeError, ValueError, json.JSONDecodeError):
        heading_path = []
    hierarchical: dict[str, Any] = {}
    if metadata.get('node_type'):
        hierarchical = {
            'node_type': metadata['node_type'],
            'section_order': int(metadata.get('section_order', -1)),
            'section_level': int(metadata.get('section_level', 0)),
            'parent_section_key': metadata.get('parent_section_key') or None,
            'body_start': int(metadata.get('body_start', 0)),
            'overlap_chars': int(metadata.get('overlap_chars', 0)),
        }
        if metadata.get('key_points'):
            try:
                hierarchical['key_points'] = json.loads(metadata['key_points'])
            except (TypeError, ValueError, json.JSONDecodeError):
                hierarchical['key_points'] = []
    return {
        **hierarchical,
        'vector_id': vector_id,
        'content': redact_sensitive_text(content),
        'score': round(score, 4),
        'document_id': int(metadata['document_id']),
        'document_name': metadata.get('document_name') or 'document',
        'source_locator': locator,
        'source_start': metadata.get('source_start') or locator,
        'source_end': metadata.get('source_end') or locator,
        'page_start': None if page_start < 0 else page_start,
        'page_end': None if page_end < 0 else page_end,
        'section_title': metadata.get('section_title') or None,
        'section_key': metadata.get('section_key') or None,
        'heading_path': heading_path if isinstance(heading_path, list) else [],
        'chunk_index': int(metadata.get('chunk_index', str(vector_id).rsplit(':', 1)[-1])),
        'processing_run_id': str(metadata.get('processing_run_id') or ''),
    }


def delete_document_vectors(document_id: int) -> dict[str, Any]:
    """Xóa toàn bộ vector của một tài liệu khỏi cả collection chính và collection tạm."""
    try:
        chroma_collection().delete(where={'document_id': str(document_id)})
        chroma_staging_collection().delete(where={'document_id': str(document_id)})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the document vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'document_id': document_id}


def delete_course_vectors(course_id: int) -> dict[str, Any]:
    """Xóa toàn bộ vector thuộc một khóa học khỏi cả collection chính và collection tạm."""
    try:
        chroma_collection().delete(where={'course_id': str(course_id)})
        chroma_staging_collection().delete(where={'course_id': str(course_id)})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the course vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'course_id': course_id}


def delete_processing_run_vectors(document_id: int, processing_run_id: int) -> dict[str, Any]:
    """Xóa vector của một lượt xử lý thất bại để hoàn tác mà không ảnh hưởng dữ liệu của lượt hợp lệ trước đó."""
    try:
        chroma_collection().delete(where={'$and': [
            {'document_id': str(document_id)},
            {'processing_run_id': str(processing_run_id)},
        ]})
    except PipelineError:
        raise
    except Exception as exc:
        raise PipelineError('VECTOR_DELETE_FAILED', 'ChromaDB could not remove the processing-run vectors.', 'cleanup', 503) from exc
    return {'deleted': True, 'document_id': document_id, 'processing_run_id': processing_run_id}
