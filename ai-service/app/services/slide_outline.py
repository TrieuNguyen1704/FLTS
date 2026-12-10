"""Chapters and sections for slide decks without bookmarks (S9).

Slides have no headings in the text, and every deck lays out its titles differently (a numbered
"1. Giới thiệu PHP", one title per slide, cover slides that only name the course). One provider call
groups the slide titles into chapters and sections by start page; everything else stays deterministic.
"""
from __future__ import annotations

import re
from typing import Any

from pydantic import BaseModel, Field

from app import config
from app.services import grounding
from rag_pipeline import PipelineError, _title_key, slide_sections

CHAPTER_LABEL = re.compile(r'^(?:chương|chapter|bài|lecture|phần|part)\s*[\dIVXLC]+\s*[:.\-–]?\s*', re.IGNORECASE)
MAX_CHAPTERS = 30
MAX_SECTIONS_PER_CHAPTER = 12


class SlideSection(BaseModel):
    title: str = Field(min_length=1, max_length=200)
    start_page: int


class SlideChapter(BaseModel):
    title: str = Field(min_length=1, max_length=200)
    start_page: int
    sections: list[SlideSection] = Field(default_factory=list)


class SlideOutlineDraft(BaseModel):
    chapters: list[SlideChapter] = Field(default_factory=list)


def outline_instruction(hints: list[tuple[int, str]]) -> str:
    """Tạo prompt hướng dẫn mô hình nhóm tiêu đề các slide thành cấu trúc chương và mục theo số trang."""
    slides = '\n'.join(f'p{page}: {text}' for page, text in hints)
    return (
        'You build the table of contents of a teaching document made of presentation slides.\n'
        'Below is one line per slide: its page number and its title. For short cover or divider slides '
        'the first lines are joined with " / ". The file may join several lectures, possibly by different authors.\n'
        'Rules:\n'
        '- Return chapters in page order. A chapter is one lecture or one "Chương/Chapter/Bài/Lecture/Part". '
        'A new lecture usually starts at a cover slide that repeats the course, school or lecturer, or at a '
        '"Chương N" slide. A file with one lecture has exactly one chapter.\n'
        f'- Inside each chapter, group consecutive slides into 2 to {MAX_SECTIONS_PER_CHAPTER} sections by topic. '
        'A section starts at the first slide of its topic. Numbered slide titles ("1. ...", "2. ...") and '
        'title-only divider slides usually start sections. A chapter of 8 slides or more has at least 2 sections, '
        'and a section never repeats its chapter title.\n'
        '- Administrative slides (course information, grading, references, contents, questions, "The End") '
        'start no section; they belong to the surrounding one.\n'
        '- Titles: short (at most 10 words), in the language of the slides, using the slides\' own wording. '
        'A chapter title names the lecture topic (for example "PHP cơ bản"), never the school, course name '
        'or lecturer. Repair broken spacing or diacritics in the wording. Do not invent topics.\n'
        '- start_page must be one of the page numbers listed below, and pages must increase.\n\n'
        f'Slides:\n{slides}'
    )


def _normalized(draft: SlideOutlineDraft, pages: list[int]) -> list[dict[str, Any]]:
    """Chuẩn hóa danh sách chương và mục từ bản nháp, đảm bảo số trang tăng dần và nằm trong tài liệu."""
    valid = set(pages)
    chapters: list[dict[str, Any]] = []
    for chapter in sorted(draft.chapters, key=lambda item: item.start_page)[:MAX_CHAPTERS]:
        title = ' '.join(chapter.title.split())[:120]
        if chapter.start_page not in valid or not title:
            continue
        if chapters and chapter.start_page <= chapters[-1]['start_page']:
            continue
        chapters.append({'title': title, 'start_page': chapter.start_page, 'sections': list(chapter.sections)})
    if not chapters:
        return []
    chapters[0]['start_page'] = min(pages)
    for index, chapter in enumerate(chapters):
        end = chapters[index + 1]['start_page'] if index + 1 < len(chapters) else max(pages) + 1
        chapter['pages'] = end - chapter['start_page']
        sections: list[dict[str, Any]] = []
        for section in sorted(chapter['sections'], key=lambda item: item.start_page):
            title = ' '.join(section.title.split())[:120]
            if not title or section.start_page not in valid or not chapter['start_page'] <= section.start_page < end:
                continue
            # "PHP cơ bản" > "Chương 02: PHP cơ bản" is the chapter again, not a section of it.
            if _title_key(CHAPTER_LABEL.sub('', title)) == _title_key(CHAPTER_LABEL.sub('', chapter['title'])):
                continue
            if sections and section.start_page <= sections[-1]['start_page']:
                continue
            sections.append({'title': title, 'start_page': section.start_page})
        chapter['sections'] = sections[:MAX_SECTIONS_PER_CHAPTER]
    if len(chapters) == 1:
        # One lecture: its sections are the outline; the lecture itself would be a lone root.
        sections = chapters[0]['sections']
        if sections:
            sections[0]['start_page'] = min(pages)
        return [{**section, 'sections': []} for section in sections]
    return chapters


def build_slide_outline(hints: list[tuple[int, str]], final_page: int | None) -> list[dict[str, Any]]:
    """Xây dựng dàn ý các mục cho bộ slide từ tiêu đề từng trang, hoặc trả về [] nếu không đủ cấu trúc."""
    if len(hints) < 4:
        return []
    pages = [page for page, _ in hints]

    try:
        payload, _ = grounding.structured_generation_cached(
            outline_instruction(hints), SlideOutlineDraft, 'slide-outline', lambda model: _check(model, pages),
        )
    except PipelineError as error:
        if error.code in {'GEMINI_RATE_LIMITED', 'GEMINI_UNAVAILABLE'}:
            raise
        config.LOGGER.warning('Slide outline rejected (%s), asking again', error.__cause__ or error)
        try:
            # A different instruction is a different cache entry, so the rejected answer is not reused.
            payload, _ = grounding.structured_generation_cached(
                outline_instruction(hints) + RETRY_NOTE, SlideOutlineDraft, 'slide-outline', lambda model: _check(model, pages),
            )
        except PipelineError as retry_error:
            if retry_error.code in {'GEMINI_RATE_LIMITED', 'GEMINI_UNAVAILABLE'}:
                raise
            config.LOGGER.warning('Slide outline rejected again, using one section: %s', retry_error.__cause__ or retry_error)
            return []
    return slide_sections(_normalized(SlideOutlineDraft.model_validate(payload), pages), final_page)


RETRY_NOTE = (
    '\n\nYour previous outline was rejected. Every chapter of 8 slides or more needs at least 2 sections, '
    'and a section title must name a topic inside the chapter, not repeat the chapter title.'
)


def _check(model: BaseModel, pages: list[int]) -> None:
    """Kiểm tra tính hợp lệ của dàn ý slide do mô hình sinh ra (tối thiểu 2 mục và không có chương dài bị thiếu mục)."""
    chapters = _normalized(model, pages)
    if sum(1 + len(chapter['sections']) for chapter in chapters) < 2:
        raise ValueError('the slide outline has fewer than two sections')
    thin = [chapter['title'] for chapter in chapters if chapter.get('pages', 0) >= 8 and len(chapter['sections']) < 2]
    if len(chapters) > 1 and thin:
        raise ValueError(f'chapters without sections: {", ".join(thin[:5])}')
