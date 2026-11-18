"""Small, testable primitives for the Sprint 2 document-processing vertical slice."""

from __future__ import annotations

import hashlib
import re
import subprocess
import tempfile
import unicodedata
from dataclasses import dataclass
from io import BytesIO
from typing import Any, Callable

from docx import Document as DocxDocument
from pypdf import PdfReader

from slide_deck import clean_slide_page, repair_vietnamese, slide_title_hints


class PipelineError(Exception):
    def __init__(self, code: str, message: str, stage: str, status_code: int = 422):
        super().__init__(message)
        self.code = code
        self.stage = stage
        self.status_code = status_code


@dataclass
class ExtractedDocument:
    text: str
    page_count: int | None
    metadata: dict[str, Any]


def _normalized_heading(value: str) -> str:
    value = unicodedata.normalize('NFKC', value)
    # Table-of-contents leaders ("Title ........ 12" or a wrapped "Title .......").
    value = re.sub(r'(?:\s*[.…]){2,}\s*\d*\s*$', '', value)
    return re.sub(r'\s+', ' ', value).strip(' .\t')


def _section_key(order_index: int) -> str:
    return f'section-{order_index:04d}'


def _complete_section_paths(sections: list[dict[str, Any]], final_page: int | None = None) -> list[dict[str, Any]]:
    """Resolve parent paths and source ranges without asking the LLM to invent document structure."""
    by_key = {section['section_key']: section for section in sections}
    for section in sections:
        path: list[str] = []
        cursor: dict[str, Any] | None = section
        while cursor:
            path.insert(0, cursor['title'])
            cursor = by_key.get(cursor.get('parent_key'))
        section['heading_path'] = path

    for index, section in enumerate(sections):
        if section.get('page_start') is None:
            section['page_end'] = None
            continue
        next_boundary = next((
            candidate.get('page_start')
            for candidate in sections[index + 1:]
            if candidate.get('page_start') is not None and candidate['level'] <= section['level']
        ), None)
        section['page_end'] = max(section['page_start'], next_boundary - 1) if next_boundary else final_page
    return sections


def document_title(filename: str) -> str:
    """'Lecture_07_-_ISO_9000.pdf' -> 'Lecture 07 - ISO 9000'."""
    stem = filename.rsplit('.', 1)[0] if '.' in filename else filename
    return ' '.join(stem.replace('_', ' ').split()) or filename


def whole_document_section(title: str, final_page: int | None = None) -> list[dict[str, Any]]:
    """One section spanning the whole document, for files without usable headings (slide decks).

    Without a section a document gets no section summary and so contributes nothing to
    whole-document learning objects; with this one it becomes a branch named after the file.
    """
    return _complete_section_paths([{
        'section_key': _section_key(1), 'parent_key': None, 'level': 1, 'order_index': 1, 'title': title,
        'source_locator': 'page 1' if final_page else None, 'page_start': 1 if final_page else None,
        'detection_source': 'document', 'confidence': 1.0,
    }], final_page)


def slide_sections(chapters: list[dict[str, Any]], final_page: int | None) -> list[dict[str, Any]]:
    """Sections from a slide outline: chapters at level 1, their sections at level 2, by start page."""
    sections: list[dict[str, Any]] = []
    for chapter in chapters:
        parent = _section_key(len(sections) + 1)
        for level, item, parent_key in [(1, chapter, None), *((2, section, parent) for section in chapter['sections'])]:
            sections.append({
                'section_key': _section_key(len(sections) + 1), 'parent_key': parent_key, 'level': level,
                'order_index': len(sections) + 1, 'title': item['title'],
                'source_locator': f'page {item["start_page"]}', 'page_start': item['start_page'],
                'detection_source': 'slide_outline', 'confidence': 0.8,
            })
    return _complete_section_paths(sections, final_page)


def _title_key(value: str) -> str:
    """Identity of a heading regardless of spacing; PDF extraction often splits words ("KHÁI NIỆ M")."""
    return re.sub(r'[\W_]+', '', unicodedata.normalize('NFKC', value), flags=re.UNICODE).casefold()


BOOKMARK_CITATION = re.compile(r'https?://|www\.|^xem\s*:', re.IGNORECASE)
BARE_CHAPTER_LABEL = re.compile(r'^(?i:chương|chapter|phần|part)\s+(?:\d{1,3}|[IVXLCDM]{1,7})\s*[.:]?$')
# Bookmark quality thresholds (see assess_pdf_bookmarks). A real textbook outline has a bookmark every
# few pages; 7 bookmarks for 116 pages (16.6 pages each) is a hand-made link list, not a hierarchy.
BOOKMARK_MAX_PAGES_PER_ENTRY = 12.0
BOOKMARK_MAX_SENTENCE_SHARE = 0.5
BOOKMARK_MIN_COVERAGE = 0.6
BOOKMARK_MAX_BROKEN_TARGET_SHARE = 0.2


def bookmark_title_issue(title: str) -> str | None:
    """Why a bookmark title is not a heading, or None when it looks like one.

    Numbered or upper-case titles are real headings even when long ("3. Vai trò của triết học … ở Việt
    Nam"); the length and colon rules therefore apply only to unnumbered mixed-case titles.
    """
    if BOOKMARK_CITATION.search(title):
        return 'citation_link'
    words = title.split()
    letters = [character for character in title if character.isalpha()]
    uppercase_ratio = sum(character.isupper() for character in letters) / len(letters) if letters else 0
    numbered = bool(NAMED_HEADING.match(title) or NUMBERED_HEADING.match(title) or CHAPTER_HEADING.match(title))
    if re.search(r'[:;]$', title):
        return 'sentence_like'
    if numbered or uppercase_ratio >= .75:
        return 'sentence_like' if len(words) > 32 else None
    if len(words) > 14:
        return 'sentence_like'
    if ':' in title:
        tail = title.split(':', 1)[1]
        tail_letters = [character for character in tail if character.isalpha()]
        tail_upper = sum(character.isupper() for character in tail_letters) / len(tail_letters) if tail_letters else 1
        if len(tail.split()) >= 3 and tail_upper < .6:
            # "Kiến thức: Sinh viên hiểu được …" is a learning-objective sentence, not a section.
            return 'sentence_like'
    return None


def _longest_non_decreasing(values: list[int]) -> set[int]:
    """Indexes of the longest non-decreasing subsequence (page targets in reading order)."""
    best = [1] * len(values)
    previous = [-1] * len(values)
    for right in range(len(values)):
        for left in range(right):
            if values[left] <= values[right] and best[left] + 1 > best[right]:
                best[right], previous[right] = best[left] + 1, left
    if not values:
        return set()
    cursor = max(range(len(values)), key=lambda index: (best[index], -index))
    kept: set[int] = set()
    while cursor >= 0:
        kept.add(cursor)
        cursor = previous[cursor]
    return kept


def clean_pdf_bookmarks(sections: list[dict[str, Any]], page_limit: int) -> tuple[list[dict[str, Any]], dict[str, Any]]:
    """Drop bookmark entries that are not headings and decide whether the remaining tree is usable.

    Returns the cleaned outline (empty when rejected) and a quality report persisted with the run.
    """
    original_count = len(sections)
    issues = [bookmark_title_issue(section['title']) for section in sections]
    targeted = [index for index, section in enumerate(sections) if section.get('page_start') is not None]
    in_order = {targeted[index] for index in _longest_non_decreasing([sections[i]['page_start'] for i in targeted])}
    dropped_by_reason: dict[str, int] = {}
    kept: list[dict[str, Any]] = []
    remap: dict[str, str | None] = {}
    for index, section in enumerate(sections):
        reason = issues[index]
        if reason is None and section.get('page_start') is not None and index not in in_order:
            reason = 'out_of_order'
        if reason:
            dropped_by_reason[reason] = dropped_by_reason.get(reason, 0) + 1
            remap[section['section_key']] = remap.get(section.get('parent_key'), section.get('parent_key'))
            continue
        remap[section['section_key']] = section['section_key']
        kept.append(dict(section))

    # "CHƯƠNG 2" followed by "CHỦ NGHĨA DUY VẬT BIỆN CHỨNG" on the same page is one chapter heading.
    merged: list[dict[str, Any]] = []
    for section in kept:
        previous = merged[-1] if merged else None
        if (
            previous is not None and BARE_CHAPTER_LABEL.match(previous['title'])
            and previous['level'] == section['level'] and previous.get('page_start') == section.get('page_start')
            and not CHAPTER_HEADING.match(section['title'])
        ):
            previous['title'] = f"{previous['title'].rstrip(' .:')}: {section['title']}"
            remap[section['section_key']] = previous['section_key']
            dropped_by_reason['merged_chapter_label'] = dropped_by_reason.get('merged_chapter_label', 0) + 1
            continue
        merged.append(section)

    def resolve(key: str | None) -> str | None:
        seen: set[str] = set()
        while key is not None and remap.get(key) != key and key not in seen:
            seen.add(key)
            key = remap.get(key)
        return key

    renumbered: dict[str, str] = {}
    cleaned: list[dict[str, Any]] = []
    for order, section in enumerate(merged, start=1):
        new_key = _section_key(order)
        renumbered[section['section_key']] = new_key
        parent = resolve(section.get('parent_key'))
        if parent is None and section['level'] > 1:
            # Its parent bookmark was dropped and was itself top-level (Triết học nests "B. NỘI DUNG",
            # "I. …", "II. …" under the sentence "Phương pháp: Thuyết trình…"): attach the entry to
            # the closest earlier kept entry of a higher level instead of leaving it orphaned.
            higher = next((item for item in reversed(merged[:order - 1]) if item['level'] < section['level']), None)
            parent = higher['section_key'] if higher else None
        cleaned.append({
            **section,
            'section_key': new_key,
            'order_index': order,
            'parent_key': renumbered.get(parent) if parent else None,
        })
    cleaned = _complete_section_paths(cleaned, page_limit)

    reasons: list[str] = []
    targets = [section['page_start'] for section in cleaned if section.get('page_start') is not None]
    sentence_share = sum(issue == 'sentence_like' for issue in issues) / original_count if original_count else 0
    broken_share = sum(section.get('page_start') is None for section in sections) / original_count if original_count else 0
    if len(cleaned) < 2:
        reasons.append('too_few_bookmarks')
    if page_limit >= 24 and cleaned and page_limit / len(cleaned) > BOOKMARK_MAX_PAGES_PER_ENTRY:
        reasons.append('too_sparse')
    if sentence_share > BOOKMARK_MAX_SENTENCE_SHARE:
        reasons.append('sentence_titles')
    if page_limit >= 5 and targets and (max(targets) - min(targets) + 1) / page_limit < BOOKMARK_MIN_COVERAGE:
        reasons.append('partial_coverage')
    if broken_share > BOOKMARK_MAX_BROKEN_TARGET_SHARE:
        reasons.append('broken_targets')
    report = {
        'decision': 'rejected' if reasons else 'accepted',
        'reasons': reasons,
        'original_count': original_count,
        'kept_count': 0 if reasons else len(cleaned),
        'dropped_by_reason': dropped_by_reason,
        'pages_per_bookmark': round(page_limit / len(cleaned), 2) if cleaned else None,
        'sentence_share': round(sentence_share, 3),
    }
    return ([] if reasons else cleaned), report


def label_bookmark_chapters(text: str, sections: list[dict[str, Any]], page_limit: int) -> list[dict[str, Any]]:
    """Restore a chapter label that the bookmark omitted but the page prints.

    Triết học bookmarks "TRIẾT HỌC VÀ VAI TRÒ…" while page 3 prints "CHƯƠNG I" on the line above;
    the other chapters are bookmarked as "CHƯƠNG 2: …". When at least one top-level bookmark carries
    a chapter label, an unlabelled top-level title preceded by a bare label line gets that label.
    """
    top_level = [section for section in sections if section.get('parent_key') is None]
    if not any(CHAPTER_HEADING.match(section['title']) for section in top_level):
        return sections
    pages = {
        int(match.group(1)): match
        for match in re.finditer(r'^\[Page (\d+)\]\n(.*?)(?=^\[Page \d+\]|\Z)', text, flags=re.MULTILINE | re.DOTALL)
    }
    changed = False
    for section in top_level:
        if CHAPTER_HEADING.match(section['title']) or section.get('page_start') not in pages:
            continue
        title = _title_key(section['title'])
        lines = [line.strip() for line in pages[section['page_start']].group(2).split('\n') if line.strip()]
        for index, line in enumerate(lines):
            key = _title_key(line)
            if len(key) >= 4 and title.startswith(key):
                label = next((lines[back] for back in range(index - 1, max(-1, index - 3), -1) if BARE_CHAPTER_LABEL.match(lines[back])), None)
                if label:
                    section['title'] = f"{label.rstrip(' .:')}: {section['title']}"
                    changed = True
                break
    return _complete_section_paths(sections, page_limit) if changed else sections


def _pdf_native_outline(reader: PdfReader, page_limit: int) -> list[dict[str, Any]]:
    sections: list[dict[str, Any]] = []

    def visit(entries: list[Any], level: int = 1, parent_key: str | None = None) -> None:
        last_key = parent_key
        for entry in entries:
            if isinstance(entry, list):
                visit(entry, min(5, level + 1), last_key)
                continue
            title = _normalized_heading(str(getattr(entry, 'title', '') or ''))
            if not title:
                continue
            try:
                page_start = reader.get_destination_page_number(entry) + 1
            except Exception:
                page_start = None
            if page_start is not None and page_start > page_limit:
                continue
            key = _section_key(len(sections) + 1)
            sections.append({
                'section_key': key,
                'parent_key': parent_key,
                'level': level,
                'order_index': len(sections) + 1,
                'title': title,
                'source_locator': f'page {page_start}' if page_start else None,
                'page_start': page_start,
                'detection_source': 'pdf_bookmark',
                'confidence': 0.98,
            })
            last_key = key

    try:
        visit(list(reader.outline or []))
    except Exception:
        # Broken bookmark trees must not make an otherwise readable PDF fail ingestion.
        return []
    return _complete_section_paths(sections, page_limit)


def _docx_native_outline(document: DocxDocument) -> list[dict[str, Any]]:
    sections: list[dict[str, Any]] = []
    parents: dict[int, str] = {}
    for paragraph_index, paragraph in enumerate(document.paragraphs, start=1):
        title = _normalized_heading(paragraph.text)
        style_name = str(getattr(paragraph.style, 'name', '') or '')
        match = re.search(r'(?:heading|tiêu đề)\s*(\d+)', style_name, re.IGNORECASE)
        if not title or not match:
            continue
        level = min(5, max(1, int(match.group(1))))
        parent_key = parents.get(level - 1)
        key = _section_key(len(sections) + 1)
        sections.append({
            'section_key': key,
            'parent_key': parent_key,
            'level': level,
            'order_index': len(sections) + 1,
            'title': title,
            'source_locator': f'paragraph {paragraph_index}',
            'page_start': None,
            'detection_source': 'docx_style',
            'confidence': 0.98,
        })
        parents[level] = key
        parents = {key_level: value for key_level, value in parents.items() if key_level <= level}
    return _complete_section_paths(sections)


# (pdf bytes, 1-based page numbers) -> {page number: text, '' = seen blank, None = not read}; may omit pages.
PageOcr = Callable[[bytes, list[int]], dict[int, str | None]]


def extract_document(
    content: bytes, extension: str, max_pages: int | None = None,
    ocr: PageOcr | None = None, ocr_min_chars: int = 20, ocr_engine: str | None = None,
) -> ExtractedDocument:
    extension = extension.lower().lstrip('.')
    if extension == 'pdf':
        return _extract_pdf(content, max_pages=max_pages, ocr=ocr, ocr_min_chars=ocr_min_chars, ocr_engine=ocr_engine)
    if extension == 'docx':
        return _extract_docx(content)
    if extension == 'doc':
        return _extract_doc(content)
    raise PipelineError('UNSUPPORTED_FILE_TYPE', 'Only PDF and DOCX are processable in this Sprint 2 slice.', 'extracting')


# Enough to name every empty page of a normal textbook without bloating the stored metadata.
MAX_REPORTED_SKIPPED_PAGES = 500


def _extract_pdf(
    content: bytes, max_pages: int | None = None,
    ocr: PageOcr | None = None, ocr_min_chars: int = 20, ocr_engine: str | None = None,
) -> ExtractedDocument:
    try:
        reader = PdfReader(BytesIO(content))
        if reader.is_encrypted:
            raise PipelineError('PDF_ENCRYPTED', 'Password-protected PDFs cannot be processed.', 'extracting')
        total_pages = len(reader.pages)
        limit = total_pages if (max_pages is None or max_pages <= 0) else min(total_pages, max_pages)
        # pypdf reads only the text layer: scanned or image-only pages come back empty.
        page_texts = {index + 1: (reader.pages[index].extract_text() or '').strip() for index in range(limit)}
        # Slides exported to PDF are landscape; textbooks and handouts are portrait.
        landscape_pages = sum(
            1 for index in range(limit)
            if (float(reader.pages[index].mediabox.width) > float(reader.pages[index].mediabox.height))
            != (reader.pages[index].rotation % 180 == 90)
        )
    except PipelineError:
        raise
    except Exception as exception:  # pypdf exposes several version-specific parser exceptions.
        raise PipelineError('PDF_EXTRACTION_FAILED', 'The PDF could not be read as text.', 'extracting') from exception

    # 8b: pages with (almost) no text layer go to OCR; a page keeps its own text unless OCR reads more.
    ocr_page_numbers: list[int] = []
    blank_page_numbers: set[int] = set()
    if ocr is not None:
        candidates = [number for number, value in page_texts.items() if len(value) < ocr_min_chars]
        for number, value in (ocr(content, candidates) if candidates else {}).items():
            if number not in candidates or value is None:
                continue
            value = value.strip()
            if len(value) > len(page_texts[number]):
                page_texts[number] = value
                ocr_page_numbers.append(number)
            elif not page_texts[number]:
                blank_page_numbers.add(number)
    ocr_page_numbers.sort()
    # Pages still empty and not confirmed blank by OCR are counted so the lecturer learns which pages
    # the materials will not use (8a). A blank slide or separator page is not worth a warning.
    skipped_page_numbers = [number for number, value in page_texts.items() if not value and number not in blank_page_numbers]
    slide_deck = landscape_pages * 2 > limit
    if slide_deck:
        # S9: shadowed titles, split or glued syllables and legacy font letters; textbooks skip this.
        page_texts = repair_vietnamese({number: clean_slide_page(clean_text(value)) for number, value in page_texts.items()})
    # The [Page n] marker is kept for OCR pages too, so chunking, citations and outline work unchanged.
    pages = [f'[Page {number}]\n{value}' for number, value in page_texts.items() if value]

    text = clean_text('\n\n'.join(pages))
    if not text:
        raise PipelineError('NO_EXTRACTABLE_TEXT', 'No extractable text was found. The PDF has no text layer and OCR read nothing.', 'extracting')
    bookmarks = _pdf_native_outline(reader, limit)
    sections, bookmark_quality = clean_pdf_bookmarks(bookmarks, limit) if bookmarks else ([], None)
    if sections:
        sections = label_bookmark_chapters(text, sections, limit)
    structure_source = 'pdf_bookmark'
    if not sections:
        # Missing or low-quality bookmarks: a poor native outline is worse than inferred headings.
        sections = infer_document_outline(text, final_page=limit)
        structure_source = 'inferred_heading' if sections else 'unstructured'
    metadata: dict[str, Any] = {
        'parser': 'pypdf', 'extracted_pages': limit, 'total_pages': total_pages,
        'structure_source': structure_source, 'outline': sections,
        # Headings guessed from slide text are noise ("MONITOR AND"); ingestion replaces them (see whole_document_section).
        'slide_deck': slide_deck,
        # Added fields only: pages read that had a text layer, and those without (likely images).
        'text_pages': limit - len(skipped_page_numbers) - len(ocr_page_numbers) - len(blank_page_numbers),
        'skipped_pages': len(skipped_page_numbers),
        'skipped_page_numbers': skipped_page_numbers[:MAX_REPORTED_SKIPPED_PAGES],
        # Pages whose text came from OCR: machine-read, so the lecturer should review what is built on them.
        'ocr_pages': len(ocr_page_numbers),
        'ocr_page_numbers': ocr_page_numbers[:MAX_REPORTED_SKIPPED_PAGES],
        'ocr_engine': ocr_engine if ocr_page_numbers else None,
        # Pages OCR looked at and found no text on (blank slides, separators): no content is lost.
        'blank_pages': len(blank_page_numbers),
    }
    if bookmark_quality is not None:
        metadata['bookmark_quality'] = bookmark_quality
    if slide_deck:
        # Input of the slide outline step in ingestion; removed there before the metadata is stored.
        metadata['slide_titles'] = slide_title_hints(
            {number: value for number, value in page_texts.items() if value}, _running_lines(text), _boilerplate_key,
        )
    return ExtractedDocument(text=text, page_count=limit, metadata=metadata)


def _extract_docx(content: bytes) -> ExtractedDocument:
    try:
        document = DocxDocument(BytesIO(content))
    except Exception as exception:
        raise PipelineError('DOCX_EXTRACTION_FAILED', 'The DOCX file could not be read.', 'extracting') from exception

    # Mark source boundaries before chunking so citations can identify a DOCX paragraph or table.
    parts = [f'[Paragraph {index}]\n{paragraph.text}' for index, paragraph in enumerate(document.paragraphs, start=1) if paragraph.text.strip()]
    for table_index, table in enumerate(document.tables, start=1):
        rows = [' | '.join(cell.text.strip() for cell in row.cells) for row in table.rows]
        if any(rows):
            parts.append(f'[Table {table_index}]\n' + '\n'.join(rows))
    text = clean_text('\n\n'.join(parts))
    if not text:
        raise PipelineError('NO_EXTRACTABLE_TEXT', 'No extractable text was found in this DOCX document.', 'extracting')
    sections = _docx_native_outline(document)
    structure_source = 'docx_style'
    if len(sections) < 2:
        sections = infer_document_outline(text)
        structure_source = 'inferred_heading' if sections else 'unstructured'
    return ExtractedDocument(
        text=text,
        page_count=None,
        metadata={
            'parser': 'python-docx', 'table_count': len(document.tables),
            'structure_source': structure_source, 'outline': sections,
        },
    )


def _extract_doc(content: bytes) -> ExtractedDocument:
    """Extract legacy binary Word via antiword; errors remain explicit because fidelity is format-dependent."""
    try:
        with tempfile.NamedTemporaryFile(suffix='.doc') as source:
            source.write(content)
            source.flush()
            result = subprocess.run(['antiword', source.name], capture_output=True, text=True, timeout=30, check=False)
    except FileNotFoundError as exception:
        raise PipelineError('DOC_PARSER_UNAVAILABLE', 'The legacy DOC parser is not installed in the AI service.', 'extracting', 503) from exception
    except subprocess.TimeoutExpired as exception:
        raise PipelineError('DOC_EXTRACTION_TIMEOUT', 'Legacy DOC extraction exceeded the 30-second limit.', 'extracting', 422) from exception
    except Exception as exception:
        raise PipelineError('DOC_EXTRACTION_FAILED', 'The DOC file could not be read.', 'extracting') from exception

    if result.returncode != 0:
        raise PipelineError('DOC_EXTRACTION_FAILED', 'The legacy DOC file could not be read by the parser.', 'extracting')
    text = clean_text(result.stdout)
    if not text:
        raise PipelineError('NO_EXTRACTABLE_TEXT', 'No extractable text was found in this DOC document.', 'extracting')
    sections = infer_document_outline(text)
    return ExtractedDocument(text=text, page_count=None, metadata={
        'parser': 'antiword',
        'structure_source': 'inferred_heading' if sections else 'unstructured',
        'outline': sections,
    })


def clean_text(value: str) -> str:
    normalized = unicodedata.normalize('NFKC', value).replace('\x00', '')
    # Email addresses in copied headers/footers are not useful retrieval context and should not be shown to learners.
    normalized = re.sub(r'(?i)\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b', '[redacted-email]', normalized)
    # Normalize common legacy symbol-font misencodings in academic texts (e.g. Word/MathType Symbol font)
    # when appearing as binary operators or set relations between symbols or words:
    # 0xC8 -> È -> union (∪), 0xC7 -> Ç -> intersection (∩)
    # Only a symbol standing alone between spaces: È, Ì, Í are also Vietnamese capitals ("HÌNH", "CHI PHÍ", "Ít").
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+È\s+(?=[A-Za-z0-9\(\{\|])', ' ∪ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+Ç\s+(?=[A-Za-z0-9\(\{\|])', ' ∩ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+Î\s+(?=[A-Za-z0-9\(\{\|])', ' ∈ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+Ï\s+(?=[A-Za-z0-9\(\{\|])', ' ∉ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+Ì\s+(?=[A-Za-z0-9\(\{\|])', ' ⊂ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\|])\s+Í\s+(?=[A-Za-z0-9\(\{\|])', ' ⊆ ', normalized)
    normalized = re.sub(r'[\t\r ]+', ' ', normalized)
    normalized = re.sub(r' *\n *', '\n', normalized)
    return re.sub(r'\n{3,}', '\n\n', normalized).strip()


SOURCE_MARKER = re.compile(r'^\[(Page|Paragraph|Table) (\d+)\]\s*', re.IGNORECASE)
# The section keyword must be followed by an ordinal: "Phần 2" is a part, but "phần tử" (element)
# is ordinary Vietnamese prose. Roman numerals are uppercase only so "i", "v", "m" variables are not headings.
SECTION_ORDINAL = r'(?:\d{1,3}|[IVXLCDM]{1,7})\b'
NAMED_HEADING = re.compile(rf'^(?i:chương|chapter|phần|part|mục|section|bài)\s+{SECTION_ORDINAL}')
CHAPTER_HEADING = re.compile(
    rf'^(?i:chương|chapter|phần|part)\s+(?:{SECTION_ORDINAL}|(?i:nhập môn|mở đầu|tổng quan|kết luận)\b)'
)
# "1.2.", "1.2", "3)" or "IV." followed by a word. Number components stay short so values such as
# "576.048.1185" and truth-table rows such as "0 1" are not mistaken for numbering.
NUMBERED_HEADING = re.compile(r'^(?:\d{1,2}(?:\.\d{1,2}){1,4}\.?|\d{1,2}[.)]|[IVXLCDM]{1,7}[.)])\s+[^\W\d_]')
TABLE_OF_CONTENTS = re.compile(r'^(?:mục lục|table of contents|contents)$', re.IGNORECASE)
# A dot/ellipsis leader followed by a page number: "2.1. TẬP HỢP ........ 17" is a table-of-contents line.
TABLE_OF_CONTENTS_LEADER = re.compile(r'(?:\.\s?){6,}|(?:…\s?){3,}')


def _heading_level(value: str, chapters_so_far: int = -1) -> int:
    normalized = value.strip()
    if CHAPTER_HEADING.match(normalized):
        return 1
    lesson = re.match(r'(?i)^bài\s+(\d{1,3})\b', normalized)
    if lesson and int(lesson.group(1)) == chapters_so_far + 1:
        # Some textbooks name a late chapter "BÀI 7" after "CHƯƠNG 1"–"CHƯƠNG 6": it continues the chapters.
        return 1
    numbered = re.match(r'^(\d+(?:\.\d+)*)', normalized)
    if numbered:
        # A numbered section such as 1.1 is normally directly below "Chapter 1".
        return min(5, max(2, numbered.group(1).count('.') + 1))
    return 2


def _boilerplate_key(value: str) -> str:
    """Identity of a running header/footer line regardless of its page number or spacing."""
    return re.sub(r'[\W\d_]+', '', unicodedata.normalize('NFKC', value), flags=re.UNICODE).casefold()


def _running_lines(text: str, minimum_pages: int = 3, minimum_share: float = .3) -> set[str]:
    """Short lines repeated on many pages (author name + page number, course title) are page furniture.

    The share threshold keeps genuine headings that recur a few times, such as one "BÀI TẬP" per chapter.
    """
    pages: dict[str, set[str]] = {}
    all_pages: set[str] = set()
    for block in re.split(r'\n{2,}', text):
        marker = SOURCE_MARKER.match(block.strip())
        if not marker or marker.group(1).lower() != 'page':
            continue
        all_pages.add(marker.group(2))
        for line in block.strip()[marker.end():].split('\n'):
            key = _boilerplate_key(line)
            if key and len(line.split()) <= 12:
                pages.setdefault(key, set()).add(marker.group(2))
    threshold = max(minimum_pages, round(len(all_pages) * minimum_share))
    return {key for key, seen in pages.items() if len(seen) >= threshold}


def _looks_like_heading(value: str, running_lines: set[str] | None = None) -> bool:
    candidate = re.sub(r'\s+', ' ', value).strip()
    words = candidate.split()
    if not candidate or len(candidate) > 160 or len(words) > 18:
        return False
    if TABLE_OF_CONTENTS.match(candidate) or (running_lines and _boilerplate_key(candidate) in running_lines):
        return False
    if _looks_like_formula(candidate):
        return False
    # Cover-page furniture: author lines ("ThS. Nguyễn …") and notes in brackets ("(LƯU HÀNH NỘI BỘ)").
    if re.match(r'^(?i:ths|ts|pgs|gs|tskh|cn|ks)\.\s', candidate) or candidate.startswith(('(', '[')):
        return False
    if CHAPTER_HEADING.match(candidate):
        return True
    letters = [character for character in candidate if character.isalpha()]
    uppercase_ratio = (sum(character.isupper() for character in letters) / len(letters)) if letters else 0
    if NAMED_HEADING.match(candidate) or NUMBERED_HEADING.match(candidate):
        if re.match(r'^(?:\d{1,2}[.)]\s|(?i:bài|mục)\s)', candidate):
            # "1. Phép hội" / "Bài 1. Duyệt đồ thị" are headings; "3. Trong tổng số 2504 sinh viên…",
            # "1. Cho p và q:" or "Bài 1: Vẽ đồ thị…:" are exercise statements.
            return len(words) <= 10 and not re.search(r'[:?;,.]$', candidate)
        if re.match(r'^[IVXLCDM]{1,7}[.)]\s', candidate):
            # "II. TRIẾT HỌC …" is a heading; "MC. Nhưng trong trường hợp này …" is prose that
            # starts with a curve label which happens to be a valid Roman numeral.
            return uppercase_ratio >= .6 or len(words) <= 6
        return True
    # Real all-caps headings have words; "N 2 3 4", "QD2 QS1 Q0" or "AVC AFCQVC FC" chart labels do not.
    if sum(bool(re.search(r'\d', word)) for word in words) / len(words) >= .3:
        return False
    wordy = sum(_word_like(word) for word in words) >= 2
    return wordy and uppercase_ratio >= 0.75 and not re.search(r'[.!?…:]$', candidate)


def _word_like(token: str) -> bool:
    """A token of at least three letters that can be pronounced (no run of four consonants)."""
    letters = re.sub(r'[^\w]|[\d_]', '', token)
    if len(letters) < 3:
        return False
    bare = ''.join(
        character for character in unicodedata.normalize('NFD', letters.upper())
        if unicodedata.category(character) != 'Mn'
    )
    return not re.search(r'[^AEIOUY]{4,}', bare)


def _looks_like_formula(candidate: str) -> bool:
    """Equations, set identities and symbol-font residue are content, not structure."""
    if '=' in candidate or re.search(r'[-]', candidate):
        return True
    visible = [character for character in candidate if not character.isspace()]
    letters = sum(character.isalpha() for character in visible)
    return bool(visible) and letters / len(visible) < .5


def _nearest_parent(parents: dict[int, str], level: int) -> str | None:
    """Attach to the closest shallower heading even when the document skips a level."""
    shallower = [key_level for key_level in parents if key_level < level]
    return parents[max(shallower)] if shallower else None


def infer_document_outline(text: str, final_page: int | None = None) -> list[dict[str, Any]]:
    return _infer_outline(text, final_page)[0]


def inferred_heading_events(text: str, final_page: int | None = None) -> tuple[list[dict[str, Any]], list[str | None]]:
    """The inferred outline plus, for every heading line in reading order, the section it opens.

    Chunking replays these events instead of matching titles again, so a heading repeated in each
    chapter ("BÀI TẬP") always opens the same section the outline assigned to that occurrence.
    """
    return _infer_outline(text, final_page)


def _infer_outline(text: str, final_page: int | None = None) -> tuple[list[dict[str, Any]], list[str | None]]:
    """Build a deterministic best-effort hierarchy when the file has no native outline.

    Duplicate headings commonly occur once in a printed table of contents and again at the real
    section. The later occurrence wins so ranges point at instructional content, not the TOC.
    A generic unnumbered heading ("BÀI TẬP", "CÂU HỎI ÔN TẬP") that already owns body text is a new
    section of the current chapter, not the same section seen again.
    """
    sections: list[dict[str, Any]] = []
    by_title: dict[str, int] = {}
    parents: dict[int, str] = {}
    has_body: set[str] = set()
    current_key: str | None = None
    events: list[str] = []
    running_lines = _running_lines(text)
    for block in [part.strip() for part in re.split(r'\n{2,}', text) if part.strip()]:
        marker = SOURCE_MARKER.match(block)
        locator = f'{marker.group(1).lower()} {marker.group(2)}' if marker else None
        page_start = _page_number(locator)
        body = block[marker.end():].strip() if marker else block
        for raw_line in body.split('\n'):
            title = _normalized_heading(raw_line)
            if not _looks_like_heading(title, running_lines):
                if (
                    current_key and raw_line.strip() and not TABLE_OF_CONTENTS_LEADER.search(raw_line)
                    and not (running_lines and _boilerplate_key(raw_line) in running_lines)
                ):
                    has_body.add(current_key)
                continue
            normalized = _title_key(title)
            numbered = bool(NAMED_HEADING.match(title) or NUMBERED_HEADING.match(title) or CHAPTER_HEADING.match(title))
            if (
                normalized in by_title and not numbered
                and sections[by_title[normalized]]['section_key'] in has_body
                and parents.get(1) is not None
                and _root_key(sections, by_title[normalized]) != parents.get(1)
            ):
                # Fall through: the exercise/review heading of a later chapter is a new section. A
                # label repeated inside one chapter (a table header) stays one section.
                pass
            elif normalized in by_title:
                existing = sections[by_title[normalized]]
                current_key = existing['section_key']
                events.append(current_key)
                existing['source_locator'] = locator or existing.get('source_locator')
                existing['page_start'] = page_start if page_start is not None else existing.get('page_start')
                # The body occurrence re-enters this branch, so later new headings nest under the real
                # chapter instead of the last chapter listed in the table of contents.
                parents[existing['level']] = existing['section_key']
                parents = {key_level: value for key_level, value in parents.items() if key_level <= existing['level']}
                continue
            level = _heading_level(title, sum(1 for section in sections if section['level'] == 1))
            parent_key = _nearest_parent(parents, level)
            key = _section_key(len(sections) + 1)
            sections.append({
                'section_key': key,
                'parent_key': parent_key,
                'level': level,
                'order_index': len(sections) + 1,
                'title': title,
                'source_locator': locator,
                'page_start': page_start,
                'detection_source': 'inferred_heading',
                'confidence': 0.72 if NAMED_HEADING.match(title) or NUMBERED_HEADING.match(title) else 0.58,
            })
            by_title[normalized] = len(sections) - 1
            current_key = key
            events.append(key)
            parents[level] = key
            parents = {key_level: value for key_level, value in parents.items() if key_level <= level}
    kept, renamed = _drop_front_matter(sections)
    return _complete_section_paths(kept, final_page), [renamed.get(key) for key in events]


def _root_key(sections: list[dict[str, Any]], index: int) -> str:
    by_key = {section['section_key']: section for section in sections}
    section = sections[index]
    while section.get('parent_key') in by_key:
        section = by_key[section['parent_key']]
    return section['section_key']


def _renumber_sections(sections: list[dict[str, Any]], removed: set[str]) -> tuple[list[dict[str, Any]], dict[str, str]]:
    """Remove sections, re-attach their children to the nearest kept ancestor and renumber keys."""
    by_key = {section['section_key']: section for section in sections}

    def kept_parent(key: str | None) -> str | None:
        while key is not None and key in removed:
            key = by_key[key].get('parent_key')
        return key

    renumbered: dict[str, str] = {}
    result: list[dict[str, Any]] = []
    for section in sections:
        if section['section_key'] in removed:
            continue
        order = len(result) + 1
        renumbered[section['section_key']] = _section_key(order)
        parent = kept_parent(section.get('parent_key'))
        result.append({
            **section, 'section_key': _section_key(order), 'order_index': order,
            'parent_key': renumbered.get(parent) if parent else None,
        })
    return result, renumbered


def _drop_front_matter(sections: list[dict[str, Any]]) -> tuple[list[dict[str, Any]], dict[str, str]]:
    """Cover-page lines before the first chapter are not sections when the book has chapters.

    "CĂN BẢN KINH TẾ VI MÔ", "DUY TAN UNIVERSITY" or a teaching-hours table header are upper-case
    lines on the cover. When at least two explicit chapters exist, unnumbered sections that appear
    before the first chapter and have no subsections are dropped; their text stays as preface.
    """
    identity = {section['section_key']: section['section_key'] for section in sections}
    chapter_positions = [index for index, section in enumerate(sections) if CHAPTER_HEADING.match(section['title'])]
    if len(chapter_positions) < 2:
        return sections, identity
    parents = {section.get('parent_key') for section in sections}
    removed = {
        section['section_key'] for section in sections[:chapter_positions[0]]
        if not (NAMED_HEADING.match(section['title']) or NUMBERED_HEADING.match(section['title']))
        and section['section_key'] not in parents
    }
    return _renumber_sections(sections, removed) if removed else (sections, identity)


def _sentences(value: str) -> list[str]:
    """Keep sentence boundaries when possible; fall back to a complete source line."""
    normalized = re.sub(r'\s+', ' ', value).strip()
    if not normalized:
        return []
    parts = [part.strip() for part in re.split(r'(?<=[.!?…])\s+(?=[A-ZÀ-Ỹ0-9])', normalized) if part.strip()]
    return parts or [normalized]


def _page_number(locator: str | None) -> int | None:
    if not locator:
        return None
    match = re.match(r'page\s+(\d+)', locator, re.IGNORECASE)
    return int(match.group(1)) if match else None


def _locator_number(locator: str | None) -> tuple[str | None, int | None]:
    if not locator:
        return None, None
    match = re.match(r'(page|paragraph|table)\s+(\d+)', locator, re.IGNORECASE)
    return (match.group(1).lower(), int(match.group(2))) if match else (None, None)


def attach_document_sections(chunks: list[dict[str, Any]], sections: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Attach each chunk to the deepest preceding canonical section.

    This association is deterministic and survives provider changes. Topic retrieval can later
    restore section ancestors, while whole-document generation can preserve source order.
    """
    if not sections:
        return chunks
    by_title = {_title_key(section['title']): section for section in sections}
    for chunk in chunks:
        selected = None
        for title in reversed(chunk.get('heading_path') or []):
            normalized = _title_key(title)
            if normalized in by_title:
                selected = by_title[normalized]
                break
        if selected is None:
            locator_type, locator_number = _locator_number(chunk.get('source_start') or chunk.get('source_locator'))
            candidates = []
            for section in sections:
                section_type, section_number = _locator_number(section.get('source_locator'))
                if locator_number is None or section_number is None or locator_type != section_type:
                    continue
                if section_number <= locator_number:
                    end = section.get('page_end') if locator_type == 'page' else None
                    if end is None or locator_number <= end:
                        candidates.append(section)
            if candidates:
                selected = max(candidates, key=lambda item: (item['level'], item['order_index']))
        if selected:
            chunk['section_key'] = selected['section_key']
            chunk['section_title'] = selected['title']
            chunk['heading_path'] = selected.get('heading_path') or [selected['title']]
            chunk['chunking_strategy'] = 'sentence-outline-v3'
        else:
            chunk['section_key'] = None
    return chunks


def chunk_text(text: str, target_words: int = 420, overlap_words: int = 60) -> list[dict[str, Any]]:
    """Create sentence-aware chunks enriched with source spans and a best-effort heading path.

    The old paragraph-window data remains readable, while newly processed documents gain enough
    structure for neighbour expansion and hierarchical whole-document synthesis.
    """
    blocks = [part.strip() for part in re.split(r'\n{2,}', text) if part.strip()]
    units: list[dict[str, Any]] = []
    heading_path: list[str] = []
    running_lines = _running_lines(text)

    for block in blocks:
        marker = SOURCE_MARKER.match(block)
        locator = f'{marker.group(1).lower()} {marker.group(2)}' if marker else None
        body = block[marker.end():].strip() if marker else block
        for line in [line.strip() for line in body.split('\n') if line.strip()]:
            if running_lines and _boilerplate_key(line) in running_lines:
                # Page headers/footers are neither headings nor teaching content.
                continue
            if _looks_like_heading(line, running_lines):
                level = _heading_level(line)
                heading_path = heading_path[:max(0, level - 1)]
                heading_path.append(re.sub(r'\s+', ' ', line).strip())
                continue
            for sentence in _sentences(line):
                units.append({'text': sentence, 'locator': locator, 'heading_path': list(heading_path)})

    chunks: list[dict[str, Any]] = []
    current: list[dict[str, Any]] = []
    current_words = 0

    def append_current() -> None:
        nonlocal current, current_words
        if not current:
            return
        active_path = next((unit['heading_path'] for unit in reversed(current) if unit['heading_path']), [])
        body = ' '.join(unit['text'] for unit in current).strip()
        heading_prefix = f"Section: {' > '.join(active_path)}\n\n" if active_path else ''
        content = f'{heading_prefix}{body}'.strip()
        locators = list(dict.fromkeys(unit['locator'] for unit in current if unit['locator']))
        first_locator = locators[0] if locators else None
        last_locator = locators[-1] if locators else None
        first_page, last_page = _page_number(first_locator), _page_number(last_locator)
        source_locator = first_locator
        if first_page is not None and last_page is not None and first_page != last_page:
            source_locator = f'page {first_page}-{last_page}'
        chunks.append({
            'chunk_index': len(chunks),
            'content': content,
            'source_locator': source_locator,
            'source_start': first_locator,
            'source_end': last_locator,
            'page_start': first_page,
            'page_end': last_page,
            'section_title': active_path[-1] if active_path else None,
            'heading_path': active_path,
            'chunking_strategy': 'sentence-structure-v2',
            'token_estimate': max(1, round(len(content.split()) * 1.3)),
            'content_hash': hashlib.sha256(content.encode('utf-8')).hexdigest(),
        })

        if overlap_words <= 0:
            current, current_words = [], 0
            return
        overlap: list[dict[str, Any]] = []
        overlap_count = 0
        for unit in reversed(current):
            overlap.insert(0, unit)
            overlap_count += len(unit['text'].split())
            if overlap_count >= overlap_words:
                break
        current, current_words = overlap, overlap_count

    for unit in units:
        words = unit['text'].split()
        if current and current_words + len(words) > target_words:
            append_current()
        if len(words) > target_words:
            step = max(1, target_words - overlap_words)
            for offset in range(0, len(words), step):
                segment = words[offset:offset + target_words]
                if not segment:
                    break
                current = [{**unit, 'text': ' '.join(segment)}]
                current_words = len(segment)
                append_current()
                if offset + target_words >= len(words):
                    break
            continue
        current.append(unit)
        current_words += len(words)
    append_current()
    return chunks


# --- Hierarchical chunking (đoạn con – mục cha – tóm tắt mục) ---------------------------------
HIERARCHICAL_STRATEGY = 'hierarchical-child-v1'


def _text_lines(text: str) -> list[tuple[int, str]]:
    lines: list[tuple[int, str]] = []
    offset = 0
    for line in text.split('\n'):
        lines.append((offset, line))
        offset += len(line) + 1
    return lines


def _bookmark_anchors(
    text: str, sections: list[dict[str, Any]], lines: list[tuple[int, str]],
) -> tuple[list[tuple[int, str]], set[int], int]:
    """Locate each bookmark title inside its target page so a section owns text, not whole pages.

    Bookmarks only give a page number, and one page can open several sections. The title is searched
    on the target page and the next one; when it is not found the page start is used. Anchors never
    move backwards, so sections keep their reading order.
    """
    page_offsets = {
        int(match.group(1)): match.start()
        for match in re.finditer(r'^\[Page (\d+)\]', text, flags=re.MULTILINE)
    }
    anchors: list[tuple[int, str]] = []
    heading_lines: set[int] = set()
    located = 0
    cursor = 0
    for section in sorted(sections, key=lambda item: item['order_index']):
        page = section.get('page_start')
        start = max(cursor, page_offsets.get(page, cursor)) if page is not None else cursor
        end = page_offsets.get(page + 2, len(text)) if page is not None else len(text)
        title = _title_key(section['title'])
        found_index = None
        for index, (offset, line) in enumerate(lines):
            if offset < start:
                continue
            if offset >= end:
                break
            key = _title_key(line)
            width = min(len(title), len(key), 30)
            if width >= 4 and key[:width] == title[:width]:
                found_index = index
                break
        if found_index is None:
            anchors.append((start, section['section_key']))
            cursor = start
            continue
        located += 1
        anchor = lines[found_index][0]
        anchors.append((anchor, section['section_key']))
        # A wrapped title ("CHƯƠNG 2" / "CHỦ NGHĨA DUY VẬT BIỆN CHỨNG") spans several lines.
        consumed = ''
        for offset, line in lines[found_index:found_index + 4]:
            key = _title_key(line)
            if not key or not title.startswith(consumed + key):
                break
            consumed += key
            heading_lines.add(offset)
        cursor = anchor
    return anchors, heading_lines, located


def _word_count(items: list[dict[str, Any]]) -> int:
    return sum(len(item['text'].split()) for item in items)


def _split_run(
    units: list[dict[str, Any]], target_words: int, max_words: int, overlap_words: int, min_tail_words: int,
) -> list[tuple[list[dict[str, Any]], int]]:
    """Group consecutive units of one section run into child chunks: (units, leading overlap unit count)."""
    expanded: list[dict[str, Any]] = []
    for unit in units:
        words = unit['text'].split()
        if len(words) <= max_words:
            expanded.append(unit)
            continue
        for offset in range(0, len(words), target_words):
            expanded.append({**unit, 'text': ' '.join(words[offset:offset + target_words])})

    groups: list[tuple[list[dict[str, Any]], int]] = []
    current: list[dict[str, Any]] = []
    overlap_count = 0
    current_words = 0
    for unit in expanded:
        words = len(unit['text'].split())
        fresh_words = current_words - _word_count(current[:overlap_count])
        too_long = current_words + words > target_words
        # A short chunk may still take one more sentence, up to the hard maximum.
        absorbs = current_words < target_words // 2 and current_words + words <= max_words
        if current and fresh_words > 0 and too_long and not absorbs:
            groups.append((current, overlap_count))
            overlap: list[dict[str, Any]] = []
            overlap_total = 0
            for previous in reversed(current):
                size = len(previous['text'].split())
                if overlap_total + size > overlap_words:
                    break
                overlap.insert(0, previous)
                overlap_total += size
            current, overlap_count, current_words = list(overlap), len(overlap), overlap_total
        current.append(unit)
        current_words += words
    if len(current) > overlap_count:
        fresh = current[overlap_count:]
        if groups and _word_count(fresh) < min_tail_words and _word_count(groups[-1][0]) + _word_count(fresh) <= max_words + min_tail_words:
            previous_units, previous_overlap = groups[-1]
            groups[-1] = (previous_units + fresh, previous_overlap)
        else:
            groups.append((current, overlap_count))
    return groups


def hierarchical_chunk_text(
    text: str,
    sections: list[dict[str, Any]],
    structure_source: str,
    target_words: int = 180,
    max_words: int = 240,
    overlap_words: int = 30,
    min_section_words: int = 80,
    min_tail_words: int = 60,
) -> tuple[list[dict[str, Any]], dict[str, Any]]:
    """Create child chunks that never cross a section boundary.

    * Each section owns the text between its heading and the next heading of any level.
    * A section whose own text is shorter than ``min_section_words`` is chunked together with its
      parent, so adjacent short siblings share one chunk instead of producing fragments.
    * Overlap is applied only inside one section run, so a child chunk belongs to exactly one section.

    Returns the chunks and per-section statistics (own word count, chunk owner).
    """
    by_key = {section['section_key']: section for section in sections}
    lines = _text_lines(text)
    running_lines = _running_lines(text)
    # Slide outlines, like bookmarks, give each section a start page rather than a heading line.
    use_anchors = structure_source in ('pdf_bookmark', 'slide_outline') and bool(sections)
    anchors: list[tuple[int, str]] = []
    heading_lines: set[int] = set()
    located = 0
    if use_anchors:
        anchors, heading_lines, located = _bookmark_anchors(text, sections, lines)
    events: list[str | None] | None = None
    if structure_source == 'inferred_heading' and sections:
        replayed, heading_events = inferred_heading_events(text)
        if [section['title'] for section in replayed] == [section['title'] for section in sections]:
            events = heading_events
    event_index = 0
    by_title: dict[str, list[dict[str, Any]]] = {}
    for section in sections:
        if _title_key(section['title']):
            by_title.setdefault(_title_key(section['title']), []).append(section)

    def section_for(line: str, page: int | None) -> dict[str, Any] | None:
        candidates = by_title.get(_title_key(line))
        if not candidates:
            return None
        # A repeated heading ("BÀI TẬP" in every chapter) is the occurrence on or before this page.
        located = [section for section in candidates if section.get('page_start') is not None and page is not None and section['page_start'] <= page]
        return max(located, key=lambda item: item['page_start']) if located else candidates[0]

    units: list[dict[str, Any]] = []
    locator: str | None = None
    # 'document': the single whole-document section owns every line.
    current_key: str | None = sections[0]['section_key'] if structure_source == 'document' and sections else None
    anchor_index = 0
    for offset, raw_line in lines:
        line = raw_line.strip()
        marker = SOURCE_MARKER.match(line)
        if marker:
            locator = f'{marker.group(1).lower()} {marker.group(2)}'
            line = line[marker.end():].strip()
        if use_anchors:
            while anchor_index < len(anchors) and anchors[anchor_index][0] <= offset:
                current_key = anchors[anchor_index][1]
                anchor_index += 1
            if offset in heading_lines:
                continue
        if not line:
            continue
        if running_lines and _boilerplate_key(line) in running_lines:
            continue
        if events is not None and _looks_like_heading(_normalized_heading(line), running_lines):
            key = events[event_index] if event_index < len(events) else None
            event_index += 1
            if key is not None:
                current_key = key
                continue
        elif events is None and not use_anchors and len(line) <= 160:
            # DOCX outlines come from heading lines, so the same line switches section.
            section = section_for(_normalized_heading(line), _page_number(locator))
            if section is not None:
                current_key = section['section_key']
                continue
        if TABLE_OF_CONTENTS_LEADER.search(line) or TABLE_OF_CONTENTS.match(line):
            # Table-of-contents lines match almost any query and teach nothing; keep them out of chunks.
            continue
        for sentence in _sentences(line):
            units.append({'text': sentence, 'locator': locator, 'section_key': current_key})

    own_words: dict[str, int] = {key: 0 for key in by_key}
    for unit in units:
        if unit['section_key'] is not None:
            own_words[unit['section_key']] = own_words.get(unit['section_key'], 0) + len(unit['text'].split())
    owners: dict[str, str] = {}
    for key, section in by_key.items():
        parent = section.get('parent_key')
        owners[key] = parent if own_words.get(key, 0) < min_section_words and parent in by_key else key

    runs: list[tuple[str | None, list[dict[str, Any]]]] = []
    for unit in units:
        owner = owners.get(unit['section_key']) if unit['section_key'] is not None else None
        if runs and runs[-1][0] == owner:
            runs[-1][1].append(unit)
        else:
            runs.append((owner, [unit]))

    chunks: list[dict[str, Any]] = []
    for owner, run_units in runs:
        section = by_key.get(owner) if owner else None
        path = list(section.get('heading_path') or [section['title']]) if section else []
        prefix = f"Section: {' > '.join(path)}\n\n" if path else ''
        for group, overlap_count in _split_run(run_units, target_words, max_words, overlap_words, min_tail_words):
            body = ' '.join(unit['text'] for unit in group).strip()
            overlap_chars = len(' '.join(unit['text'] for unit in group[:overlap_count])) + 1 if overlap_count else 0
            content = f'{prefix}{body}'.strip()
            locators = list(dict.fromkeys(unit['locator'] for unit in group if unit['locator']))
            first_locator = locators[0] if locators else None
            last_locator = locators[-1] if locators else None
            first_page, last_page = _page_number(first_locator), _page_number(last_locator)
            source_locator = first_locator
            if first_page is not None and last_page is not None and first_page != last_page:
                source_locator = f'page {first_page}-{last_page}'
            chunks.append({
                'chunk_index': len(chunks),
                'content': content,
                'source_locator': source_locator,
                'source_start': first_locator,
                'source_end': last_locator,
                'page_start': first_page,
                'page_end': last_page,
                'section_key': owner,
                'section_title': section['title'] if section else None,
                'heading_path': path,
                'section_order': int(section['order_index']) if section else -1,
                'section_level': int(section['level']) if section else 0,
                'parent_section_key': section.get('parent_key') if section else None,
                'source_section_keys': list(dict.fromkeys(unit['section_key'] for unit in group if unit['section_key'])),
                'node_type': 'child',
                'body_start': len(prefix),
                'overlap_chars': overlap_chars,
                'chunking_strategy': HIERARCHICAL_STRATEGY,
                'token_estimate': max(1, round(len(content.split()) * 1.3)),
                'content_hash': hashlib.sha256(content.encode('utf-8')).hexdigest(),
            })
    stats = {
        'own_words': own_words,
        'owners': owners,
        'anchored_sections': located if use_anchors else None,
        'section_count': len(sections),
    }
    return chunks, stats
