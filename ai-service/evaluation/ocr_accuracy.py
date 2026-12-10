"""CER/WER of page OCR (8b) against reference text.

Usage, inside the ai container (needs GEMINI_API_KEY; OCR results are cached like in ingestion):

    python -m evaluation.ocr_accuracy scan.pdf --reference-dir typed/        # typed/page-3.txt, typed/page-7.txt ...
    python -m evaluation.ocr_accuracy textbook.pdf --text-layer --pages 21 60

--reference-dir compares against text a person typed for each page (the real measurement).
--text-layer compares against the PDF's own text layer: a quick sanity check on a PDF that has one,
not a ground truth, because pypdf itself breaks words and formulas.
"""
from __future__ import annotations

import argparse
import json
import pathlib
import re
import unicodedata


def _edit_distance(reference: list[str], hypothesis: list[str]) -> int:
    """Tính khoảng cách chỉnh sửa Levenshtein giữa chuỗi tham chiếu và chuỗi dự đoán."""
    previous = list(range(len(hypothesis) + 1))
    for row, expected in enumerate(reference, start=1):
        current = [row]
        for column, actual in enumerate(hypothesis, start=1):
            current.append(min(previous[column] + 1, current[column - 1] + 1, previous[column - 1] + (expected != actual)))
        previous = current
    return previous[-1]


def error_rates(reference: str, hypothesis: str) -> dict[str, float | int]:
    """Tính tỷ lệ lỗi ký tự (CER) và lỗi từ (WER) sau khi chuẩn hóa Unicode NFC và khoảng trắng."""
    reference, hypothesis = (' '.join(unicodedata.normalize('NFC', value).split()) for value in (reference, hypothesis))
    words = reference.split()
    return {
        'cer': _edit_distance(list(reference), list(hypothesis)) / max(1, len(reference)),
        'wer': _edit_distance(words, hypothesis.split()) / max(1, len(words)),
        'characters': len(reference),
        'words': len(words),
    }


def main() -> None:
    """Đo độ chính xác OCR của tệp PDF so với văn bản gõ tay hoặc lớp text có sẵn."""
    from pypdf import PdfReader

    from app.services import ocr

    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('pdf', type=pathlib.Path)
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument('--reference-dir', type=pathlib.Path, help='folder of page-<n>.txt typed by a person')
    source.add_argument('--text-layer', action='store_true', help="compare against the PDF's own text layer")
    parser.add_argument('--pages', type=int, nargs='*', help='1-based page numbers (default: every reference file)')
    parser.add_argument('--output', type=pathlib.Path, help='write the JSON report here')
    arguments = parser.parse_args()

    content = arguments.pdf.read_bytes()
    if arguments.text_layer:
        reader = PdfReader(arguments.pdf)
        references = {number: reader.pages[number - 1].extract_text() or '' for number in (arguments.pages or [])}
    else:
        references = {
            int(re.search(r'(\d+)', path.stem).group(1)): path.read_text(encoding='utf-8')
            for path in sorted(arguments.reference_dir.glob('page-*.txt'))
        }
        if arguments.pages:
            references = {number: references[number] for number in arguments.pages}
    if not references:
        parser.error('no pages to compare: pass --pages or add page-<n>.txt files')

    images = ocr.render_pages(content, sorted(references))
    pages = [{'page': number, **error_rates(references[number], ocr.read_image(images[number]))} for number in sorted(references)]
    characters, words = (sum(page[key] for page in pages) for key in ('characters', 'words'))
    report = {
        'pdf': arguments.pdf.name,
        'reference': 'text_layer' if arguments.text_layer else 'typed',
        'pages': pages,
        # Weighted by page length, so a near-empty page does not dominate the average.
        'cer': sum(page['cer'] * page['characters'] for page in pages) / max(1, characters),
        'wer': sum(page['wer'] * page['words'] for page in pages) / max(1, words),
    }
    text = json.dumps(report, ensure_ascii=False, indent=2)
    if arguments.output:
        arguments.output.write_text(text, encoding='utf-8')
    print(text)


if __name__ == '__main__':
    main()
