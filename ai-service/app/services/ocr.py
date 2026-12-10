"""OCR for PDF pages without a text layer (8b): render the page, let the generation model transcribe it.

Only pages pypdf could not read are sent here. Results are cached in ``ai_cache`` by the hash of the
rendered image, so a retried ingestion never pays for the same page twice.
"""
from __future__ import annotations

import hashlib
import json
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timezone
from io import BytesIO

import pypdfium2

from app import config
from app.services import gemini
from app.services.grounding import hierarchical_cache_connection
from rag_pipeline import PipelineError

BLANK = '[BLANK]'
INSTRUCTION = (
    'Chép lại nguyên văn toàn bộ chữ trên ảnh trang tài liệu này theo đúng thứ tự đọc. '
    'Giữ nguyên tiếng Việt có dấu và xuống dòng theo đoạn. Công thức toán viết bằng LaTeX. '
    'Bảng thì chép từng hàng trên một dòng, các ô cách nhau bằng " | ". '
    'Không thêm, không bớt, không sửa, không giải thích, không tóm tắt. '
    f'Nếu trang không có chữ, trả về đúng chuỗi {BLANK}.'
)


def render_pages(content: bytes, page_numbers: list[int]) -> dict[int, bytes]:
    """Kết xuất các trang PDF chỉ định thành ảnh JPEG theo số trang (bắt đầu từ 1) một cách tuần tự."""
    pdf = pypdfium2.PdfDocument(content)
    try:
        images: dict[int, bytes] = {}
        for number in page_numbers:
            buffer = BytesIO()
            pdf[number - 1].render(scale=config.OCR_RENDER_SCALE).to_pil().convert('RGB').save(buffer, format='JPEG', quality=85)
            images[number] = buffer.getvalue()
        return images
    finally:
        pdf.close()


def _cache_key(image: bytes) -> str:
    """Tạo khóa cache SHA-256 duy nhất từ mô hình, phiên bản prompt OCR và nội dung ảnh trang."""
    return hashlib.sha256(json.dumps({
        'model': config.GENERATION_MODEL,
        'prompt_version': config.OCR_PROMPT_VERSION,
        'image': hashlib.sha256(image).hexdigest(),
    }, sort_keys=True).encode('utf-8')).hexdigest()


def read_image(image: bytes) -> str | None:
    """Nhận dạng văn bản từ một ảnh trang bằng Gemini (có cache), trả về chuỗi rỗng nếu trang trắng hoặc None nếu thất bại."""
    key = _cache_key(image)
    with hierarchical_cache_connection() as connection:
        cached = connection.execute('SELECT payload_json FROM generation_cache WHERE cache_key = ?', (key,)).fetchone()
    if cached:
        return json.loads(cached[0])['text']
    try:
        # A page without text is answered with BLANK. An empty answer is a dropped response (Gemini
        # sometimes stops with finish_reason RECITATION on textbook pages), so it is asked again.
        text = ''
        for _ in range(3):
            text = gemini.read_page_image(image, 'image/jpeg', INSTRUCTION).strip()
            if text:
                break
    except PipelineError:
        raise
    except Exception as exc:
        config.LOGGER.exception('Gemini page OCR failed')
        if gemini.is_rate_limited(exc):
            raise PipelineError('GEMINI_RATE_LIMITED', 'Gemini is temporarily rate limited. Pages already read are cached; retry later to continue.', 'extracting', 429) from exc
        if gemini.is_provider_unavailable(exc):
            raise PipelineError('GEMINI_UNAVAILABLE', 'Gemini is temporarily unavailable. Pages already read are cached; retry later to continue.', 'extracting', 503) from exc
        raise PipelineError('OCR_FAILED', 'Gemini could not read a scanned page.', 'extracting', 502) from exc
    if not text:
        # Not cached: the page stays skipped in this run and is tried again when the document is reprocessed.
        config.LOGGER.warning('Gemini returned no text for a scanned page after 3 attempts')
        return None
    if BLANK in text:
        text = ''
    with hierarchical_cache_connection() as connection:
        connection.execute(
            'INSERT OR REPLACE INTO generation_cache(cache_key, payload_json, created_at) VALUES (?, ?, ?)',
            (key, json.dumps({'text': text}, ensure_ascii=False), datetime.now(timezone.utc).isoformat()),
        )
    return text


def read_pdf_pages(content: bytes, page_numbers: list[int]) -> dict[int, str | None]:
    """Chạy OCR song song cho các trang PDF được chọn (giới hạn bởi OCR_MAX_PAGES) và trả về văn bản theo số trang."""
    selected = page_numbers[:max(0, config.OCR_MAX_PAGES)]
    if not selected:
        return {}
    if len(selected) < len(page_numbers):
        config.LOGGER.warning('OCR limited to %s of %s pages without text (OCR_MAX_PAGES)', len(selected), len(page_numbers))
    images = render_pages(content, selected)
    # Identical renders (blank or repeated pages) are read once, not once per worker thread.
    unique = list(dict.fromkeys(images.values()))
    with ThreadPoolExecutor(max_workers=config.OCR_CONCURRENCY) as pool:
        texts = dict(zip(unique, pool.map(read_image, unique)))
    return {number: texts[images[number]] for number in selected}
