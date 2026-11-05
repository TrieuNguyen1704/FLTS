"""Rebalance 'Responsible Member' in the four Sprint workbooks.

Target per sprint (128 h, including the template's share of 'All Members' work):
Nguyen 35 h (Scrum Master / lead does a little more), Khoa, Hung, Vuong 31 h each.

Only tasks whose role fits the member are moved (FE: Hung/Nguyen; BE: Khoa/Nguyen/Vuong;
AI: Vuong/Nguyen/Khoa; QA: anyone), with as few changes as possible.
Prints the proposed moves as JSON: {sprint: [{row, desc, from, to, hours}]}.
"""
import json
import os
import sys

import openpyxl

sys.dont_write_bytecode = True
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
sys.path.insert(0, HERE)
from sprint_plan_s3_s4 import PREFIX as S34_PREFIX  # noqa: E402

M = ['Nguyen', 'Khoa', 'Hung', 'Vuong']
TARGET = {'Nguyen': 35, 'Khoa': 31, 'Hung': 31, 'Vuong': 31}
ALLOWED = {'FE': {'Hung', 'Nguyen'}, 'BE': {'Khoa', 'Nguyen', 'Vuong'}, 'AI': {'Vuong', 'Nguyen', 'Khoa'},
           'QA': set(M)}
SOURCES = {1: 'docs/reference/C1SE32_FLTS_Sprint1_Capstone.xlsx',
           2: 'docs/reference/C1SE32_FLTS_Sprint2_Capstone.xlsx',
           3: 'sample_document/C1SE32_FLTS_Sprint3_Capstone.xlsx',
           4: 'sample_document/C1SE32_FLTS_Sprint4_Capstone.xlsx'}
OVERRIDE = {'Create unit-test foundation': 'QA', 'Implement logout and session handling': 'FE',
            'Define chunk configuration version and metadata schema': 'AI'}


def role_s12(desc):
    """Same heuristic as build_jira_import.prefix_for_workbook_task (Sprint 1/2 rows)."""
    if desc in OVERRIDE:
        return OVERRIDE[desc]
    d = desc.lower()
    if 'ui' in d.split() or d.endswith(' ui') or 'vue frontend' in d or 'display' in d:
        return 'FE'
    if d.startswith(('test', 'validate', 'integration test', 'run demo', 'write ', 'create sprint', 'create / update')) \
            or 'linting' in d:
        return 'QA'
    if any(w in d for w in ('pdf extraction', 'docx', 'legacy doc', 'cleaning', 'chunking', 'embedding', 'chromadb',
                            'similarity search', 'rag prototype', 'fastapi')):
        return 'AI'
    return 'BE'


def formula_load(rows):
    load = {m: 0 for m in M}
    am = 0
    for r in rows:
        if r['who'] == 'All Members':
            am += r['hours']
        else:
            load[r['who']] += r['hours']
    mod = am % 4
    return {m: load[m] + am // 4 + (1 if mod and i >= 4 - mod else 0) for i, m in enumerate(M)}


def cost(rows, original):
    load = formula_load(rows)
    dev = sum((load[m] - TARGET[m]) ** 2 for m in M)
    changes = sum(1 for r in rows if r['who'] != original[r['row']])
    return dev * 10 + changes


def rebalance(rows):
    original = {r['row']: r['who'] for r in rows}
    movable = [r for r in rows if r['who'] != 'All Members']
    best = cost(rows, original)
    while True:
        cand = None
        for r in movable:                                   # single moves
            for m in ALLOWED[r['role']] - {r['who']}:
                old = r['who']; r['who'] = m
                c = cost(rows, original)
                r['who'] = old
                if c < best and (cand is None or c < cand[0]):
                    cand = (c, [(r, m)])
        for i, a in enumerate(movable):                     # swaps
            for b in movable[i + 1:]:
                if a['who'] == b['who'] or b['who'] not in ALLOWED[a['role']] or a['who'] not in ALLOWED[b['role']]:
                    continue
                a['who'], b['who'] = b['who'], a['who']
                c = cost(rows, original)
                a['who'], b['who'] = b['who'], a['who']
                if c < best and (cand is None or c < cand[0]):
                    cand = (c, [(a, b['who']), (b, a['who'])])
        if cand is None:
            break
        best = cand[0]
        for r, m in cand[1]:
            r['who'] = m
    return [dict(row=r['row'], desc=r['desc'], hours=r['hours'], **{'from': original[r['row']], 'to': r['who']})
            for r in rows if r['who'] != original[r['row']]], formula_load(rows)


def main():
    result = {}
    for n, path in SOURCES.items():
        ws = openpyxl.load_workbook(os.path.join(ROOT, path), data_only=True)['Estimate']
        rows = []
        for r in range(16, 64):
            if not ws.cell(r, 1).value:
                continue
            desc = str(ws.cell(r, 2).value)
            role = S34_PREFIX.get(desc) if n in (3, 4) else role_s12(desc)
            role = role if role in ALLOWED else 'QA'
            rows.append(dict(row=r, desc=desc, who=str(ws.cell(r, 4).value), hours=float(ws.cell(r, 5).value), role=role))
        moves, load = rebalance(rows)
        result[n] = moves
        print(f'Sprint {n}: {len(moves)} moves -> {load}', file=sys.stderr)
    print(json.dumps(result, ensure_ascii=False, indent=1))


if __name__ == '__main__':
    main()
