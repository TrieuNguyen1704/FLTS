"""Measure the topic guard on real course documents.

Run inside the Docker network with the current source mounted (read-only against Chroma; it
spends one embedding call per topic and up to two Gemini judge calls per topic):

    docker run --rm --network flts_default --env-file .env -e CHROMA_HOST=chroma -e CHROMA_PORT=8000 \
        -v "<repo>/ai-service:/app" -w /app flts-ai python evaluation/calibrate_topic_guard.py

Writes evaluation/results/topic_guard_calibration_<date>.json and prints a summary. The raw best
similarity per topic is recorded independently of the configured threshold, so the threshold can be
re-derived from the result file.
"""
from __future__ import annotations

import argparse
import json
import sys
import time
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from app import config  # noqa: E402
from app.generators import document_outline  # noqa: E402
from app.schemas.retrieval import SearchRequest  # noqa: E402
from app.services import retrieval, topic_guard, vector_store  # noqa: E402

ROOT = Path(__file__).resolve().parent


def locate_documents(courses: list[dict]) -> dict[str, tuple[int, int, str]]:
    """Tìm course_id, document_id và tên tài liệu trong Chroma theo từ khóa tên tệp."""
    metadatas = vector_store.chroma_collection().get(include=['metadatas'])['metadatas']
    found: dict[str, tuple[int, int, str]] = {}
    for course in courses:
        for metadata in metadatas:
            if course['document_name_contains'] in str(metadata.get('document_name', '')):
                found[course['key']] = (int(metadata['course_id']), int(metadata['document_id']), metadata['document_name'])
                break
    return found


def with_retry(function, *args, attempts: int = 4, **kwargs):
    """Thực thi hàm với cơ chế thử lại khi gặp lỗi tạm thời (như 429/503)."""
    for attempt in range(attempts):
        try:
            return function(*args, **kwargs)
        except Exception as exc:  # noqa: BLE001 - calibration should survive transient 429/503
            if attempt + 1 == attempts:
                raise
            delay = 20 * (attempt + 1)
            print(f'  retry in {delay}s after {type(exc).__name__}: {str(exc)[:120]}', flush=True)
            time.sleep(delay)


def summarize(rows: list[dict], judged: bool) -> dict:
    """Tổng hợp độ tương đồng vector theo ngưỡng và kết quả đánh giá của topic guard."""
    on = sorted(row['best_similarity'] for row in rows if row['label'] == 'on_topic')
    off = sorted(row['best_similarity'] for row in rows if row['label'] == 'off_topic')
    sweep = []
    for step in range(30, 91):
        threshold = step / 100
        sweep.append({
            'threshold': threshold,
            'on_topic_passed': sum(value >= threshold for value in on),
            'off_topic_rejected': sum(value < threshold for value in off),
        })
    summary = {
        'on_topic_count': len(on), 'off_topic_count': len(off),
        'on_topic_similarity_min': on[0] if on else None, 'on_topic_similarity_max': on[-1] if on else None,
        'off_topic_similarity_min': off[0] if off else None, 'off_topic_similarity_max': off[-1] if off else None,
        'legacy_threshold_0_45_rejected_off_topic': sum(row['best_legacy_score'] < 0.45 for row in rows if row['label'] == 'off_topic'),
        'threshold_sweep': sweep,
    }
    if judged:
        floor = config.TOPIC_MIN_SIMILARITY
        for scope in ('topic', 'whole_document'):
            for label in ('on_topic', 'off_topic', 'out_of_processed_scope', 'borderline', 'generic_label'):
                subset = [row for row in rows if row['label'] == label]
                summary[f'{scope}:{label}'] = {
                    'count': len(subset),
                    'judge_none': sum(row[f'judge_{scope}'] == 'none' for row in subset),
                    'judge_partial': sum(row[f'judge_{scope}'] == 'partial' for row in subset),
                    'judge_full': sum(row[f'judge_{scope}'] == 'full' for row in subset),
                    'judge_missing': sum(row[f'judge_{scope}'] is None for row in subset),
                    # What the guard does: reject below the vector floor, otherwise follow the judge.
                    'guard_rejected': sum(
                        row['best_similarity'] < floor or row[f'judge_{scope}'] == 'none' for row in subset
                    ),
                }
    return summary


def main() -> None:
    """Chạy hiệu chuẩn topic guard trên bộ dữ liệu hoặc tính lại tóm tắt từ kết quả cũ."""
    parser = argparse.ArgumentParser()
    parser.add_argument('--set', default=str(ROOT / 'topic_guard_set.json'))
    parser.add_argument('--no-judge', action='store_true', help='Only measure vector similarity.')
    parser.add_argument('--top-k', type=int, default=8)
    # The free Gemini tier allows 15 generate_content requests per minute for flash-lite.
    parser.add_argument('--judge-interval', type=float, default=4.5)
    parser.add_argument('--from-results', help='Recompute the summary of an earlier result file with the current config.')
    args = parser.parse_args()

    if args.from_results:
        path = Path(args.from_results)
        result = json.loads(path.read_text(encoding='utf-8'))
        result['configured_min_similarity'] = config.TOPIC_MIN_SIMILARITY
        result['summary'] = summarize(result['rows'], judged=any('judge_topic' in row for row in result['rows']))
        path.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
        print(json.dumps({key: value for key, value in result['summary'].items() if key != 'threshold_sweep'}, ensure_ascii=False, indent=2))
        return

    dataset = json.loads(Path(args.set).read_text(encoding='utf-8'))
    located = locate_documents(dataset['courses'])
    rows: list[dict] = []
    for course in dataset['courses']:
        if course['key'] not in located:
            print(f'! document for {course["key"]} not found in Chroma; skipped', flush=True)
            continue
        course_id, document_id, document_name = located[course['key']]
        all_chunks = retrieval.document_collection_matches(course_id, [document_id])
        _, outline = document_outline.canonical_document_outline(all_chunks)
        print(f'# {course["course_name"]} (course {course_id}, document {document_id}, {len(all_chunks)} chunks)', flush=True)
        labelled = [
            ('on_topic', course['on_topic']), ('off_topic', course['off_topic']),
            ('out_of_processed_scope', course.get('out_of_processed_scope', [])),
            ('borderline', course.get('borderline', [])),
            ('generic_label', course.get('generic_label', [])),
        ]
        for label, topics in labelled:
            for topic in topics:
                retrieved = with_retry(retrieval.search_collection, SearchRequest(
                    course_id=course_id, query=topic, top_k=args.top_k, document_ids=[document_id],
                ))
                # Hierarchical data: judge the child chunks that matched, exactly like the source
                # check does; the parent-section context only feeds generation.
                matches = retrieved.get('hits', retrieved['matches'])
                row = {
                    'course': course['key'], 'course_id': course_id, 'document_id': document_id,
                    'label': label, 'topic': topic,
                    'best_similarity': round(topic_guard.best_similarity(matches), 4),
                    'best_legacy_score': round(max((float(m['score']) for m in matches), default=0), 4),
                    'best_summary_similarity': retrieved.get('best_summary_similarity'),
                }
                if not args.no_judge:
                    for scope in ('topic', 'whole_document'):
                        judgement = None
                        # A provider error (usually 429 on the free tier) is retried so the
                        # measurement is complete; production fails closed instead.
                        for attempt in range(4):
                            try:
                                judgement = topic_guard.judge_topic(
                                    topic, matches, scope_mode=scope,
                                    outline=outline if scope == 'whole_document' else '',
                                )
                            except Exception:  # noqa: BLE001
                                judgement = None
                            time.sleep(args.judge_interval)
                            if judgement is not None:
                                break
                            print(f'  judge unavailable; waiting 45s (attempt {attempt + 1}/4)', flush=True)
                            time.sleep(45)
                        row[f'judge_{scope}'] = judgement.topic_supported if judgement else None
                        row[f'judge_{scope}_reason'] = judgement.reason if judgement else None
                rows.append(row)
                print(f'  {label:9} sim={row["best_similarity"]:.4f} legacy={row["best_legacy_score"]:.4f} '
                      f'judge={row.get("judge_topic")}/{row.get("judge_whole_document")}  {topic}', flush=True)

    summary = summarize(rows, judged=not args.no_judge)
    result = {
        'date': date.today().isoformat(),
        'embedding_model': config.EMBEDDING_MODEL,
        'generation_model': config.GENERATION_MODEL,
        'top_k': args.top_k,
        'chunking_mode': config.CHUNKING_MODE,
        'configured_min_similarity': config.TOPIC_MIN_SIMILARITY,
        'rows': rows,
        'summary': summary,
    }
    output = ROOT / 'results' / f'topic_guard_calibration_{date.today().isoformat()}.json'
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps({key: value for key, value in summary.items() if key != 'threshold_sweep'}, ensure_ascii=False, indent=2))
    print(f'written {output}')


if __name__ == '__main__':
    main()
