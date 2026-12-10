"""Human grading of generated learning objects (S3a). Standard library only, so it runs on any computer.

1. Export the learning objects to grade (read-only):
       docker compose exec -T api php artisan evaluation:export-learning-objects 112 113 114 > learning-objects.json
2. Make one set of sheets per grader (every grader gets the same items):
       python ai-service/evaluation/grading_eval.py sheets learning-objects.json --graders Vuong Khoa
   -> ai-service/evaluation/grading/sheets/<grader>/{quiz,flashcard,slide,mindmap}.csv
3. Graders type a score 1–5 under every criterion column (and a comment when a score is below 3),
   save as "CSV UTF-8" and send the files back; put them back in the same folders.
4. Summarize:
       python ai-service/evaluation/grading_eval.py summary ai-service/evaluation/grading/sheets
   -> mean per type and criterion, agreement between graders, low scores; also results/grading_<date>.json
"""
from __future__ import annotations

import argparse
import csv
import json
import re
import sys
from collections import defaultdict
from datetime import date
from pathlib import Path
from statistics import mean
from typing import Any

ROOT = Path(__file__).resolve().parent
TYPES = ('quiz', 'flashcard', 'slide', 'mindmap')
FIXED = ['Mã học liệu', 'Chủ đề', 'Mục', 'Nội dung', 'Trang nguồn']
COMMENT = 'Nhận xét (bắt buộc khi có điểm dưới 3)'
CRITERION = re.compile(r'\[([a-z_]+)\]\s*$')


def load_rubric(path: Path = ROOT / 'grading' / 'rubric.csv') -> dict[str, list[tuple[str, str]]]:
    """Đọc bảng tiêu chí chấm điểm (rubric) từ tệp CSV theo từng loại học liệu."""
    rubric: dict[str, list[tuple[str, str]]] = defaultdict(list)
    with path.open(encoding='utf-8-sig', newline='') as handle:
        for row in csv.DictReader(handle):
            rubric[row['type']].append((row['criterion'], row['label']))
    return rubric


def _pages(citations: list[dict[str, Any]]) -> str:
    """Định dạng danh sách trang nguồn từ trích dẫn, kèm tên tệp nếu có nhiều PDF."""
    several = len({c.get('document_name') for c in citations or []}) > 1
    pages: list[str] = []
    for citation in citations or []:
        locator = str(citation.get('source_locator') or '').replace('pages ', '').replace('page ', '')
        if several:
            locator = f"{str(citation.get('document_name') or '')[:40]} tr.{locator}"
        if locator and locator not in pages:
            pages.append(locator)
    return '; '.join(pages)


def _outline(node: dict[str, Any], depth: int = 0) -> list[str]:
    """Chuyển cây sơ đồ tư duy thành danh sách dòng văn bản thụt lề theo cấp độ."""
    lines = [('  ' * depth) + '- ' + str(node.get('label', ''))]
    for child in node.get('children') or []:
        lines += _outline(child, depth + 1)
    return lines


def items(learning_object: dict[str, Any]) -> list[tuple[str, str, str]]:
    """Trích xuất các dòng (mục, nội dung, trang nguồn) để người chấm cho điểm học liệu."""
    payload, kind = learning_object.get('payload') or {}, learning_object['type']
    if kind == 'quiz':
        rows = []
        for number, question in enumerate(payload.get('questions') or [], start=1):
            options = [f"{'ABCDEFGH'[i]}. {option.get('option_text', '')}{'  ✓ (đáp án đúng)' if option.get('is_correct') else ''}"
                       for i, option in enumerate(question.get('options') or [])]
            text = '\n'.join([str(question.get('question_text', '')), *options, f"Giải thích: {question.get('explanation') or ''}"])
            rows.append((f'Q{number}', text, _pages(question.get('citations'))))
        return rows
    if kind == 'flashcard':
        return [(f'C{number}', f"Mặt trước: {card.get('front', '')}\nMặt sau: {card.get('back', '')}", _pages(card.get('citations')))
                for number, card in enumerate(payload.get('cards') or [], start=1)]
    if kind == 'slide':
        slides = payload.get('slides') or []
        text = '\n'.join(f"S{s.get('slide_number', i)}. {s.get('title', '')}: " + '; '.join(s.get('bullet_points') or [])
                         for i, s in enumerate(slides, start=1))
        return [('all', text, _pages([c for s in slides for c in s.get('citations') or []]))]
    if kind == 'mindmap':
        root = payload.get('root') or {}
        citations: list[dict[str, Any]] = []
        stack = [root]
        while stack:
            node = stack.pop()
            citations += node.get('citations') or []
            stack += node.get('children') or []
        return [('all', '\n'.join(_outline(root)), _pages(citations))]
    return []


def make_sheets(export: list[dict[str, Any]], graders: list[str], out: Path, rubric: dict[str, list[tuple[str, str]]]) -> list[Path]:
    """Tạo các tệp phiếu chấm CSV UTF-8 theo từng người chấm và loại học liệu."""
    written = []
    for grader in graders:
        for kind in TYPES:
            objects = [lo for lo in export if lo['type'] == kind]
            if not objects:
                continue
            header = FIXED + [f'{label} [{key}]' for key, label in rubric[kind]] + [COMMENT]
            path = out / grader / f'{kind}.csv'
            path.parent.mkdir(parents=True, exist_ok=True)
            with path.open('w', encoding='utf-8-sig', newline='') as handle:
                writer = csv.writer(handle, lineterminator='\n')
                writer.writerow(header)
                for lo in objects:
                    for item, content, pages in items(lo):
                        writer.writerow([lo['id'], lo.get('topic') or lo.get('title') or '', item, content, pages]
                                        + [''] * len(rubric[kind]) + [''])
            written.append(path)
    return written


def read_scores(paths: list[Path]) -> tuple[list[dict[str, Any]], list[str]]:
    """Đọc điểm từ các phiếu chấm CSV và liệt kê các lỗi thiếu điểm, sai giá trị hoặc thiếu nhận xét."""
    scores, problems = [], []
    for path in paths:
        grader, kind = path.parent.name, path.stem
        with path.open(encoding='utf-8-sig', newline='') as handle:
            sample = handle.read(4096)
            handle.seek(0)
            # Excel with Vietnamese regional settings may save with ";" between columns.
            delimiter = ';' if sample.splitlines()[0].count(';') > sample.splitlines()[0].count(',') else ','
            for line, row in enumerate(csv.DictReader(handle, delimiter=delimiter), start=2):
                where = f'{grader}/{kind}.csv dòng {line} ({row.get("Mã học liệu")} {row.get("Mục")})'
                low = False
                for column, value in row.items():
                    match = CRITERION.search(column or '')
                    if not match:
                        continue
                    value = (value or '').strip()
                    if not value:
                        problems.append(f'{where}: thiếu điểm "{column}"')
                        continue
                    if value not in {'1', '2', '3', '4', '5'}:
                        problems.append(f'{where}: điểm "{value}" ở "{column}" không phải số 1–5')
                        continue
                    low = low or int(value) < 3
                    scores.append({'grader': grader, 'type': kind, 'learning_object_id': row['Mã học liệu'],
                                   'item': row['Mục'], 'criterion': match.group(1), 'score': int(value),
                                   'comment': (row.get(COMMENT) or '').strip()})
                if low and not (row.get(COMMENT) or '').strip():
                    problems.append(f'{where}: có điểm dưới 3 nhưng chưa ghi nhận xét')
    return scores, problems


def summarize(scores: list[dict[str, Any]]) -> dict[str, Any]:
    """Tính điểm trung bình theo loại học liệu, tiêu chí, người chấm và độ đồng thuận."""
    by_criterion: dict[tuple[str, str], list[int]] = defaultdict(list)
    by_grader: dict[str, list[int]] = defaultdict(list)
    cells: dict[tuple, dict[str, int]] = defaultdict(dict)
    for s in scores:
        by_criterion[(s['type'], s['criterion'])].append(s['score'])
        by_grader[s['grader']].append(s['score'])
        cells[(s['type'], s['learning_object_id'], s['item'], s['criterion'])][s['grader']] = s['score']
    pairs = [(a, b) for graded in cells.values() if len(graded) >= 2
             for i, a in enumerate(list(graded.values())) for b in list(graded.values())[i + 1:]]
    summary: dict[str, Any] = {
        'by_type': {
            kind: {criterion: {'mean': round(mean(values), 2), 'n': len(values)}
                   for (k, criterion), values in sorted(by_criterion.items()) if k == kind}
            for kind in TYPES if any(k == kind for k, _ in by_criterion)
        },
        'by_grader': {grader: {'mean': round(mean(values), 2), 'n': len(values)} for grader, values in sorted(by_grader.items())},
    }
    if pairs:
        summary['agreement'] = {
            'pairs': len(pairs),
            'exact': round(sum(a == b for a, b in pairs) / len(pairs), 3),
            'within_1': round(sum(abs(a - b) <= 1 for a, b in pairs) / len(pairs), 3),
        }
    summary['low_scores'] = [s for s in scores if s['score'] < 3]
    return summary


def read_export(path: Path) -> list[dict[str, Any]]:
    """Đọc dữ liệu học liệu xuất ra từ JSON, tự xử lý mã hóa UTF-16 hoặc UTF-8."""
    raw = path.read_bytes()
    # PowerShell 5.1 `>` writes UTF-16; Git Bash and Linux write UTF-8.
    return json.loads(raw.decode('utf-16') if raw[:2] in (b'\xff\xfe', b'\xfe\xff') else raw.decode('utf-8-sig'))


def main() -> None:
    """Điểm vào CLI hỗ trợ tạo phiếu chấm (`sheets`) và tổng hợp kết quả (`summary`)."""
    # A Windows console defaults to cp1252 and cannot print Vietnamese.
    if hasattr(sys.stdout, 'reconfigure'):
        sys.stdout.reconfigure(encoding='utf-8')
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest='command', required=True)
    sheets = sub.add_parser('sheets', help='make grading sheets from an export')
    sheets.add_argument('export', type=Path)
    sheets.add_argument('--graders', nargs='+', required=True)
    sheets.add_argument('--out', type=Path, default=ROOT / 'grading' / 'sheets')
    summary_parser = sub.add_parser('summary', help='summarize filled sheets')
    summary_parser.add_argument('paths', nargs='+', type=Path, help='sheet files or folders')
    args = parser.parse_args()

    if args.command == 'sheets':
        export = read_export(args.export)
        for path in make_sheets(export, args.graders, args.out, load_rubric()):
            print(f'written {path}')
        return

    files = sorted(f for p in args.paths for f in (p.rglob('*.csv') if p.is_dir() else [p]))
    scores, problems = read_scores(files)
    summary = summarize(scores)
    output = ROOT / 'results' / f'grading_{date.today().isoformat()}.json'
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps({'summary': summary, 'problems': problems, 'scores': scores}, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps({k: v for k, v in summary.items() if k != 'low_scores'}, ensure_ascii=False, indent=2))
    print(f"\n{len(summary['low_scores'])} điểm dưới 3; {len(problems)} chỗ cần sửa trong phiếu.")
    for problem in problems[:30]:
        print('  ! ' + problem)
    print(f'written {output}')


if __name__ == '__main__':
    main()
