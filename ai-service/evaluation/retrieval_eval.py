"""Retrieval quality on the ground-truth questions (S3a): Hit@k and MRR, plus the topic guard on off-topic rows.

Documents are found by `document_file` (a fragment of the uploaded file name), not by database ids, so
the same CSV works on a laptop and on the deployed server. Run inside the Docker network with the current
source mounted (read-only against Chroma; one embedding call per question, plus one Gemini judge call per
question unless --no-guard):

    docker run --rm --network flts_default --env-file .env -e CHROMA_HOST=chroma -e CHROMA_PORT=8000 \
        -v "<repo>/ai-service:/app" -w /app flts-ai python -m evaluation.retrieval_eval

On the server use the network of the production project (flts-prod_default) and its .env.production.
Writes evaluation/results/retrieval_<date>.json and prints a summary.
"""
from __future__ import annotations

import argparse
import csv
import json
import sys
import time
import unicodedata
from datetime import date
from pathlib import Path
from typing import Any

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app import config  # noqa: E402
from app.schemas.retrieval import SearchRequest  # noqa: E402
from app.services import retrieval, topic_guard, vector_store  # noqa: E402

ROOT = Path(__file__).resolve().parent
CUTOFFS = (1, 3, 5, 10)


def _key(value: str) -> str:
    """Chuẩn hóa chuỗi theo Unicode NFC và chữ thường để so khớp tên tệp không phân biệt hoa thường."""
    return unicodedata.normalize('NFC', value).casefold()


def locate(fragments: set[str], metadatas: list[dict[str, Any]], chosen: set[int] = frozenset()) -> dict[str, tuple[int, int, str]]:
    """Ánh xạ đoạn tên tệp sang (course_id, document_id, tên tệp) trong metadata của Chroma."""
    found: dict[str, tuple[int, int, str]] = {}
    for fragment in fragments:
        matches = {
            (int(m['course_id']), int(m['document_id']), str(m.get('document_name', '')))
            for m in metadatas if _key(fragment) in _key(str(m.get('document_name', '')))
        }
        if len(matches) > 1 and len(picked := {m for m in matches if m[1] in chosen}) == 1:
            matches = picked
        if len(matches) > 1:
            names = '; '.join(f'doc {d} "{n}"' for _, d, n in sorted(matches))
            raise SystemExit(f'"{fragment}" matches several documents ({names}). Pick one with --document <id>.')
        if matches:
            found[fragment] = matches.pop()
    return found


def first_hit_rank(hits: list[dict[str, Any]], document_id: int, pages: set[int]) -> int | None:
    """Trả về thứ hạng (từ 1) của đoạn truy xuất đầu tiên đúng tài liệu và chứa trang đáp án."""
    for rank, hit in enumerate(hits, start=1):
        if int(hit.get('document_id', -1)) != document_id:
            continue
        start, end = int(hit.get('page_start') or -1), int(hit.get('page_end') or -1)
        if start > 0 and any(start <= page <= max(start, end) for page in pages):
            return rank
    return None


def summarize(rows: list[dict[str, Any]]) -> dict[str, Any]:
    """Tính Hit@k, MRR@10 theo tệp/loại/độ khó và tỷ lệ chặn của topic guard."""
    answerable = [row for row in rows if row['type'] != 'off_topic']

    def score(group: list[dict[str, Any]]) -> dict[str, Any]:
        """Tính các chỉ số Hit@k và MRR@10 cho một nhóm câu hỏi."""
        if not group:
            return {'n': 0}
        result: dict[str, Any] = {'n': len(group)}
        for k in CUTOFFS:
            result[f'hit@{k}'] = round(sum(1 for row in group if row['rank'] and row['rank'] <= k) / len(group), 3)
        result['mrr@10'] = round(sum(1 / row['rank'] for row in group if row['rank']) / len(group), 3)
        return result

    summary: dict[str, Any] = {'overall': score(answerable)}
    for field in ('file', 'type', 'difficulty'):
        summary[f'by_{field}'] = {
            value: score([row for row in answerable if row[field] == value])
            for value in sorted({row[field] for row in answerable})
        }
    judged = [row for row in rows if row.get('guard') is not None]
    off = [row for row in judged if row['type'] == 'off_topic']
    on = [row for row in judged if row['type'] != 'off_topic']
    if judged:
        summary['guard'] = {
            'off_topic_blocked': f"{sum(row['guard'] == 'none' for row in off)}/{len(off)}",
            'on_topic_wrongly_blocked': f"{sum(row['guard'] == 'none' for row in on)}/{len(on)}",
        }
    return summary


def with_retry(function, *args, attempts: int = 4, **kwargs):
    """Thực thi hàm với cơ chế thử lại khi gặp lỗi tạm thời (như 429/503)."""
    for attempt in range(attempts):
        try:
            return function(*args, **kwargs)
        except Exception as exc:  # noqa: BLE001 - a measurement should survive transient 429/503
            if attempt + 1 == attempts:
                raise
            print(f'  retry in {20 * (attempt + 1)}s after {type(exc).__name__}: {str(exc)[:120]}', flush=True)
            time.sleep(20 * (attempt + 1))


def read_questions(paths: list[Path]) -> list[dict[str, Any]]:
    """Đọc danh sách câu hỏi kiểm thử từ các tệp CSV kèm tên tệp nguồn."""
    rows = []
    for path in paths:
        with path.open(encoding='utf-8-sig', newline='') as handle:
            for row in csv.DictReader(handle):
                rows.append({**row, 'file': path.stem})
    return rows


def main() -> None:
    """Chạy đánh giá chất lượng truy xuất (Hit@k, MRR@10) và topic guard, rồi lưu báo cáo JSON."""
    parser = argparse.ArgumentParser()
    parser.add_argument('files', nargs='*', help='Question CSVs (default: every file in evaluation/questions).')
    parser.add_argument('--top-k', type=int, default=10)
    parser.add_argument('--no-guard', action='store_true', help='Skip the topic guard (no Gemini judge calls).')
    parser.add_argument('--document', type=int, action='append', default=[], metavar='ID',
                        help='Document id to use when a document_file matches several uploads of the same file (repeatable).')
    parser.add_argument('--verified-only', action='store_true', help='Only rows a reviewer marked in `verified`.')
    args = parser.parse_args()

    paths = [Path(p) for p in args.files] or sorted((ROOT / 'questions').glob('*.csv'))
    questions = read_questions(paths)
    if args.verified_only:
        questions = [row for row in questions if row['verified'].strip()]
    metadatas = vector_store.chroma_collection().get(include=['metadatas'])['metadatas']
    located = locate({row['document_file'] for row in questions if row['document_file']}, metadatas, set(args.document))
    missing = sorted({row['document_file'] for row in questions if row['document_file'] and row['document_file'] not in located})
    for fragment in missing:
        print(f'! no processed document matches "{fragment}"; its questions are skipped', flush=True)
    # Off-topic rows have no document: they are asked in the course of the other questions in the same file.
    course_of_file = {row['file']: located[row['document_file']][0] for row in questions if row['document_file'] in located}

    results = []
    for row in questions:
        if row['document_file'] in missing or row['file'] not in course_of_file:
            continue
        course_id = course_of_file[row['file']]
        retrieved = with_retry(retrieval.search_collection, SearchRequest(course_id=course_id, query=row['question'], top_k=args.top_k))
        hits = retrieved.get('hits', retrieved['matches'])
        result = {
            'id': row['id'], 'file': row['file'], 'type': row['type'], 'difficulty': row['difficulty'],
            'question': row['question'], 'answer_pages': row['answer_pages'],
            'retrieved': [f"doc {h.get('document_id')} p{h.get('page_start')}-{h.get('page_end')}" for h in hits],
            'rank': None, 'guard': None,
        }
        if row['type'] != 'off_topic':
            document_id = located[row['document_file']][1]
            pages = {int(page) for page in row['answer_pages'].split(';') if page.strip()}
            result['rank'] = first_hit_rank(hits, document_id, pages)
        if not args.no_guard:
            result['guard'] = with_retry(topic_guard.assess_topic, row['question'], hits)['topic_supported']
        results.append(result)
        mark = 'off' if row['type'] == 'off_topic' else (f"#{result['rank']}" if result['rank'] else 'miss')
        print(f"  {row['id']:8} {mark:5} guard={result['guard']}  {row['question'][:70]}", flush=True)

    summary = summarize(results)
    output = ROOT / 'results' / f'retrieval_{date.today().isoformat()}.json'
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps({
        'date': date.today().isoformat(), 'embedding_model': config.EMBEDDING_MODEL,
        'generation_model': config.GENERATION_MODEL, 'chunking_mode': config.CHUNKING_MODE, 'top_k': args.top_k,
        'documents': {fragment: {'course_id': c, 'document_id': d, 'name': n} for fragment, (c, d, n) in located.items()},
        'summary': summary, 'rows': results,
    }, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps(summary, ensure_ascii=False, indent=2))
    misses = [r for r in results if r['type'] != 'off_topic' and not r['rank']]
    if misses:
        print('\nMisses (answer page not in the top results):')
        for r in misses:
            print(f"  {r['id']:8} pages {r['answer_pages']:12} got {', '.join(r['retrieved'][:3])}  {r['question'][:60]}")
    print(f'written {output}')


if __name__ == '__main__':
    main()
