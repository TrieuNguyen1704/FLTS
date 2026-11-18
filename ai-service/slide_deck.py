"""Text repair and slide titles for slide decks exported to PDF (S9).

Only `rag_pipeline._extract_pdf` calls this, and only for documents it marked as slide decks, so
textbooks keep their extraction unchanged.
"""
from __future__ import annotations

import re
import unicodedata
from typing import Callable

# Legacy Vietnamese fonts map "đ" to "ñ" and "Đ" to "ð" in the text layer ("ñối tượng", "ðào").
LEGACY_LETTERS = str.maketrans({'ñ': 'đ', 'Ñ': 'Đ', 'ð': 'Đ', 'Ð': 'Đ'})
# Wingdings bullets come out as glyph names ("/checkbldLập trình").
GLYPH_NAMES = re.compile(r'/(?:checkbld|squaresolid|square|bullet|arrowright)|[-]')

TONE_MARKS = {'̀', '́', '̃', '̉', '̣'}
INITIAL = r'(?:ngh|ng|nh|ch|gh|gi|kh|ph|qu|th|tr|b|c|d|đ|g|h|k|l|m|n|p|r|s|t|v|x)?'
# Nuclei that end in a glide take no final consonant ("ai", "ươi"); the others may ("iêng", "ương").
OPEN_NUCLEI = r'(?:uya|uyu|ươu|ươi|uôi|oai|oay|oeo|uây|iêu|yêu|ưa|ưi|ưu|ua|ui|ai|ao|au|ay|âu|ây|eo|êu|ia|iu|oi|ôi|ơi)'
CLOSED_NUCLEI = r'(?:uyê|ươ|uô|iê|yê|uâ|uê|uy|oa|oă|oe|a|ă|â|e|ê|i|o|ô|ơ|u|ư|y)'
SYLLABLE = re.compile(rf'^{INITIAL}(?:{OPEN_NUCLEI}|{CLOSED_NUCLEI}(?:ng|nh|ch|c|m|n|p|t)?)$')
VOWEL_START = re.compile(r'^[aăâeêioôơuưy]')
FINAL_FRAGMENT = {'ng', 'nh', 'ch', 'c', 'm', 'n', 'p', 't'}
# Words that really start with a vowel; "có ai" or "cho anh" must not become one syllable.
STANDALONE_VOWEL_WORDS = {
    'ai', 'anh', 'an', 'ăn', 'âm', 'ảnh', 'áo', 'ấy', 'em', 'êm', 'ích', 'im', 'ít', 'ở', 'ông', 'ơi',
    'ổn', 'ốm', 'ưa', 'ước', 'uống', 'ưu', 'ý', 'yêu', 'ủy', 'ứng', 'ưng', 'ẩn', 'ấn', 'ép', 'út', 'oán',
}
WORD = re.compile(r'[^\W\d_]+', re.UNICODE)


def _syllable_shape(word: str) -> tuple[str, int]:
    """Lowercase word without tone marks, and the number of tone marks it carried."""
    decomposed = unicodedata.normalize('NFD', word.lower())
    tones = sum(char in TONE_MARKS for char in decomposed)
    bare = unicodedata.normalize('NFC', ''.join(char for char in decomposed if char not in TONE_MARKS))
    return bare, tones


def is_syllable(word: str) -> bool:
    bare, tones = _syllable_shape(word)
    return tones <= 1 and bool(SYLLABLE.match(bare))


def _joinable(left: str, right: str) -> bool:
    if not right.islower() and not (left.isupper() and right.isupper()):
        return False
    right_bare, right_tones = _syllable_shape(right)
    if not (VOWEL_START.match(right_bare) or right_bare in FINAL_FRAGMENT):
        return False
    if _syllable_shape(left)[1] and right_tones:
        return False
    if not is_syllable(left + right):
        return False
    # A real word on both sides ("có ai") stays apart; a bare consonant ("H ọc") or a fragment joins.
    return not (is_syllable(left) and right.lower() in STANDALONE_VOWEL_WORDS)


def _bare_consonant_splits(text: str) -> int:
    """Count "H ọc", "Ph ạm": a vowel-less letter group followed by a vowel fragment. Clean prose has none."""
    words = text.split(' ')
    return sum(
        1 for left, right in zip(words, words[1:])
        if WORD.fullmatch(left) and WORD.fullmatch(right) and not re.search(r'[aăâeêioôơuưy]', _syllable_shape(left)[0])
        and _joinable(left, right)
    )


TOKEN = re.compile(r'^(\W*)([^\W\d_]+)(\W*)$', re.UNICODE)


def rejoin_syllables(line: str) -> str:
    """Join Vietnamese syllables that the PDF text layer split ("Gi ới thi ệu" -> "Giới thiệu")."""
    tokens = line.split(' ')
    output: list[str] = []
    for index, token in enumerate(tokens):
        left = TOKEN.match(output[-1]) if output else None
        right = TOKEN.match(token)
        if left and right and not left.group(3) and not right.group(1) and _joinable(left.group(2), right.group(2)):
            following = TOKEN.match(tokens[index + 1]) if index + 1 < len(tokens) else None
            # "Truy c ập": the lone "c" opens the next syllable, it does not close "Truy".
            if not (following and not right.group(3) and not following.group(1)
                    and not _vowel_groups(right.group(2)) and _joinable(right.group(2), following.group(2))):
                output[-1] += token
                continue
        output.append(token)
    return ' '.join(output)


VIETNAMESE_MARKS = re.compile(r'[^\x00-\x7f]')


def _is_vowel(char: str) -> bool:
    return bool(VOWEL_START.match(_syllable_shape(char)[0]))


def _vowel_groups(word: str) -> int:
    return len(re.findall(r'[aăâeêioôơuưy]+', _syllable_shape(word)[0]))


def _split_glued(word: str) -> list[str] | None:
    """Earliest cut that leaves valid syllables on both sides: "Cơchế" -> "Cơ", "chế"."""
    if is_syllable(word):
        return [word]
    for cut in range(1, len(word)):
        # Never inside a vowel run: "liệu" is one syllable, not "li", "ệ", "u".
        if _is_vowel(word[cut - 1]) and _is_vowel(word[cut]):
            continue
        if is_syllable(word[:cut]):
            rest = _split_glued(word[cut:])
            if rest:
                return [word[:cut], *rest]
    return None


def split_glued_syllables(line: str) -> str:
    """Separate Vietnamese syllables that the PDF text layer glued ("vàxửlýdữliệu" -> "và xử lý dữ liệu").

    A Vietnamese word is one syllable, so a letter run with several vowel groups and Vietnamese
    marks is several words. English words fail the syllable check and stay as they are.
    """
    def repair(match: re.Match[str]) -> str:
        word = match.group(0)
        if len(word) > 40 or _vowel_groups(word) < 2 or not VIETNAMESE_MARKS.search(word):
            return word
        pieces = _split_glued(word)
        return ' '.join(pieces) if pieces else word
    return WORD.sub(repair, line)


def needs_syllable_repair(pages: list[str]) -> bool:
    words = sum(len(page.split()) for page in pages)
    splits = sum(_bare_consonant_splits(line) for page in pages for line in page.split('\n'))
    return splits >= 5 and splits * 200 >= words


def needs_glue_repair(pages: list[str]) -> bool:
    glued = sum(
        1 for page in pages for word in WORD.findall(page)
        if _vowel_groups(word) >= 2 and VIETNAMESE_MARKS.search(word) and _split_glued(word)
    )
    return glued >= 5


def repair_vietnamese(pages: dict[int, str]) -> dict[int, str]:
    """Apply each repair only when the document shows that damage; clean slides are left as they are."""
    values = list(pages.values())
    rejoin, unglue = needs_syllable_repair(values), needs_glue_repair(values)
    if not (rejoin or unglue):
        return pages

    def repair(line: str) -> str:
        line = rejoin_syllables(line) if rejoin else line
        return split_glued_syllables(line) if unglue else line
    return {number: '\n'.join(repair(line) for line in text.split('\n')) for number, text in pages.items()}


def collapse_doubled_text(line: str) -> str:
    """Shadowed slide text is extracted twice: "Câu lệnh if Câu lệnh if", "Tp. Hồ Chí Minh Đại Học Sư Phạm Tp."."""
    length = len(line)
    for size in range(length // 2, 3, -1):
        tail = line[length - size:]
        if sum(char.isalnum() for char in tail) < 3:
            continue
        if line[length - 2 * size:length - size] == tail:
            return line[:length - size].rstrip()
        if line[length - 2 * size - 1:length - size - 1] == tail and line[length - size - 1] == ' ':
            return line[:length - size - 1].rstrip()
    # A truncated repeat of the line's own start ("Đại Học Sư Phạm Tp. Hồ Chí Minh Đại Học Sư Phạm Tp.").
    for size in range(length // 2, 7, -1):
        if line[length - size - 1] == ' ' and line.endswith(line[:size]):
            return line[:length - size - 1].rstrip()
    return line


def clean_slide_page(text: str) -> str:
    lines: list[str] = []
    for raw in GLYPH_NAMES.sub(' ', text.translate(LEGACY_LETTERS)).split('\n'):
        line = collapse_doubled_text(re.sub(r'[ \t]+', ' ', raw).strip())
        if lines and line and len(line) >= 10 and line == lines[-1]:
            continue
        lines.append(line)
    return '\n'.join(lines).strip()


CODE_LINE = re.compile(r'^(?:<|\$|//|/\*|\{|\}|#|\w+\s*\(.*\)\s*;?$)|;\s*$')
NUMBER_LINE = re.compile(r'^[\d\s./-]+$')
BULLET = re.compile(r'^[•\-–—*·o]\s*')


def slide_title_hints(
    pages: dict[int, str], running: set[str], boilerplate_key: Callable[[str], str], max_length: int = 140,
) -> list[tuple[int, str]]:
    """One hint per slide for the outline step: the title, plus the next lines on title-only slides.

    Cover and divider slides carry their topic below the course name ("Lập Trình Web / PHP – Cơ bản").
    """
    hints: list[tuple[int, str]] = []
    for number, text in pages.items():
        lines = [
            BULLET.sub('', line).strip() for line in text.split('\n')
            if line.strip() and boilerplate_key(line) not in running and not NUMBER_LINE.match(line.strip())
        ]
        lines = [line for line in lines if line and not CODE_LINE.search(line)]
        if not lines:
            continue
        hint = ' / '.join(lines[:3]) if len(lines) <= 4 else lines[0]
        hints.append((number, hint[:max_length]))
    return hints
