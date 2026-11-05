"""Sprint 3 / Sprint 4 backlog rows (Project Plan v1.0, section 8.1) with a planned daily schedule.

Each row: (PB/SPR id, task description, member short name, estimate hours, first work day, last work day).
Day indexes are 0-based inside the 14-day sprint window; day 13 is the closing snapshot (remaining = 0),
matching the Sprint 1/2 workbooks where the value on a date is the remaining effort at the start of that day.
Totals: 128 h per sprint (Project Plan 8.1).
"""

SPRINTS = {
    3: dict(module='Sprint 3 - MVP Learning Workflow', start='2026-10-23', end='2026-11-05', rows=[
        ('SPR3', 'Sprint Planning Meeting', 'All Members', 4, 0, 0),
        ('SPR3', 'Create Sprint 3 Backlog', 'All Members', 4, 0, 0),
        ('PB24', 'Design the Quiz schema', 'Nguyen', 4, 1, 1),
        ('PB24', 'Implement Quiz generation service', 'Nguyen', 6, 2, 3),
        ('PB28', 'Implement question validation', 'Nguyen', 4, 4, 4),
        ('PB30', 'Implement Quiz preview', 'Hung', 6, 4, 5),
        ('PB24', 'Quiz unit/integration testing', 'Vuong', 4, 5, 6),
        ('PB25', 'Flashcard schema design', 'Vuong', 4, 1, 1),
        ('PB25', 'Implement Flashcard generation', 'Vuong', 6, 2, 3),
        ('PB25', 'Implement Flashcard preview', 'Vuong', 6, 6, 7),
        ('PB25', 'Flashcard validation/testing', 'Vuong', 4, 8, 8),
        ('PB30', 'Implement learning-object draft model', 'Khoa', 4, 1, 1),
        ('PB30', 'Implement preview API', 'Khoa', 4, 2, 2),
        ('PB31', 'Implement edit API', 'Khoa', 4, 3, 3),
        ('PB31', 'Implement edit UI', 'Hung', 6, 6, 7),
        ('PB32', 'Implement regenerate API', 'Nguyen', 4, 5, 5),
        ('PB32', 'Implement regenerate UI', 'Hung', 4, 8, 8),
        ('PB33', 'Implement approval workflow', 'Khoa', 5, 4, 5),
        ('PB34', 'Implement publication status', 'Khoa', 4, 6, 6),
        ('PB33', 'Implement publish API', 'Khoa', 4, 7, 7),
        ('PB33', 'Implement lecturer publish UI', 'Nguyen', 5, 8, 9),
        ('PB35', 'Implement course learning page', 'Hung', 6, 1, 2),
        ('PB35', 'Implement published-object access', 'Nguyen', 4, 9, 9),
        ('PB36', 'Implement Quiz player', 'Hung', 6, 9, 10),
        ('PB25', 'Implement Flashcard player', 'Vuong', 4, 9, 9),
        ('PB35', 'Student access testing', 'Vuong', 4, 10, 10),
        ('SPR3', 'Integrate, fix bugs and prepare the midterm demo', 'All Members', 8, 11, 12),
    ]),
    4: dict(module='Sprint 4 - Completion & Research', start='2026-11-06', end='2026-11-19', rows=[
        ('SPR4', 'Sprint Planning Meeting', 'All Members', 4, 0, 0),
        ('SPR4', 'Build the Sprint 4 Backlog', 'All Members', 4, 0, 0),
        ('PB26', 'Design the Mindmap schema', 'Nguyen', 4, 1, 1),
        ('PB26', 'Implement Mindmap generation', 'Nguyen', 6, 2, 3),
        ('PB26', 'Implement Mindmap rendering', 'Hung', 6, 3, 4),
        ('PB26', 'Mindmap validation', 'Hung', 4, 5, 5),
        ('PB27', 'Design the Interactive Slide schema', 'Nguyen', 4, 4, 4),
        ('PB27', 'Implement Slide generation', 'Nguyen', 2, 5, 5),
        ('PB27', 'Implement Slide renderer', 'Hung', 8, 6, 7),
        ('PB27', 'Implement slide navigation/interaction', 'Hung', 2, 8, 8),
        ('PB38', 'Design the learning event model', 'Khoa', 4, 1, 1),
        ('PB38', 'Implement event recording API', 'Khoa', 5, 2, 3),
        ('PB38', 'Implement Quiz attempt recording', 'Khoa', 4, 4, 4),
        ('PB39', 'Implement basic lecturer analytics', 'Khoa', 7, 5, 6),
        ('PB40', 'Prepare the dataset', 'Vuong', 6, 1, 2),
        ('PB40', 'Select and standardize documents', 'Khoa', 4, 7, 7),
        ('PB40', 'Establish the ground truth', 'Nguyen', 6, 6, 7),
        ('PB40', 'Annotation and validation', 'Hung', 8, 9, 10),
        ('PB41', 'Implement baseline RAG', 'Vuong', 6, 3, 4),
        ('PB41', 'Implement proposed RAG configuration', 'Nguyen', 6, 8, 9),
        ('PB41', 'Retrieval evaluation', 'Vuong', 6, 10, 11),
        ('PB41', 'Generation evaluation', 'Vuong', 6, 11, 12),
        ('SPR4', 'Full learning-object integration', 'Khoa', 6, 8, 9),
        ('SPR4', 'Research pipeline execution and bug fixing', 'Vuong', 10, 5, 9),
    ]),
}


def remaining_series(hours: float, first: int, last: int, days: int = 14) -> list[float]:
    """Remaining effort at the start of each day; work is spread evenly over first..last."""
    per_day = hours / (last - first + 1)
    out, rem = [], float(hours)
    for d in range(days):
        out.append(round(rem, 2) if abs(rem - round(rem)) > 1e-9 else int(round(rem)))
        if first <= d <= last:
            rem = max(0.0, rem - per_day)
    return out


if __name__ == '__main__':
    for n, s in SPRINTS.items():
        total = sum(r[3] for r in s['rows'])
        per = {}
        for r in s['rows']:
            per[r[2]] = per.get(r[2], 0) + r[3]
        print(n, s['module'], 'rows', len(s['rows']), 'total', total, per)
