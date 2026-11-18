"""S9: text repair and outline for slide decks; textbooks must stay untouched."""
from __future__ import annotations

from app.services import grounding, slide_outline
from rag_pipeline import PipelineError, extract_document, hierarchical_chunk_text
from slide_deck import clean_slide_page, repair_vietnamese, slide_title_hints
from tests.test_slide_deck_outline import pdf_with_blank_pages


def test_shadowed_text_legacy_letters_and_glyph_names_are_cleaned() -> None:
    page = '\n'.join([
        'Đại Học Sư Phạm Tp. Hồ Chí Minh Đại Học Sư Phạm Tp.',
        'Câu lệnh if Câu lệnh if',
        '• •LƯƠNG TRẦN HY HIẾNLƯƠNG TRẦN HY HIẾN',
        '/checkbldLập trình hướng ñối tượng',
        'ðặc điểm AJAX',
        'trình ứng dụng Web bằng PHP/MySQL.',
        'trình ứng dụng Web bằng PHP/MySQL.',
    ])
    assert clean_slide_page(page).split('\n') == [
        'Đại Học Sư Phạm Tp. Hồ Chí Minh',
        'Câu lệnh if',
        '• •LƯƠNG TRẦN HY HIẾN',
        'Lập trình hướng đối tượng',
        'Đặc điểm AJAX',
        'trình ứng dụng Web bằng PHP/MySQL.',
    ]


def test_split_and_glued_syllables_are_repaired_only_in_damaged_documents() -> None:
    damaged = {
        1: 'Gi ới thi ệu PHP (đượ c phát tri ển)',
        2: 'Đề cương môn h ọc: Truy c ập ph ương th ức',
        3: 'Web server nhận vàxửlýdữliệuvàtrảkết quả',
        4: 'Cơchế truyền nhận dữ liệu, Yêucầutrang',
        5: 'Các đố i t ượng nh ập d ữ li ệu',
        6: 'sửdụng giaothức đăngnhập',
    }
    assert repair_vietnamese(damaged) == {
        6: 'sử dụng giao thức đăng nhập',
        1: 'Giới thiệu PHP (được phát triển)',
        2: 'Đề cương môn học: Truy cập phương thức',
        3: 'Web server nhận và xử lý dữ liệu và trả kết quả',
        4: 'Cơ chế truyền nhận dữ liệu, Yêu cầu trang',
        5: 'Các đối tượng nhập dữ liệu',
    }
    # Clean prose, English and code are left exactly as they are.
    clean = {1: 'Có ai cho anh đi ăn ở đây không? Process improvement cycle.', 2: '$str = strtoupper($a);'}
    assert repair_vietnamese(clean) == clean


def test_vni_pages_become_unicode_and_unicode_words_on_them_stay() -> None:
    page = '\n'.join([
        'CHUYEÅN ÑOÄNG CUÛA MAËT TRÔØI',
        'Giảng viên: TS. Nguyễn Nhật Kim Ngân, Văn phòng',
        'Maët trôøi coøn coù chuyeån ñoäng haøng naêm treân thieân caàu töø Taây sang Ñoâng',
    ])
    assert clean_slide_page(page).split('\n') == [
        'CHUYỂN ĐỘNG CỦA MẶT TRỜI',
        'Giảng viên: TS. Nguyễn Nhật Kim Ngân, Văn phòng',
        'Mặt trời còn có chuyển động hàng năm trên thiên cầu từ Tây sang Đông',
    ]
    # Unicode text that happens to use Latin-1 letters ("phòng", "xuân", "Hoàng") is not VNI.
    assert clean_slide_page('Văn phòng khoa, mùa xuân, Hoàng đạo') == 'Văn phòng khoa, mùa xuân, Hoàng đạo'


def test_glued_text_with_labels_and_names_is_cut_where_words_end() -> None:
    pages = {
        1: 'Thiênvănhọclàmộttrongnhữngngànhkhoahọclâuđờinhất',
        2: 'gócphẳngAcósốđobằnggóccầuA, vuônggócvớibánkínhOA',
        3: 'HệđịatâmcủaPtolomy, sốđocủagócởtâmO',
        4: 'Mụctiêumônhọc: cácứngdụngtrongvậtlý',
        5: 'Cáccungvòngtrònlớnđólàa, b, c',
    }
    assert repair_vietnamese(pages) == {
        1: 'Thiên văn học là một trong những ngành khoa học lâu đời nhất',
        2: 'góc phẳng A có số đo bằng góc cầu A, vuông góc với bán kính OA',
        3: 'Hệ địa tâm của Ptolomy, số đo của góc ở tâm O',
        4: 'Mục tiêu môn học: các ứng dụng trong vật lý',
        5: 'Các cung vòng tròn lớn đó là a, b, c',
    }


def test_slide_hints_skip_furniture_numbers_and_code() -> None:
    pages = {
        1: 'THIẾT KẾ VÀ LẬP TRÌNH WEB\n1\nLập Trình Web\nPHP – Cơ Bản\nGV: Trần Đình Nghĩa',
        2: 'THIẾT KẾ VÀ LẬP TRÌNH WEB\n2\n<?php\n• Biến và kiểu dữ liệu\na\nb\nc\nd',
    }
    hints = slide_title_hints(pages, {'thiếtkếvàlậptrìnhweb'}, lambda line: ''.join(ch for ch in line if ch.isalpha()).casefold())
    assert hints == [(1, 'Lập Trình Web / PHP – Cơ Bản / GV: Trần Đình Nghĩa'), (2, 'Biến và kiểu dữ liệu')]


def test_textbooks_do_not_get_slide_processing() -> None:
    portrait = extract_document(pdf_with_blank_pages(595, 842, 2), 'pdf').metadata
    landscape = extract_document(pdf_with_blank_pages(720, 540, 2), 'pdf').metadata
    assert 'slide_titles' not in portrait
    assert landscape['slide_titles'] == [(1, 'Noi dung trang dau tien cua bai giang')]


def _outline(monkeypatch, *answers: list[dict]) -> list[dict]:
    """Each provider call returns the next answer; a rejected one raises like the real cache helper."""
    remaining = list(answers)

    def generated(instruction, schema, stage, validator):
        model = schema.model_validate({'chapters': remaining.pop(0)})
        try:
            validator(model)
        except ValueError as error:
            raise PipelineError('MINDMAP_GENERATION_FAILED', 'invalid', 'generation', 502) from error
        return model.model_dump(), False
    monkeypatch.setattr(grounding, 'structured_generation_cached', generated)
    hints = [(page, f'Slide {page}') for page in range(1, 21)]
    return slide_outline.build_slide_outline(hints, 20)


def test_slide_outline_becomes_chapters_and_sections_by_start_page(monkeypatch) -> None:
    sections = _outline(monkeypatch, [
        {'title': 'PHP cơ bản', 'start_page': 2, 'sections': [
            {'title': 'Biến', 'start_page': 3}, {'title': 'Ngoài chương', 'start_page': 15}, {'title': 'Hàm', 'start_page': 6},
        ]},
        {'title': 'PHP nâng cao', 'start_page': 12, 'sections': [
            {'title': 'Chương 03: PHP nâng cao', 'start_page': 12},
            {'title': 'Session', 'start_page': 13}, {'title': 'Upload', 'start_page': 17},
        ]},
        {'title': 'Trang không tồn tại', 'start_page': 99, 'sections': []},
    ])
    # Out-of-chapter, missing-page and chapter-repeating sections are dropped.
    assert [(item['title'], item['level'], item['page_start'], item['page_end']) for item in sections] == [
        ('PHP cơ bản', 1, 1, 11), ('Biến', 2, 3, 5), ('Hàm', 2, 6, 11),
        ('PHP nâng cao', 1, 12, 20), ('Session', 2, 13, 16), ('Upload', 2, 17, 20),
    ]
    assert sections[1]['parent_key'] == sections[0]['section_key']
    assert {item['detection_source'] for item in sections} == {'slide_outline'}


def test_one_lecture_is_flattened_and_a_useless_outline_falls_back(monkeypatch) -> None:
    # "CMMI Framework" is a topic of the "CMMI" lecture, not a repeat of it.
    sections = _outline(monkeypatch, [{'title': 'CMMI', 'start_page': 1, 'sections': [
        {'title': 'Process Measurement', 'start_page': 4}, {'title': 'CMMI Framework', 'start_page': 10},
    ]}])
    assert [(item['title'], item['level'], item['page_start']) for item in sections] == [
        ('Process Measurement', 1, 1), ('CMMI Framework', 1, 10),
    ]
    # One section only: the caller keeps the single file-named section.
    lone = [{'title': 'CMMI', 'start_page': 1, 'sections': []}]
    assert _outline(monkeypatch, lone, lone) == []


def test_chapters_without_sections_are_asked_again_then_fall_back(monkeypatch) -> None:
    lazy = [
        {'title': 'PHP cơ bản', 'start_page': 1, 'sections': [{'title': 'Chương 02: PHP cơ bản', 'start_page': 2}]},
        {'title': 'PHP nâng cao', 'start_page': 11, 'sections': [{'title': 'PHP nâng cao', 'start_page': 11}]},
    ]
    good = [
        {'title': 'PHP cơ bản', 'start_page': 1, 'sections': [{'title': 'Biến', 'start_page': 2}, {'title': 'Hàm', 'start_page': 6}]},
        {'title': 'PHP nâng cao', 'start_page': 11, 'sections': [{'title': 'Session', 'start_page': 11}, {'title': 'Upload', 'start_page': 15}]},
    ]
    assert [item['title'] for item in _outline(monkeypatch, lazy, good)] == ['PHP cơ bản', 'Biến', 'Hàm', 'PHP nâng cao', 'Session', 'Upload']
    assert _outline(monkeypatch, lazy, lazy) == []


def test_source_markers_are_stripped_from_explanations() -> None:
    assert grounding.strip_evidence_markers('Cookie được gửi ngược lại server [Source 1].') == 'Cookie được gửi ngược lại server.'
    assert grounding.strip_evidence_markers('Định nghĩa [Evidence 2, 3]') == 'Định nghĩa'


def test_slide_outline_sections_own_their_pages_when_chunked() -> None:
    text = '\n\n'.join(f'[Page {page}]\nSlide {page}\n' + ' '.join(['nội dung'] * 60) for page in range(1, 5))
    sections = slide_outline.slide_sections([
        {'title': 'Phần A', 'start_page': 1, 'sections': []},
        {'title': 'Phần B', 'start_page': 3, 'sections': []},
    ], 4)
    chunks, _ = hierarchical_chunk_text(text, sections, 'slide_outline', min_section_words=10)
    owners = {chunk['page_start']: chunk['section_title'] for chunk in chunks}
    assert owners[1] == 'Phần A' and owners[3] == 'Phần B'
