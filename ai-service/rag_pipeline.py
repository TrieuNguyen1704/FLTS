"""Small, testable primitives for the Sprint 2 document-processing vertical slice."""

from __future__ import annotations

import hashlib
import re
import subprocess
import tempfile
import unicodedata
from dataclasses import dataclass
from io import BytesIO
from typing import Any

from docx import Document as DocxDocument
from pypdf import PdfReader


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


def extract_document(content: bytes, extension: str, max_pages: int | None = None) -> ExtractedDocument:
    extension = extension.lower().lstrip('.')
    if extension == 'pdf':
        return _extract_pdf(content, max_pages=max_pages)
    if extension == 'docx':
        return _extract_docx(content)
    if extension == 'doc':
        return _extract_doc(content)
    raise PipelineError('UNSUPPORTED_FILE_TYPE', 'Only PDF and DOCX are processable in this Sprint 2 slice.', 'extracting')


def _extract_pdf(content: bytes, max_pages: int | None = None) -> ExtractedDocument:
    try:
        reader = PdfReader(BytesIO(content))
        if reader.is_encrypted:
            raise PipelineError('PDF_ENCRYPTED', 'Password-protected PDFs cannot be processed.', 'extracting')
        pages = []
        total_pages = len(reader.pages)
        limit = total_pages if (max_pages is None or max_pages <= 0) else min(total_pages, max_pages)
        for index in range(limit):
            page = reader.pages[index]
            page_text = (page.extract_text() or '').strip()
            if page_text:
                pages.append(f'[Page {index + 1}]\n{page_text}')
    except PipelineError:
        raise
    except Exception as exception:  # pypdf exposes several version-specific parser exceptions.
        raise PipelineError('PDF_EXTRACTION_FAILED', 'The PDF could not be read as text.', 'extracting') from exception

    text = clean_text('\n\n'.join(pages))
    if not text:
        raise PipelineError('NO_EXTRACTABLE_TEXT', 'No extractable text was found. Scanned PDFs need OCR, which is not included in Sprint 2.', 'extracting')
    sections = _pdf_native_outline(reader, limit)
    structure_source = 'pdf_bookmark'
    if len(sections) < 2:
        sections = infer_document_outline(text, final_page=limit)
        structure_source = 'inferred_heading' if sections else 'unstructured'
    return ExtractedDocument(
        text=text,
        page_count=limit,
        metadata={
            'parser': 'pypdf', 'extracted_pages': limit, 'total_pages': total_pages,
            'structure_source': structure_source, 'outline': sections,
        }
    )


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
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*È\s*(?=[A-Za-z0-9\(\{\| ])', ' ∪ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*Ç\s*(?=[A-Za-z0-9\(\{\| ])', ' ∩ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*Î\s*(?=[A-Za-z0-9\(\{\| ])', ' ∈ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*Ï\s*(?=[A-Za-z0-9\(\{\| ])', ' ∉ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*Ì\s*(?=[A-Za-z0-9\(\{\| ])', ' ⊂ ', normalized)
    normalized = re.sub(r'(?<=[A-Za-z0-9\)\}\| ])\s*Í\s*(?=[A-Za-z0-9\(\{\| ])', ' ⊆ ', normalized)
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


def _heading_level(value: str) -> int:
    normalized = value.strip()
    if CHAPTER_HEADING.match(normalized):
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
    if CHAPTER_HEADING.match(candidate):
        return True
    if NAMED_HEADING.match(candidate) or NUMBERED_HEADING.match(candidate):
        if re.match(r'^(?:\d{1,2}[.)]\s|(?i:bài|mục)\s)', candidate):
            # "1. Phép hội" / "Bài 1. Duyệt đồ thị" are headings; "3. Trong tổng số 2504 sinh viên…",
            # "1. Cho p và q:" or "Bài 1: Vẽ đồ thị…:" are exercise statements.
            return len(words) <= 10 and not re.search(r'[:?;,.]$', candidate)
        return True
    letters = [character for character in candidate if character.isalpha()]
    uppercase_ratio = (sum(character.isupper() for character in letters) / len(letters)) if letters else 0
    # Real all-caps headings have words; "N 2 3 4" or "INPUT OUT PUT" style table labels rarely have two long ones.
    wordy = sum(len(re.sub(r'[^\w]', '', word)) >= 3 for word in words) >= 2
    return wordy and uppercase_ratio >= 0.75 and not re.search(r'[.!?…:]$', candidate)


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
    """Build a deterministic best-effort hierarchy when the file has no native outline.

    Duplicate headings commonly occur once in a printed table of contents and again at the real
    section. The later occurrence wins so ranges point at instructional content, not the TOC.
    """
    sections: list[dict[str, Any]] = []
    by_title: dict[str, int] = {}
    parents: dict[int, str] = {}
    running_lines = _running_lines(text)
    for block in [part.strip() for part in re.split(r'\n{2,}', text) if part.strip()]:
        marker = SOURCE_MARKER.match(block)
        locator = f'{marker.group(1).lower()} {marker.group(2)}' if marker else None
        page_start = _page_number(locator)
        body = block[marker.end():].strip() if marker else block
        for raw_line in body.split('\n'):
            title = _normalized_heading(raw_line)
            if not _looks_like_heading(title, running_lines):
                continue
            normalized = re.sub(r'\W+', ' ', title, flags=re.UNICODE).strip().casefold()
            if normalized in by_title:
                existing = sections[by_title[normalized]]
                existing['source_locator'] = locator or existing.get('source_locator')
                existing['page_start'] = page_start if page_start is not None else existing.get('page_start')
                # The body occurrence re-enters this branch, so later new headings nest under the real
                # chapter instead of the last chapter listed in the table of contents.
                parents[existing['level']] = existing['section_key']
                parents = {key_level: value for key_level, value in parents.items() if key_level <= existing['level']}
                continue
            level = _heading_level(title)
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
            parents[level] = key
            parents = {key_level: value for key_level, value in parents.items() if key_level <= level}
    return _complete_section_paths(sections, final_page)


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
    by_title = {
        re.sub(r'\W+', ' ', section['title'], flags=re.UNICODE).strip().casefold(): section
        for section in sections
    }
    for chunk in chunks:
        selected = None
        for title in reversed(chunk.get('heading_path') or []):
            normalized = re.sub(r'\W+', ' ', title, flags=re.UNICODE).strip().casefold()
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
