"""Session 8b: pages without a text layer are read by OCR; pages with text never reach it."""
from __future__ import annotations

import pytest

from app import config
from app.services import gemini, ocr
from evaluation.ocr_accuracy import error_rates
from rag_pipeline import PipelineError, extract_document
from tests.test_empty_page_report import mixed_pdf


@pytest.fixture()
def engine(monkeypatch, tmp_path):
    """Mock OCR engine: answers per rendered image and records every call that reached 'Gemini'."""
    calls: list[bytes] = []
    monkeypatch.setattr(config, 'HIERARCHICAL_CACHE_PATH', str(tmp_path / 'cache.sqlite3'))

    def read_page_image(image: bytes, mime_type: str, instruction: str) -> str:
        calls.append(image)
        return f'Nội dung đọc bằng OCR, lượt {len(calls)}'

    monkeypatch.setattr(gemini, 'read_page_image', read_page_image)
    return calls


def test_only_pages_without_text_are_read_by_ocr(engine) -> None:
    extracted = extract_document(mixed_pdf('TT_T__T'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5, ocr_engine='mock-engine')

    # Three pages lack text; they render to the same blank image, so one call reads all three.
    assert len(engine) == 1
    assert extracted.metadata['ocr_pages'] == 3
    assert extracted.metadata['ocr_page_numbers'] == [3, 5, 6]
    assert extracted.metadata['ocr_engine'] == 'mock-engine'
    assert extracted.metadata['text_pages'] == 4
    assert extracted.metadata['skipped_pages'] == 0
    # OCR text sits under the page marker of its own page, in page order.
    assert '[Page 3]\nNội dung đọc bằng OCR' in extracted.text
    assert extracted.text.index('[Page 2]') < extracted.text.index('[Page 3]') < extracted.text.index('[Page 4]')


def test_a_retry_reads_the_pages_from_the_cache(engine) -> None:
    first = extract_document(mixed_pdf('T__'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5)
    calls_after_first = len(engine)
    second = extract_document(mixed_pdf('T__'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5)

    assert calls_after_first == 1
    assert len(engine) == calls_after_first
    assert second.text == first.text


def test_a_page_ocr_sees_as_blank_is_not_reported_as_skipped(engine, monkeypatch) -> None:
    monkeypatch.setattr(gemini, 'read_page_image', lambda *args: ocr.BLANK)

    extracted = extract_document(mixed_pdf('T_'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5, ocr_engine='mock-engine')

    assert extracted.metadata['ocr_pages'] == 0
    assert extracted.metadata['ocr_engine'] is None
    assert extracted.metadata['blank_pages'] == 1
    assert extracted.metadata['skipped_pages'] == 0
    assert extracted.metadata['text_pages'] == 1


def test_an_empty_answer_is_asked_again_and_never_cached(engine, monkeypatch) -> None:
    answers = iter(['', 'Trang đọc được ở lần hỏi thứ hai'])
    monkeypatch.setattr(gemini, 'read_page_image', lambda *args: next(answers))
    assert extract_document(mixed_pdf('T_'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5).metadata['ocr_page_numbers'] == [2]

    monkeypatch.setattr(config, 'OCR_PROMPT_VERSION', 'another-cache-key')
    asked: list[int] = []
    monkeypatch.setattr(gemini, 'read_page_image', lambda *args: asked.append(1) or '')
    for _ in range(2):
        assert extract_document(mixed_pdf('T_'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5).metadata['skipped_page_numbers'] == [2]
    assert len(asked) == 6


def test_pages_past_the_cap_are_not_read(engine, monkeypatch) -> None:
    monkeypatch.setattr(config, 'OCR_MAX_PAGES', 1)

    extracted = extract_document(mixed_pdf('_T__'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5)

    assert extracted.metadata['ocr_page_numbers'] == [1]
    assert extracted.metadata['skipped_page_numbers'] == [3, 4]


def test_a_page_with_little_text_takes_the_ocr_text_only_when_it_is_longer(engine, monkeypatch) -> None:
    longer = extract_document(mixed_pdf('T'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=50)
    assert longer.metadata['ocr_page_numbers'] == [1] and 'Nội dung đọc bằng OCR' in longer.text

    monkeypatch.setattr(config, 'OCR_PROMPT_VERSION', 'another-cache-key')
    monkeypatch.setattr(gemini, 'read_page_image', lambda *args: 'x')
    kept = extract_document(mixed_pdf('T'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=50)
    assert kept.metadata['ocr_pages'] == 0 and 'Noi dung trang 1' in kept.text


def test_a_scanned_pdf_is_readable_with_ocr_and_fails_without(engine) -> None:
    assert extract_document(mixed_pdf('__'), 'pdf', ocr=ocr.read_pdf_pages).metadata['ocr_pages'] == 2
    with pytest.raises(PipelineError) as error:
        extract_document(mixed_pdf('__'), 'pdf')
    assert error.value.code == 'NO_EXTRACTABLE_TEXT'


def test_a_rate_limit_becomes_a_retryable_pipeline_error(engine, monkeypatch) -> None:
    def rate_limited(*args):
        raise RuntimeError('429 RESOURCE_EXHAUSTED')

    monkeypatch.setattr(gemini, 'read_page_image', rate_limited)

    with pytest.raises(PipelineError) as error:
        extract_document(mixed_pdf('T_'), 'pdf', ocr=ocr.read_pdf_pages, ocr_min_chars=5)
    assert error.value.code == 'GEMINI_RATE_LIMITED'


def test_error_rates_count_character_and_word_edits() -> None:
    rates = error_rates('Phép biện chứng duy vật', 'Phép biện chưng duy  vật')

    assert rates['cer'] == pytest.approx(1 / 23)
    assert rates['wer'] == pytest.approx(1 / 5)
    assert error_rates('giống nhau', 'giống nhau') == {'cer': 0.0, 'wer': 0.0, 'characters': 10, 'words': 2}
