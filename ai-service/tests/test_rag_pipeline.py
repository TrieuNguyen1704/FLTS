from io import BytesIO

from docx import Document

from rag_pipeline import PipelineError, attach_document_sections, chunk_text, clean_text, extract_document


def text_pdf(value: str) -> bytes:
    stream = f'BT /F1 18 Tf 72 72 Td ({value}) Tj ET'
    objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
        f'<< /Length {len(stream)} >>\nstream\n{stream}\nendstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ]
    data = b'%PDF-1.4\n'
    offsets = [0]
    for index, body in enumerate(objects, start=1):
        offsets.append(len(data))
        data += f'{index} 0 obj\n{body}\nendobj\n'.encode()
    xref = len(data)
    data += f'xref\n0 {len(objects) + 1}\n0000000000 65535 f \n'.encode()
    data += b''.join(f'{offset:010d} 00000 n \n'.encode() for offset in offsets[1:])
    return data + f'trailer\n<< /Size {len(objects) + 1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF'.encode()


def test_clean_text_normalizes_whitespace() -> None:
    assert clean_text('  Xin\tchào\r\n\n\nFLTS  ') == 'Xin chào\n\nFLTS'


def test_clean_text_redacts_email_addresses_from_retrieval_context() -> None:
    assert clean_text('Liên hệ lecturer@flts.test để biết thêm.') == 'Liên hệ [redacted-email] để biết thêm.'


def test_clean_text_normalizes_legacy_symbol_font_encodings() -> None:
    raw = '|A È B| = |A| + |B| - |A Ç B| với x Î A và y Ï B và A Ì B và C Í D'
    assert clean_text(raw) == '|A ∪ B| = |A| + |B| - |A ∩ B| với x ∈ A và y ∉ B và A ⊂ B và C ⊆ D'
    # Vietnamese capitals are never symbols: only a character standing alone between spaces is.
    for vietnamese in ('CẤU HÌNH TỔ HỢP', 'CHI PHÍ -LỢI NHUẬN', 'Nhiều Ít Duy nhất', 'GIÁO TRÌNH', 'TÍN CHỈ'):
        assert clean_text(vietnamese) == vietnamese


def test_chunk_text_is_deterministic_and_keeps_overlap() -> None:
    text = '\n\n'.join([' '.join(f'word{index}_{item}' for item in range(90)) for index in range(4)])
    chunks = chunk_text(text, target_words=120, overlap_words=10)
    assert len(chunks) == 4
    assert chunks[0]['chunk_index'] == 0
    assert chunks[0]['content_hash']
    assert 'word0_89' in chunks[1]['content']


def test_chunk_locator_survives_overlap_prefix() -> None:
    chunks = chunk_text('Dòng mở đầu.\n\n[Page 5]\nNội dung thuộc trang năm.', target_words=50, overlap_words=5)
    assert chunks[0]['source_locator'] == 'page 5'


def test_chunk_text_preserves_sentence_and_section_metadata() -> None:
    chunks = chunk_text(
        '[Page 8]\nCHAPTER 2 VECTOR SPACES\nA vector space has addition. It also has scalar multiplication.',
        target_words=20,
        overlap_words=0,
    )
    assert len(chunks) == 1
    assert chunks[0]['source_start'] == 'page 8'
    assert chunks[0]['page_start'] == 8
    assert chunks[0]['section_title'] == 'CHAPTER 2 VECTOR SPACES'
    assert chunks[0]['heading_path'] == ['CHAPTER 2 VECTOR SPACES']
    assert chunks[0]['chunking_strategy'] == 'sentence-structure-v2'


def test_legacy_doc_uses_the_selected_parser(monkeypatch) -> None:
    class Result:
        returncode = 0
        stdout = 'Legacy FLTS document'

    monkeypatch.setattr('rag_pipeline.subprocess.run', lambda *args, **kwargs: Result())
    result = extract_document(b'binary-doc', 'doc')
    assert result.text == 'Legacy FLTS document'
    assert result.metadata['parser'] == 'antiword'


def test_legacy_doc_error_is_reported_honestly(monkeypatch) -> None:
    class Result:
        returncode = 1
        stdout = ''

    monkeypatch.setattr('rag_pipeline.subprocess.run', lambda *args, **kwargs: Result())
    try:
        extract_document(b'not a real word document', 'doc')
    except PipelineError as error:
        assert error.code == 'DOC_EXTRACTION_FAILED'
    else:
        raise AssertionError('Legacy DOC must not be presented as successfully extracted.')


def test_extracts_text_based_pdf_with_page_metadata() -> None:
    result = extract_document(text_pdf('Hello FLTS'), 'pdf')
    assert result.page_count == 1
    assert result.metadata['parser'] == 'pypdf'
    assert 'Hello FLTS' in result.text


def test_extract_document_supports_max_pages() -> None:
    result = extract_document(text_pdf('Hello Page 1'), 'pdf', max_pages=1)
    assert result.page_count == 1
    assert result.metadata['extracted_pages'] == 1
    assert 'Hello Page 1' in result.text


def test_empty_pdf_and_corrupt_pdf_fail_without_false_text() -> None:
    for content in (text_pdf(''), b'not a pdf'):
        try:
            extract_document(content, 'pdf')
        except PipelineError as error:
            assert error.code in {'NO_EXTRACTABLE_TEXT', 'PDF_EXTRACTION_FAILED'}
        else:
            raise AssertionError('An empty or corrupt PDF must not be accepted.')


def test_extracts_docx_paragraphs_and_tables() -> None:
    document = Document()
    document.add_paragraph('FLTS document paragraph')
    table = document.add_table(rows=1, cols=2)
    table.cell(0, 0).text = 'Topic'
    table.cell(0, 1).text = 'RAG'
    buffer = BytesIO()
    document.save(buffer)

    result = extract_document(buffer.getvalue(), 'docx')
    assert 'FLTS document paragraph' in result.text
    assert 'Topic | RAG' in result.text
    assert '[Paragraph 1]' in result.text
    assert result.metadata['table_count'] == 1


def test_docx_heading_styles_create_a_canonical_outline_and_chunk_links() -> None:
    document = Document()
    document.add_heading('Chương 1: Nền tảng', level=1)
    document.add_paragraph('Nội dung khái quát của chương thứ nhất.')
    document.add_heading('1.1 Khái niệm', level=2)
    document.add_paragraph('Khái niệm được giải thích đầy đủ trong phần này.')
    document.add_heading('Chương 2: Ứng dụng', level=1)
    document.add_paragraph('Nội dung ứng dụng của chương thứ hai.')
    buffer = BytesIO()
    document.save(buffer)

    extracted = extract_document(buffer.getvalue(), 'docx')
    outline = extracted.metadata['outline']
    chunks = attach_document_sections(chunk_text(extracted.text, target_words=12, overlap_words=0), outline)

    assert extracted.metadata['structure_source'] == 'docx_style'
    assert [section['title'] for section in outline] == [
        'Chương 1: Nền tảng', '1.1 Khái niệm', 'Chương 2: Ứng dụng',
    ]
    assert outline[1]['parent_key'] == outline[0]['section_key']
    assert any(chunk['section_key'] == outline[1]['section_key'] for chunk in chunks)
    assert all(chunk['chunking_strategy'] == 'sentence-outline-v3' for chunk in chunks if chunk['section_key'])


def test_inferred_outline_preserves_numbered_heading_hierarchy() -> None:
    extracted_text = (
        '[Page 1]\nCHƯƠNG 1 CƠ SỞ LÝ LUẬN\nNội dung mở đầu.\n\n'
        '[Page 2]\n1.1 Khái niệm nền tảng\nNội dung khái niệm.\n\n'
        '[Page 3]\nCHƯƠNG 2 VẬN DỤNG\nNội dung vận dụng.'
    )
    from rag_pipeline import infer_document_outline

    outline = infer_document_outline(extracted_text, final_page=3)

    assert [section['level'] for section in outline] == [1, 2, 1]
    assert outline[1]['parent_key'] == outline[0]['section_key']
    assert outline[0]['page_end'] == 2
    assert outline[2]['page_end'] == 3


def test_vietnamese_prose_and_math_lines_are_not_headings() -> None:
    from rag_pipeline import _looks_like_heading

    # Real lines from a discrete mathematics textbook that were promoted to chapters or sections.
    for line in [
        'phần tử của A đều thuộc B, ký hiệu A ⊂ B.',          # "phần tử" (element) is not "Phần" (part)
        'phần trăm thay đổi lượng cầu với phần trăm thay đổi giá',
        'chương trình, biện pháp và chiến lược hoạt động',
        '0 1', '1 0 0', '576.048.1185.437.9 =10 đối tượng',  # truth-table rows and numbers
        'A ∪ B = B ∪ A', '5 ==−=A',                          # formulas
        'm phần tử bằng 1', 'c là hằng số',                  # lowercase variables are not Roman numerals
        '3. Trong tổng số 2504 sinh viên của một khoa công nghệ thông tin, có 1876 sinh viên',
        '1. Cho p và q là hai mệnh đề:',
        'Bài 1: Vẽ đồ thị được cho bởi ma trận trọng số sau:',
        'MỤC LỤC',
    ]:
        assert not _looks_like_heading(line), line

    for line in [
        'CHƯƠNG 1: CÁC KIẾN THỨC CƠ SỞ', 'Chương II', 'Phần 2 Ứng dụng', 'Chương nhập môn',
        '1.1. LOGIC MỆNH ĐỀ', '2.4.3.1. Mô hình hóa bằng hệ thức truy hồi', '1. Phép phủ định',
        'IV. Kết luận', 'Bài 1. Duyệt đồ thị vô hướng theo chiều sâu', 'BÀI TẬP THỰC HÀNH',
    ]:
        assert _looks_like_heading(line), line


def test_inferred_outline_ignores_running_footers_and_follows_body_after_table_of_contents() -> None:
    from rag_pipeline import infer_document_outline

    pages = [
        '[Page 1]\nMAI THỊ THANH TRÚC 1\nMỤC LỤC\nCHƯƠNG 1: CƠ SỞ ........ 2\nCHƯƠNG 2: TỔ HỢP ........ 3',
        '[Page 2]\nMAI THỊ THANH TRÚC 2\nCHƯƠNG 1: CƠ SỞ\n1. Phép phủ định\nNội dung phép phủ định.',
        '[Page 3]\nMAI THỊ THANH TRÚC 3\nCHƯƠNG 2: TỔ HỢP\n1. Hoán vị\nNội dung hoán vị.',
        '[Page 4]\nMAI THỊ THANH TRÚC 4\nNội dung tiếp theo của chương hai.',
    ]
    chunks_text = '\n\n'.join(pages)
    outline = infer_document_outline(chunks_text, final_page=4)
    by_title = {section['title']: section for section in outline}

    assert not any('THANH TRÚC' in title or title == 'MỤC LỤC' for title in by_title)
    assert [section['title'] for section in outline if section['level'] == 1] == ['CHƯƠNG 1: CƠ SỞ', 'CHƯƠNG 2: TỔ HỢP']
    # The body headings nest under the chapter they appear in, not the last chapter listed in the TOC.
    assert by_title['1. Phép phủ định']['parent_key'] == by_title['CHƯƠNG 1: CƠ SỞ']['section_key']
    assert by_title['1. Hoán vị']['parent_key'] == by_title['CHƯƠNG 2: TỔ HỢP']['section_key']
    assert by_title['CHƯƠNG 1: CƠ SỞ']['page_start'] == 2

    chunks = chunk_text(chunks_text, target_words=200, overlap_words=0)
    assert not any('THANH TRÚC' in chunk['content'] for chunk in chunks)


def test_skipped_heading_level_still_attaches_to_nearest_parent() -> None:
    from rag_pipeline import infer_document_outline

    outline = infer_document_outline('[Page 1]\nCHƯƠNG 4 ĐẠI SỐ BOOLE\n4.4.2.2. Phương pháp Quine McCluskey\nNội dung.')
    assert outline[1]['parent_key'] == outline[0]['section_key']
