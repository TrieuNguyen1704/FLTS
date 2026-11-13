"""Session 8a: pages without a text layer are counted and reported instead of skipped silently."""
from __future__ import annotations

from io import BytesIO

import pytest
from pypdf import PdfReader, PdfWriter

from rag_pipeline import PipelineError, extract_document
from tests.test_rag_pipeline import text_pdf


def mixed_pdf(layout: str) -> bytes:
    """Build a PDF from a layout string: 'T' = page with text, '_' = page with no text layer."""
    writer = PdfWriter()
    for index, kind in enumerate(layout, start=1):
        if kind == 'T':
            writer.add_page(PdfReader(BytesIO(text_pdf(f'Noi dung trang {index}'))).pages[0])
        else:
            writer.add_blank_page(width=300, height=144)
    buffer = BytesIO()
    writer.write(buffer)
    return buffer.getvalue()


def test_mixed_pdf_reports_text_and_skipped_pages() -> None:
    extracted = extract_document(mixed_pdf('TT_T__T'), 'pdf')

    assert extracted.metadata['total_pages'] == 7
    assert extracted.metadata['extracted_pages'] == 7
    assert extracted.metadata['text_pages'] == 4
    assert extracted.metadata['skipped_pages'] == 3
    assert extracted.metadata['skipped_page_numbers'] == [3, 5, 6]
    # Existing fields are unchanged and the skipped pages contribute no text.
    assert extracted.page_count == 7
    assert '[Page 3]' not in extracted.text and '[Page 4]' in extracted.text


def test_counts_follow_the_max_pages_limit() -> None:
    extracted = extract_document(mixed_pdf('T_T__'), 'pdf', max_pages=3)

    assert extracted.metadata['extracted_pages'] == 3
    assert extracted.metadata['total_pages'] == 5
    assert extracted.metadata['text_pages'] == 2
    assert extracted.metadata['skipped_page_numbers'] == [2]


def test_a_fully_textual_pdf_reports_no_skipped_pages() -> None:
    extracted = extract_document(mixed_pdf('TTT'), 'pdf')

    assert extracted.metadata['text_pages'] == 3
    assert extracted.metadata['skipped_pages'] == 0
    assert extracted.metadata['skipped_page_numbers'] == []


def test_a_pdf_without_any_text_still_fails_with_no_extractable_text() -> None:
    with pytest.raises(PipelineError) as error:
        extract_document(mixed_pdf('___'), 'pdf')

    assert error.value.code == 'NO_EXTRACTABLE_TEXT'
