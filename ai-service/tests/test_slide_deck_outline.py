"""Slide decks and documents without headings become one section named after the file."""
from __future__ import annotations

from io import BytesIO

from pypdf import PdfReader, PdfWriter

from app.services import retrieval
from app.generators.document_outline import reliable_root_branches
from rag_pipeline import (
    document_title, extract_document, hierarchical_chunk_text, infer_document_outline, whole_document_section,
)
from tests.test_rag_pipeline import text_pdf


def pdf_with_blank_pages(width: int, height: int, count: int) -> bytes:
    writer = PdfWriter()
    writer.add_page(PdfReader(BytesIO(text_pdf('Noi dung trang dau tien cua bai giang'))).pages[0])
    for _ in range(count):
        writer.add_blank_page(width=width, height=height)
    buffer = BytesIO()
    writer.write(buffer)
    return buffer.getvalue()


def test_landscape_pages_mark_a_slide_deck() -> None:
    # text_pdf pages are 300x144 (landscape).
    assert extract_document(pdf_with_blank_pages(720, 540, 2), 'pdf').metadata['slide_deck'] is True
    assert extract_document(pdf_with_blank_pages(595, 842, 2), 'pdf').metadata['slide_deck'] is False


def test_document_title_comes_from_the_file_name() -> None:
    assert document_title('Lecture_07_-_ISO_9000.pdf') == 'Lecture 07 - ISO 9000'
    assert document_title('giao trinh') == 'giao trinh'


def test_the_whole_document_section_owns_every_chunk() -> None:
    sections = whole_document_section('Lecture 07 - ISO 9000', final_page=2)
    text = (
        '[Page 1]\nMONITOR AND\nISO 9000 is a family of quality management standards used by many organisations.\n\n'
        '[Page 2]\n3. Hiring personnel willing to make a career within\nCertification is granted after an external audit.'
    )

    chunks, stats = hierarchical_chunk_text(text, sections, 'document')

    assert sections[0]['heading_path'] == ['Lecture 07 - ISO 9000'] and sections[0]['page_end'] == 2
    assert chunks and all(chunk['section_key'] == 'section-0001' for chunk in chunks)
    assert all(chunk['heading_path'] == ['Lecture 07 - ISO 9000'] for chunk in chunks)
    # Lines that look like headings on a slide stay in the text instead of opening sections.
    assert 'MONITOR AND' in chunks[0]['content']
    assert stats['own_words']['section-0001'] > 0


def test_documents_are_ordered_by_file_name_with_numbers_as_numbers() -> None:
    items = [
        {'document_name': 'Lecture_10_-_Step_2.pdf', 'document_id': 31},
        {'document_name': 'Lecture_02_-_Value.pdf', 'document_id': 40},
        {'document_name': 'Lecture_9_-_Step_1.pdf', 'document_id': 30},
    ]

    assert [item['document_id'] for item in sorted(items, key=retrieval.document_order)] == [40, 30, 31]


def test_a_lesson_that_continues_the_chapter_numbering_is_a_chapter() -> None:
    text = '\n\n'.join([
        '[Page 1]\nCHƯƠNG 1: NHẬP MÔN KINH TẾ HỌC\nNội dung chương một nói về kinh tế học.',
        '[Page 2]\nCHƯƠNG 2: LÝ THUYẾT CUNG, CẦU\nNội dung chương hai nói về cung và cầu.',
        '[Page 3]\nBÀI 3: THỊ TRƯỜNG ĐỘC QUYỀN HOÀN TOÀN\nNội dung bài ba nói về độc quyền.',
        '[Page 4]\nBÀI 1: Bài tập mở rộng\nMột bài nhỏ nằm trong bài ba.',
    ])

    sections = {section['title']: section for section in infer_document_outline(text, final_page=4)}

    assert sections['BÀI 3: THỊ TRƯỜNG ĐỘC QUYỀN HOÀN TOÀN']['level'] == 1
    assert sections['BÀI 3: THỊ TRƯỜNG ĐỘC QUYỀN HOÀN TOÀN']['parent_key'] is None
    # A lesson number that does not continue the chapters stays below the current chapter.
    assert sections['BÀI 1: Bài tập mở rộng']['level'] == 2
    roots = [{'path': [title]} for title in ('CHƯƠNG 1: NHẬP MÔN', 'CHƯƠNG 2: CUNG, CẦU', 'BÀI 3: ĐỘC QUYỀN', 'CÂU HỎI ÔN TẬP')]
    assert reliable_root_branches(roots) == ['CHƯƠNG 1: NHẬP MÔN', 'CHƯƠNG 2: CUNG, CẦU', 'BÀI 3: ĐỘC QUYỀN']

