"""Build Project Plan v1.1 from v1.0 and the four Sprint workbooks in docs/reference.

v1.1 content
  * Cover and Revision History: version 1.1.
  * 4.1 Product Backlog: US IDs follow the User Story v1.1 traceability; PB22 moves to Sprint 4.
  * 4.2 Sprint Backlog: the "User Story" column lists the PBs actually planned in each Sprint.
  * 8.1 Detailed Schedule: Sprint 1-4 task rows are rebuilt from the Sprint workbooks (PB, task, owner,
    effort, planned start/finish). Carry-over rows are shown in the receiving Sprint/phase and are not
    counted twice in the project total (860 h).
  * 8.1 / 12: per-member effort from the Sprint workbooks.
v1.0 was removed from docs/reference after v1.1 was approved; to rebuild, restore it first:
  git show c8c00b2:"docs/reference/C1SE32-Project Plan_FLTS_ver1.0.docx" > "docs/reference/C1SE32-Project Plan_FLTS_ver1.0.docx"
Run from the repository root: python sample_document/jira/build_project_plan_v11.py
"""
import copy
import datetime as dt
import os

import docx
import openpyxl

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
REF = os.path.join(ROOT, 'docs', 'reference')
SRC = os.path.join(REF, 'C1SE32-Project Plan_FLTS_ver1.0.docx')
US = os.path.join(REF, 'C1SE32_UserStory_FTLS_ver1.1.docx')
OUT = os.path.join(REF, 'C1SE32-Project Plan_FLTS_ver1.1.docx')
MEMBERS = ['Nguyen', 'Khoa', 'Hung', 'Vuong']
FULL = {'Nguyen': 'Truong Cong Trieu Nguyen', 'Khoa': 'Tra Van Minh Khoa', 'Hung': 'Le The Khanh Hung',
        'Vuong': 'Dang Trung Vuong'}
SPRINT_PBS = {1: 'PB01–PB14',
              2: 'PB15–PB21, PB23; carry-over PB04, PB13 and PB14',
              3: 'PB24, PB25, PB28–PB36',
              4: 'PB22 (carried over from Sprint 2), PB26, PB27, PB37–PB42'}
QA_CARRY = ('5.11', 'Carry-over from Sprint 4: [PB42] Run ablation experiments (Vuong)', 2, '20/11/2026', '20/11/2026')
REVISION = ('1.1', 'November 5th, 2026',
            'Rebuilt the Sprint 1–4 detailed schedule from the Sprint Backlog workbooks (tasks, owners, effort, planned '
            'dates, carry-over); aligned the Product Backlog table with the User Story v1.1 traceability; moved PB22 to '
            'Sprint 4; added tasks for PB29 (Sprint 3) and PB42 (Sprint 4); prepared the midterm demo before the 27/10 '
            'milestone; updated per-member effort (Scrum Master slightly higher), keeping 128 h per Sprint and 860 h in total.',
            'Flipped-Learning Team')


def set_text(target, text):
    pars = target.paragraphs if hasattr(target, 'paragraphs') else [target]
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


def row_from(template_tr, parent, values):
    tr = copy.deepcopy(template_tr)
    row = docx.table._Row(tr, parent)
    for cell, v in zip(row.cells, values):
        set_text(cell, v)
    return row


def read_sprint(n):
    ws = openpyxl.load_workbook(os.path.join(REF, f'C1SE32_FLTS_Sprint{n}.xlsx'), data_only=True)['Estimate']
    start = ws['C4'].value.date()
    rows = []
    for r in range(16, 64):
        if not ws.cell(r, 1).value:
            continue
        s = [float(ws.cell(r, c).value or 0) for c in range(6, 20)]
        work = [d for d in range(13) if s[d] - s[d + 1] > 1e-9] or [0]
        rows.append(dict(pb=str(ws.cell(r, 1).value), desc=str(ws.cell(r, 2).value), who=str(ws.cell(r, 4).value),
                         hours=float(ws.cell(r, 5).value),
                         start=start + dt.timedelta(days=work[0]), finish=start + dt.timedelta(days=work[-1])))
    members = {m: float(ws.cell(9 + i, 4).value) for i, m in enumerate(MEMBERS)}
    return rows, members, ws['C4'].value.date(), ws['C5'].value.date()


def fmt(d):
    return d.strftime('%d/%m/%Y')


def main():
    d = docx.Document(SRC)
    for p in d.paragraphs[:12]:
        if p.text.strip() == 'Version 1.0':
            set_text(p, 'Version 1.1')
        elif p.text.startswith('Date: '):
            set_text(p, 'Date: November 5th, 2026')
    rev = d.tables[2]
    rev.rows[-1]._tr.addnext(row_from(rev.rows[-1]._tr, rev, REVISION)._tr)

    # 4.1 Product Backlog
    us_map = {}
    for t in docx.Document(US).tables:
        if t.rows[0].cells[0].text.strip() == 'PB ID':
            us_map = {r.cells[0].text.strip(): r.cells[1].text.strip() for r in t.rows[1:]}
    for r in d.tables[4].rows[1:]:
        key = r.cells[0].text.strip()
        if key in us_map:
            set_text(r.cells[1], us_map[key])
        if key == 'PB22':
            set_text(r.cells[5], 'Sprint 4')
    # 4.2 Sprint Backlog
    for r in d.tables[5].rows[1:]:
        n = int(r.cells[0].text.strip())
        set_text(r.cells[2], SPRINT_PBS[n])

    # 8.1 Detailed Schedule
    sch = d.tables[11]
    template = copy.deepcopy(next(r for r in sch.rows if r.cells[0].text.strip() == '1.1.1')._tr)
    carry_hours, member_sprint = 0.0, {m: 0.0 for m in MEMBERS}
    for n in (1, 2, 3, 4):
        rows, members, s_start, s_end = read_sprint(n)
        header = next(r for r in sch.rows if r.cells[0].text.strip() == str(n))
        nxt = next(r for r in sch.rows if r.cells[0].text.strip() == str(n + 1))
        for tr in list(header._tr.itersiblings()):
            if tr is nxt._tr:
                break
            sch._tbl.remove(tr)
        total = sum(r['hours'] for r in rows)
        carry = sum(r['hours'] for r in rows if r['desc'].startswith('[Carry-over'))
        carry_hours += carry
        set_text(header.cells[2], f'{total:g}h' + (f' (incl. {carry:g}h carry-over)' if carry else ''))
        last = header._tr
        for i, r in enumerate(rows, 1):
            name = f"[{r['pb']}] {r['desc']} ({r['who']})"
            new = row_from(template, sch, (f'{n}.{i}', name, f"{r['hours']:g}h", fmt(r['start']), fmt(r['finish']), ''))
            last.addnext(new._tr)
            last = new._tr
        for m in MEMBERS:
            member_sprint[m] += members[m]
        # carry-over hours belong to the task owner's original Sprint already
        for r in rows:
            if r['desc'].startswith('[Carry-over'):
                member_sprint[r['who']] -= r['hours']
    # QA carry-over from Sprint 4
    qa = next(r for r in sch.rows if r.cells[0].text.strip() == '5')
    last_qa = next(r for r in sch.rows if r.cells[0].text.strip() == '5.10')
    no, name, h, s, f = QA_CARRY
    last_qa._tr.addnext(row_from(last_qa._tr, sch, (no, name, f'{h}h', s, f, ''))._tr)
    set_text(qa.cells[2], f'{92 + h}h (incl. {h}h carry-over)')
    carry_hours += h

    per_person = {m: member_sprint[m] + 50 + 23 + 14 for m in MEMBERS}
    total_people = sum(per_person.values())
    split = ', '.join(f"{FULL[m]} {per_person[m]:g} h" for m in MEMBERS)
    sprint_split = ', '.join(f"{FULL[m]} {member_sprint[m]:g} h" for m in MEMBERS)
    for p in d.paragraphs:
        if p.text.startswith('Effort is estimated in person-hours.'):
            set_text(p, 'Effort is estimated in person-hours. As required by the course, each member plans about 16 hours '
                        'per week for the project; with 4 members, the team capacity is 64 person-hours per week and 128 '
                        'person-hours per 2-week Sprint. The total planned effort for the entire period is 860 person-hours. '
                        'Sprint tasks follow the Sprint Backlog workbooks, in which the Scrum Master carries slightly more '
                        'work than the other members (see Section 12).')
        elif p.text.startswith('Total effort:'):
            set_text(p, 'Total effort: Start-up & Requirements 200h + Sprint 1 128h + Sprint 2 128h + Sprint 3 128h + '
                        'Sprint 4 128h + QA & Stabilization 92h + Final Release 56h = 860h. Carry-over rows (2h from '
                        'Sprint 1 to Sprint 2 and 2h from Sprint 4 to QA & Stabilization) re-plan unfinished work that '
                        'is already counted in its original Sprint, so they are not added to the total.')
        elif p.text.startswith('According to the team') and '215 hours per person' in p.text:
            set_text(p, p.text.replace('the allocation plan was balanced at 215 hours per person throughout the entire implementation phase.',
                                       f'the allocation plan is: {split}.'))
        elif p.text.startswith('Effort allocation basis'):
            set_text(p, 'Effort allocation basis: Start-up & Requirements 50 hours/person; Sprint 1–4 effort from the '
                        f'Sprint Backlog workbooks ({sprint_split}; 128 hours per Sprint); QA & Stabilization 23 '
                        f'hours/person; Final Release 14 hours/person. Total {total_people:g} hours.')
    d.save(OUT)
    print('written', OUT)
    print('sprint effort per member:', member_sprint, '| per person:', per_person, '| total', total_people,
          '| carry-over rows', carry_hours)


if __name__ == '__main__':
    main()
