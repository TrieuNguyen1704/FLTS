"""Build the Project Plan v1.1 draft from v1.0 (docs/reference is read only).

Changes recorded in v1.1:
  * Product Backlog table: US IDs follow the corrected User Story v1.1 mapping; PB22 moves to Sprint 4.
  * Detailed schedule (8.1): Sprint 3 adds PB29 tasks and splits 3.7.1 so the midterm demo is ready before
    27/10; Sprint 4 adds PB22 re-ranking and turns 4.7.2 into the PB42 ablation/reproducibility work.
    Every sprint keeps 128 h.
  * Effort per member: Scrum Master 35 h and other members 31 h per sprint (227 h / 211 h, total 860 h).
Run from the repository root: python sample_document/jira/build_project_plan_v11.py
"""
import copy
import os

import docx

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
SRC = os.path.join(ROOT, 'docs', 'reference', 'C1SE32-Project Plan_FLTS_ver1.0.docx')
US = os.path.join(ROOT, 'docs', 'reference', 'C1SE32_UserStory_FTLS_ver1.1.docx')
OUT = os.path.join(ROOT, 'sample_document', 'C1SE32-Project Plan_FLTS_ver1.1.docx')
REVISION = ('1.1', 'November 5th, 2026',
            'Aligned the Product Backlog table with the User Story v1.1 traceability; moved PB22 to Sprint 4 as part of '
            'the research evaluation; added Sprint 3 tasks for PB29 and Sprint 4 tasks for PB22 and PB42; prepared the '
            'midterm demo before the 27/10 milestone; set per-Sprint effort to 35 h for the Scrum Master and 31 h for '
            'each other member (each Sprint stays at 128 h, total 860 h).',
            'Flipped-Learning Team')


def set_text(cell_or_par, text):
    pars = cell_or_par.paragraphs if hasattr(cell_or_par, 'paragraphs') else [cell_or_par]
    p = pars[0]
    if p.runs:
        p.runs[0].text = text
        for r in p.runs[1:]:
            r.text = ''
    else:
        p.add_run(text)
    for extra in pars[1:]:
        for r in extra.runs:
            r.text = ''


def insert_after(row, values):
    new_tr = copy.deepcopy(row._tr)
    row._tr.addnext(new_tr)
    new_row = docx.table._Row(new_tr, row._parent)
    for cell, v in zip(new_row.cells, values):
        set_text(cell, v)
    return new_row


def find_row(table, first_cell):
    return next(r for r in table.rows if r.cells[0].text.strip() == first_cell)


def main():
    d = docx.Document(SRC)
    # cover
    for p in d.paragraphs[:12]:
        if p.text.strip() == 'Version 1.0':
            set_text(p, 'Version 1.1')
        elif p.text.startswith('Date: '):
            set_text(p, 'Date: November 5th, 2026')
    # revision history
    rev = d.tables[2]
    insert_after(rev.rows[-1], REVISION)

    # Product Backlog: US mapping from User Story v1.1, PB22 -> Sprint 4
    us_map = {}
    for t in docx.Document(US).tables:
        if t.rows[0].cells[0].text.strip() == 'PB ID':
            us_map = {r.cells[0].text.strip(): r.cells[1].text.strip() for r in t.rows[1:]}
    pb = d.tables[4]
    for r in pb.rows[1:]:
        key = r.cells[0].text.strip()
        if key in us_map:
            set_text(r.cells[1], us_map[key])
        if key == 'PB22':
            set_text(r.cells[5], 'Sprint 4')

    # Detailed schedule 8.1
    sch = d.tables[11]
    s3, s4 = ('23/10/2026', '05/11/2026'), ('06/11/2026', '19/11/2026')
    set_text(find_row(sch, '3.1.2').cells[2], '2h')
    r = find_row(sch, '3.2.5')
    set_text(r.cells[2], '2h')
    r = insert_after(r, ('3.2.6', 'Implement generation parameter validation (PB29)', '2h', *s3, ''))
    insert_after(r, ('3.2.7', 'Implement generation parameter form (PB29)', '2h', *s3, ''))
    r = find_row(sch, '3.7.1')
    set_text(r.cells[1], 'Prepare the midterm demo and report evidence (before the 27/10 midterm)')
    set_text(r.cells[2], '4h')
    insert_after(r, ('3.7.2', 'Integrate Sprint 3 modules and fix defects', '4h', *s3, ''))
    set_text(find_row(sch, '4.1.2').cells[2], '2h')
    r = find_row(sch, '4.7.1')
    set_text(r.cells[1], 'Full learning-object integration and fixes')
    set_text(r.cells[2], '3h')
    r = find_row(sch, '4.7.2')
    set_text(r.cells[1], 'Ablation experiments and reproducibility logs (PB42)')
    r = insert_after(r, ('4.8.1', 'Implement re-ranking of retrieved chunks (PB22, carried over from Sprint 2)', '3h', *s4, ''))
    insert_after(r, ('4.8.2', 'Control the context budget of re-ranked results (PB22)', '2h', *s4, ''))

    # effort per member
    for p in d.paragraphs:
        if 'The total planned effort for the entire period is 860 person-hours' in p.text:
            set_text(p, p.text.replace('equivalent to 215 hours per person.',
                                       '227 hours for the Scrum Master and 211 hours for each other member '
                                       '(35 h and 31 h per Sprint respectively).'))
        elif p.text.startswith('According to the team') and '215 hours per person' in p.text:
            set_text(p, p.text.replace('the allocation plan was balanced at 215 hours per person throughout the entire implementation phase.',
                                       'the allocation plan gives the Scrum Master 227 hours and each other member 211 hours.'))
        elif p.text.startswith('Effort allocation basis'):
            set_text(p, 'Effort allocation basis: Start-up & Requirements 50 hours/person; each Sprint 35 hours for the '
                        'Scrum Master and 31 hours for each other member (128 hours per Sprint); QA & Stabilization 23 '
                        'hours/person; Final Release 14 hours/person. Total 227 hours for the Scrum Master and 211 hours '
                        'for each other member, 860 hours in all.')
    d.save(OUT)

    # self-check: sprint totals in 8.1
    chk = docx.Document(OUT).tables[11]
    tot = {}
    for row in chk.rows[1:]:
        no, eff = row.cells[0].text.strip(), row.cells[2].text.strip()
        if no[:1] in '34' and no.count('.') == 2 and eff.endswith('h'):
            tot[no[0]] = tot.get(no[0], 0) + float(eff[:-1])
    print('written', OUT, '| Sprint task totals:', tot)


if __name__ == '__main__':
    main()
