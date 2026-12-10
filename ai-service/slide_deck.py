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
# "nh"/"ch" close only front vowels ("anh", "ếch", "uỳnh"); "ng"/"c" never close ê, i, y or ơ.
PALATAL_NUCLEI = r'(?:oa|uy|uê|a|ê|i|y)'
VELAR_NUCLEI = r'(?:iê|yê|uô|ươ|oa|oă|uâ|oo|a|ă|â|e|o|ô|u|ư)'
SYLLABLE = re.compile(
    rf'^{INITIAL}(?:{OPEN_NUCLEI}|{PALATAL_NUCLEI}(?:nh|ch)|{VELAR_NUCLEI}(?:ng|c)|{CLOSED_NUCLEI}(?:m|n|p|t)?)$'
)
# Seed counts for choosing between two valid cuts ("góc ở" or "gó cở"); the document adds its own.
COMMON_SYLLABLES = (
    'của và các là có được trong một những cho với không người này đã khi để từ theo học về đến ra ở '
    'nhiều cũng như thì nào sẽ đó tại hay hoặc vào sau trên dưới giữa bằng nên vì nhưng gọi góc cạnh '
    'môn văn thiên hiện ứng dụng sinh viên kiến thức cơ bản nội dung mục tiêu phần chương bài số đo'
).split()
VOWEL_START = re.compile(r'^[aăâeêioôơuưy]')
FINAL_FRAGMENT = {'ng', 'nh', 'ch', 'c', 'm', 'n', 'p', 't'}
# Words that really start with a vowel; "có ai" or "cho anh" must not become one syllable.
STANDALONE_VOWEL_WORDS = {
    'ai', 'anh', 'an', 'ăn', 'âm', 'ảnh', 'áo', 'ấy', 'em', 'êm', 'ích', 'im', 'ít', 'ở', 'ông', 'ơi',
    'ổn', 'ốm', 'ưa', 'ước', 'uống', 'ưu', 'ý', 'yêu', 'ủy', 'ứng', 'ưng', 'ẩn', 'ấn', 'ép', 'út', 'oán',
}
WORD = re.compile(r'[^\W\d_]+', re.UNICODE)


def _syllable_shape(word: str) -> tuple[str, int]:
    """Tách từ thành dạng không dấu thanh (chữ thường) và số lượng dấu thanh mang theo."""
    decomposed = unicodedata.normalize('NFD', word.lower())
    tones = sum(char in TONE_MARKS for char in decomposed)
    bare = unicodedata.normalize('NFC', ''.join(char for char in decomposed if char not in TONE_MARKS))
    return bare, tones


def is_syllable(word: str) -> bool:
    """Kiểm tra một từ có phải âm tiết tiếng Việt hợp lệ (tối đa 1 dấu thanh) hay không."""
    bare, tones = _syllable_shape(word)
    return tones <= 1 and bool(SYLLABLE.match(bare))


def _joinable(left: str, right: str) -> bool:
    """Kiểm tra hai mảnh chữ đứng cạnh nhau có thể ghép lại thành một âm tiết tiếng Việt hợp lệ không."""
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
    """Đếm số lỗi tách phụ âm đầu khỏi vần (ví dụ 'H ọc') trong một đoạn văn bản."""
    words = text.split(' ')
    return sum(
        1 for left, right in zip(words, words[1:])
        if WORD.fullmatch(left) and WORD.fullmatch(right) and not re.search(r'[aăâeêioôơuưy]', _syllable_shape(left)[0])
        and _joinable(left, right)
    )


TOKEN = re.compile(r'^(\W*)([^\W\d_]+)(\W*)$', re.UNICODE)


def rejoin_syllables(line: str) -> str:
    """Ghép lại các âm tiết tiếng Việt bị lớp text PDF tách rời bằng khoảng trắng."""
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


def _vowel_groups(word: str) -> int:
    """Đếm số cụm nguyên âm trong một từ để phát hiện các từ tiếng Việt bị dính liền."""
    return len(re.findall(r'[aăâeêioôơuưy]+', _syllable_shape(word)[0]))


MAX_SYLLABLE_LETTERS = 8
LABEL = re.compile(r'[A-Z]{1,4}')   # geometry labels glued to words: "AL", "ABC", "TOK"
NAME = re.compile(r'[A-Z][a-z]+')   # names and English words: "Ptolomy", "Galileo", "Email"


def _well_cased(piece: str) -> bool:
    """Kiểm tra mảnh tách từ có kiểu viết hoa/thường nhất quán (thường, HOA hoặc Viết Hoa Đầu)."""
    return piece.islower() or piece.isupper() or piece[:1].isupper() and piece[1:].islower()


def _split_glued(word: str, counts: dict[str, int] | None = None) -> list[str] | None:
    """Tìm cách tách tối ưu (quy hoạch động) một chuỗi dính liền thành các âm tiết, nhãn hoặc tên riêng."""
    counts = counts or {}
    length = len(word)
    best: list[tuple[float, int] | None] = [None] * (length + 1)
    best[length] = (0.0, length)
    for start in range(length - 1, -1, -1):
        options: list[tuple[float, int]] = []
        for end in range(start + 1, min(length, start + MAX_SYLLABLE_LETTERS) + 1):
            piece = word[start:end]
            if best[end] is not None and _well_cased(piece) and is_syllable(piece):
                options.append((1.5 - .5 * min(1.0, counts.get(piece.lower(), 0) / 3) + best[end][0], end))
        for pattern, cost, shortest in ((LABEL, 1.7, 1), (NAME, 2.0, 3)):
            run = pattern.match(word, start)
            for end in range(start + shortest, run.end() + 1 if run else start):
                if best[end] is not None:
                    options.append((cost + best[end][0], end))
        if options:
            best[start] = min(options, key=lambda option: (option[0], option[1]))
    if best[0] is None:
        return None
    pieces, start = [], 0
    while start < length:
        end = best[start][1]
        pieces.append(word[start:end])
        start = end
    return pieces


def syllable_counts(pages: list[str]) -> dict[str, int]:
    """Đếm tần suất xuất hiện của các âm tiết đơn lẻ trong tài liệu để ưu tiên tách từ dính chính xác."""
    counts = {syllable: 3 for syllable in COMMON_SYLLABLES}
    for page in pages:
        for token in page.split():
            token = token.strip('.,;:!?()[]"“”\'').lower()
            if token and is_syllable(token):
                counts[token] = counts.get(token, 0) + 1
    return counts


def split_glued_syllables(line: str, counts: dict[str, int] | None = None) -> str:
    """Tách các từ tiếng Việt bị lớp text PDF dính liền nhau thành từng âm tiết có dấu cách."""
    def repair(match: re.Match[str]) -> str:
        """Tách một token dài bị dính âm tiết nếu đủ điều kiện và giữ nguyên từ tiếng Anh."""
        word = match.group(0)
        if len(word) > 400 or _vowel_groups(word) < 2 or not VIETNAMESE_MARKS.search(word):
            return word
        pieces = _split_glued(word, counts)
        return ' '.join(pieces) if pieces else word
    return WORD.sub(repair, line)


def needs_syllable_repair(pages: list[str]) -> bool:
    """Xác định bộ slide có bị lỗi tách rời âm tiết đáng kể để bật bước ghép âm tiết hay không."""
    words = sum(len(page.split()) for page in pages)
    splits = sum(_bare_consonant_splits(line) for page in pages for line in page.split('\n'))
    return splits >= 5 and splits * 200 >= words


def needs_glue_repair(pages: list[str]) -> bool:
    """Xác định bộ slide có bị lỗi dính liền nhiều âm tiết tiếng Việt để bật bước tách từ hay không."""
    glued = sum(
        1 for page in pages for word in WORD.findall(page)
        if _vowel_groups(word) >= 2 and VIETNAMESE_MARKS.search(word) and len(word) <= 400 and _split_glued(word)
    )
    return glued >= 5


def repair_vietnamese(pages: dict[int, str]) -> dict[int, str]:
    """Tự động phát hiện và sửa lỗi tách/dính âm tiết tiếng Việt trên các trang slide khi cần."""
    values = list(pages.values())
    rejoin, unglue = needs_syllable_repair(values), needs_glue_repair(values)
    if not (rejoin or unglue):
        return pages

    counts = syllable_counts(values) if unglue else {}

    def repair(line: str) -> str:
        """Áp dụng ghép và tách âm tiết cho một dòng văn bản slide."""
        line = rejoin_syllables(line) if rejoin else line
        return split_glued_syllables(line, counts) if unglue else line
    return {number: '\n'.join(repair(line) for line in text.split('\n')) for number, text in pages.items()}


def collapse_doubled_text(line: str) -> str:
    """Loại bỏ phần chữ bị lặp đôi ở cuối dòng do hiệu ứng đổ bóng trong slide PDF."""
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


# VNI fonts store a Vietnamese letter as a base vowel plus a Latin-1 mark character ("aø" = "à",
# "oâ" = "ô", "aê" = "ă"); "ô" alone is "ơ" and "ö" is "ư". Text copied from them reads "MAËT TRÔØI".
GRAVE, ACUTE, HOOK, TILDE, DOT, CIRCUMFLEX, BREVE = '̀', '́', '̉', '̃', '̣', '̂', '̆'
VNI_MARKS: dict[str, tuple[str, str]] = {}
for _marks, _shape in (('ùøûõï', ''), ('âáàåãä', CIRCUMFLEX), ('êéèúüë', BREVE)):
    for _char, _tone in zip(_marks, ('', ACUTE, GRAVE, HOOK, TILDE, DOT) if _shape else (ACUTE, GRAVE, HOOK, TILDE, DOT)):
        VNI_MARKS[_char] = VNI_MARKS[_char.upper()] = (_shape, _tone)
VNI_LETTERS = {'ô': 'ơ', 'Ô': 'Ơ', 'ö': 'ư', 'Ö': 'Ư', 'ñ': 'đ', 'Ñ': 'Đ', 'æ': 'ỉ', 'Æ': 'Ỉ', 'ó': 'ĩ', 'Ó': 'Ĩ', 'ò': 'ị', 'Ò': 'Ị'}
# Marks that Unicode Vietnamese never uses, so a page with several of them is VNI.
VNI_SIGNATURE = re.compile('[øöûïëåäæØÖÛÏËÅÄÆ]')


def _vni_word(word: str) -> str:
    """Chuyển đổi một từ mã hóa theo bảng mã VNI sang Unicode dựng sẵn (NFC)."""
    letters: list[str] = []
    for char in word:
        shape, tone = VNI_MARKS.get(char, (None, None))
        base = letters[-1].lower() if letters else ''
        fits = shape == '' and base in 'aeiouyơư' or shape == CIRCUMFLEX and base in 'aeo' or shape == BREVE and base == 'a'
        if shape is not None and base and fits:
            letters[-1] = unicodedata.normalize('NFC', letters[-1] + shape + tone)
        else:
            letters.append(VNI_LETTERS.get(char, char))
    return ''.join(letters)


def convert_vni(text: str) -> str:
    """Chuyển đổi các từ mã hóa VNI sang Unicode trên trang dùng font VNI mà giữ nguyên từ Unicode sẵn."""
    if len(VNI_SIGNATURE.findall(text)) < 3:
        return text
    return WORD.sub(
        lambda match: _vni_word(match.group(0))
        if VNI_SIGNATURE.search(match.group(0)) or not is_syllable(match.group(0)) else match.group(0),
        text,
    )


def clean_slide_page(text: str) -> str:
    """Làm sạch nội dung một trang slide: sửa mã VNI, bỏ ký tự glyph bullet và xóa dòng lặp bóng."""
    lines: list[str] = []
    for raw in GLYPH_NAMES.sub(' ', convert_vni(text).translate(LEGACY_LETTERS)).split('\n'):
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
    """Trích xuất gợi ý tiêu đề ngắn gọn cho từng trang slide để phục vụ bước lập dàn ý chương/mục."""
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
