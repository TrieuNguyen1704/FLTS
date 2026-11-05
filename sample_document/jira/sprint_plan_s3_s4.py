"""NOTE (05/11/2026): docs/reference/C1SE32_FLTS_Sprint3.xlsx and ...Sprint4.xlsx are now the source of truth
(updated by hand and by rewrite_sprint_rows.ps1: Review/Retro rows added). This module only documents how the
first drafts were built.

Sprint 3 / Sprint 4 backlog rows, detailed breakdown of Project Plan v1.0 section 8.1.

Each Project Plan task is split into smaller tasks whose hours add up to the plan figure, so every
plan group (and each sprint, 128 h) keeps its approved total.

Row: (PB/SPR id, task description, member, estimate hours, first work day, last work day, Jira prefix)
Day indexes are 0-based in the 14-day window; day 13 is the closing snapshot (remaining = 0), matching
the Sprint 1/2 workbooks where the value under a date is the remaining effort at the start of that day.
"""

SPRINTS = {
    3: dict(module='Sprint 3 - MVP Learning Workflow', start='2026-10-23', end='2026-11-05', rows=[
        # 3.1 Sprint start (8 h)
        ('SPR3', 'Sprint Planning Meeting', 'All Members', 4, 0, 0, 'SPR3'),
        ('SPR3', 'Create Sprint 3 Backlog', 'All Members', 2, 0, 0, 'SPR3'),   # 4 h in Plan 3.1.2; 2 h as in Sprint 1/2, 2 h moved to PB29
        # 3.2 Quiz (3.2.1 schema 4 + 3.2.2 service 6 + 3.2.5 testing 4 = 14 h on PB24)
        ('PB24', 'Define Quiz JSON schema and Pydantic models', 'Nguyen', 4, 1, 1, 'AI'),
        ('PB24', 'Build Quiz RAG prompt with retrieved context', 'Nguyen', 3, 2, 2, 'AI'),
        ('PB24', 'Implement Quiz generation endpoint and queue job', 'Nguyen', 3, 3, 3, 'AI'),
        ('PB24', 'Write Quiz generation unit and integration tests', 'Nguyen', 2, 5, 5, 'QA'),   # 4 h in Plan 3.2.5; 2 h moved to PB29
        # PB29 generation parameters (not broken down in Plan 8.1; 4 h taken from 3.1.2 and 3.2.5)
        ('PB29', 'Validate supported generation parameters and store them with the request', 'Khoa', 2, 4, 4, 'BE'),
        ('PB29', 'Build generation parameter form with supported ranges', 'Hung', 2, 5, 5, 'FE'),
        # 3.2.3 question validation (4 h on PB28)
        ('PB28', 'Validate AI Quiz output against the schema and record invalid output', 'Nguyen', 4, 4, 4, 'AI'),
        # 3.2.4 Quiz preview 6 + 3.4.1 draft model 4 + 3.4.2 preview API 4 = 14 h on PB30
        ('PB30', 'Create learning-object and version migrations', 'Khoa', 2, 1, 1, 'BE'),
        ('PB30', 'Implement learning-object draft model and relations', 'Khoa', 2, 1, 1, 'BE'),
        ('PB30', 'Implement draft preview API', 'Khoa', 2, 2, 2, 'BE'),
        ('PB30', 'Add owner authorization and tests to preview API', 'Khoa', 2, 2, 2, 'BE'),
        ('PB30', 'Build Quiz preview component', 'Nguyen', 3, 4, 4, 'FE'),
        ('PB30', 'Show citations and rendering errors in preview', 'Hung', 3, 5, 5, 'FE'),
        # 3.3 Flashcard 4+6+6+4 + 3.6.4 Flashcard player 4 = 24 h on PB25
        ('PB25', 'Define Flashcard front/back schema and Pydantic models', 'Vuong', 4, 1, 1, 'AI'),
        ('PB25', 'Build Flashcard RAG prompt with retrieved context', 'Khoa', 3, 2, 2, 'AI'),
        ('PB25', 'Implement Flashcard generation endpoint and queue job', 'Vuong', 3, 3, 3, 'AI'),
        ('PB25', 'Build Flashcard preview list', 'Vuong', 3, 6, 6, 'FE'),
        ('PB25', 'Build flip-card Flashcard preview', 'Vuong', 3, 7, 7, 'FE'),
        ('PB25', 'Validate Flashcard output and write tests', 'Vuong', 4, 8, 8, 'QA'),
        ('PB25', 'Build Student Flashcard player (flip, next, previous)', 'Vuong', 2, 9, 9, 'FE'),
        ('PB25', 'Add keyboard navigation to Flashcard player', 'Vuong', 2, 9, 9, 'FE'),
        # 3.4.3 edit API 4 + 3.4.4 edit UI 6 = 10 h on PB31
        ('PB31', 'Implement edit API with allowed-field whitelist', 'Khoa', 2, 3, 3, 'BE'),
        ('PB31', 'Store edits as a new draft version', 'Khoa', 2, 3, 3, 'BE'),
        ('PB31', 'Build Quiz editor form', 'Hung', 3, 6, 6, 'FE'),
        ('PB31', 'Build Flashcard editor form', 'Hung', 3, 7, 7, 'FE'),
        # 3.4.5 regenerate API 4 + 3.4.6 regenerate UI 4 = 8 h on PB32
        ('PB32', 'Implement regenerate API reusing source parameters', 'Nguyen', 2, 5, 5, 'BE'),
        ('PB32', 'Keep the previous draft in version history', 'Nguyen', 2, 5, 5, 'BE'),
        ('PB32', 'Build regenerate dialog', 'Hung', 2, 8, 8, 'FE'),
        ('PB32', 'Show regeneration status and retry', 'Hung', 2, 8, 8, 'FE'),
        # 3.5.1 approval 5 + 3.5.3 publish API 4 + 3.5.4 publish UI 5 = 14 h on PB33
        ('PB33', 'Implement approval workflow state transitions', 'Khoa', 3, 4, 4, 'BE'),
        ('PB33', 'Restrict approval to the course owner', 'Khoa', 2, 5, 5, 'BE'),
        ('PB33', 'Implement publish API', 'Khoa', 2, 7, 7, 'BE'),
        ('PB33', 'Block publishing of invalid drafts', 'Khoa', 2, 7, 7, 'BE'),
        ('PB33', 'Build lecturer publish controls', 'Nguyen', 3, 8, 8, 'FE'),
        ('PB33', 'Add publish confirmation and status feedback', 'Nguyen', 2, 9, 9, 'FE'),
        # 3.5.2 publication status (4 h on PB34)
        ('PB34', 'Define status model and expose current version in the API', 'Vuong', 4, 6, 6, 'BE'),
        # 3.6.1 learning page 6 + 3.6.2 access 4 + 3.6.5 access testing 4 = 14 h on PB35
        ('PB35', 'Build Student course learning page layout', 'Hung', 3, 1, 1, 'FE'),
        ('PB35', 'List published learning objects by type', 'Hung', 3, 2, 2, 'FE'),
        ('PB35', 'Implement published-only access API', 'Nguyen', 2, 9, 9, 'BE'),
        ('PB35', 'Hide drafts from Student endpoints', 'Nguyen', 2, 9, 9, 'BE'),
        ('PB35', 'Test Student access to permitted courses', 'Khoa', 2, 10, 10, 'QA'),
        ('PB35', 'Test that Students cannot access drafts', 'Vuong', 2, 10, 10, 'QA'),
        # 3.6.3 Quiz player (6 h on PB36)
        ('PB36', 'Build Quiz player question flow', 'Hung', 3, 9, 9, 'FE'),
        ('PB36', 'Submit answers and show the score', 'Hung', 3, 10, 10, 'FE'),
        # 3.7.1 integration and midterm demo (8 h); demo prepared before the 27-30/10 midterm milestone
        ('SPR3', 'Prepare the midterm demo and report evidence', 'All Members', 4, 2, 3, 'SPR3'),
        ('SPR3', 'Integrate Sprint 3 modules and fix defects', 'All Members', 4, 11, 12, 'SPR3'),
    ]),
    4: dict(module='Sprint 4 - Completion & Research', start='2026-11-06', end='2026-11-19', rows=[
        # 4.1 Sprint start (8 h)
        ('SPR4', 'Sprint Planning Meeting', 'All Members', 4, 0, 0, 'SPR4'),
        ('SPR4', 'Build the Sprint 4 Backlog', 'All Members', 2, 0, 0, 'SPR4'),   # 4 h in Plan 4.1.2; 2 h as in Sprint 1/2, 2 h moved to PB22
        # 4.2 Mindmap 4+6+6+4 = 20 h on PB26
        ('PB26', 'Define Mindmap root/node JSON schema', 'Nguyen', 2, 1, 1, 'AI'),
        ('PB26', 'Define Mindmap Pydantic models and depth limits', 'Nguyen', 2, 1, 1, 'AI'),
        ('PB26', 'Build Mindmap RAG prompt from the document outline', 'Khoa', 3, 2, 2, 'AI'),
        ('PB26', 'Implement Mindmap generation endpoint and queue job', 'Nguyen', 3, 3, 3, 'AI'),
        ('PB26', 'Render Mindmap tree with expand/collapse', 'Hung', 3, 3, 3, 'FE'),
        ('PB26', 'Add zoom, pan and node detail panel', 'Hung', 3, 4, 4, 'FE'),
        ('PB26', 'Validate Mindmap hierarchy and node limits', 'Hung', 2, 5, 5, 'QA'),
        ('PB26', 'Test Mindmap rendering with large outlines', 'Hung', 2, 5, 5, 'QA'),
        # 4.3 Interactive Slides 4+2+8+2 = 16 h on PB27
        ('PB27', 'Define Slide deck JSON schema', 'Nguyen', 2, 4, 4, 'AI'),
        ('PB27', 'Define speaker notes and navigation metadata', 'Nguyen', 2, 4, 4, 'AI'),
        ('PB27', 'Implement Slide generation endpoint and queue job', 'Nguyen', 2, 5, 5, 'AI'),
        ('PB27', 'Build Slide renderer layout', 'Hung', 4, 6, 6, 'FE'),
        ('PB27', 'Render slide content blocks and math', 'Hung', 4, 7, 7, 'FE'),
        ('PB27', 'Implement slide navigation and keyboard controls', 'Hung', 2, 8, 8, 'FE'),
        # 4.4.1 event model 4 + 4.4.2 event API 5 + 4.4.3 Quiz attempt recording 4 = 13 h on PB38
        ('PB38', 'Design learning_events table and event types', 'Nguyen', 2, 1, 1, 'BE'),
        ('PB38', 'Add idempotency key to learning events', 'Khoa', 2, 1, 1, 'BE'),
        ('PB38', 'Implement event recording API', 'Khoa', 3, 2, 2, 'BE'),
        ('PB38', 'Validate event payload and course ownership', 'Khoa', 2, 3, 3, 'BE'),
        ('PB38', 'Record Quiz attempts as learning events', 'Khoa', 2, 4, 4, 'BE'),
        ('PB38', 'Record open/complete events from the Student UI', 'Khoa', 2, 4, 4, 'BE'),
        # 4.4.4 basic lecturer analytics (7 h on PB39)
        ('PB39', 'Implement course analytics aggregation API', 'Khoa', 4, 5, 5, 'BE'),
        ('PB39', 'Add date and learning-object filters to analytics', 'Khoa', 3, 6, 6, 'BE'),
        # 4.5 Dataset & ground truth 6+4+6+8 = 24 h on PB40
        ('PB40', 'Collect authorized DTU teaching documents', 'Vuong', 3, 1, 1, 'AI'),
        ('PB40', 'Document dataset sources and selection criteria', 'Vuong', 3, 2, 2, 'AI'),
        ('PB40', 'Normalize and version the document corpus', 'Khoa', 2, 7, 7, 'AI'),
        ('PB40', 'Record corpus statistics', 'Khoa', 2, 7, 7, 'AI'),
        ('PB40', 'Write evaluation queries for each document', 'Nguyen', 3, 6, 6, 'AI'),
        ('PB40', 'Mark ground-truth passages and reference answers', 'Nguyen', 3, 7, 7, 'AI'),
        ('PB40', 'Annotate ground truth as second annotator', 'Hung', 4, 9, 9, 'QA'),
        ('PB40', 'Cross-check annotations and resolve disagreements', 'Hung', 4, 10, 10, 'QA'),
        # 4.6 Baseline vs proposed evaluation 6+6+6+6 = 24 h on PB41
        ('PB41', 'Configure the baseline RAG pipeline', 'Vuong', 3, 3, 3, 'AI'),
        ('PB41', 'Run the baseline on the evaluation set', 'Vuong', 3, 4, 4, 'AI'),
        ('PB41', 'Configure the proposed RAG pipeline', 'Nguyen', 3, 8, 8, 'AI'),
        ('PB41', 'Run the proposed method on the evaluation set', 'Nguyen', 3, 9, 9, 'AI'),
        ('PB41', 'Compute retrieval metrics against the ground truth', 'Vuong', 3, 10, 10, 'AI'),
        ('PB41', 'Compare baseline and proposed retrieval results', 'Vuong', 3, 11, 11, 'AI'),
        ('PB41', 'Compute generation quality metrics', 'Vuong', 3, 11, 11, 'AI'),
        ('PB41', 'Analyse generation errors', 'Vuong', 3, 12, 12, 'AI'),
        # 4.7.1 full LO integration (6 h in Plan; 3 h kept, 3 h moved to PB22)
        ('SPR4', 'Integrate and fix all four learning objects end-to-end', 'Khoa', 3, 8, 9, 'SPR4'),
        # PB22 re-ranking, carried over from Sprint 2 as part of the proposed method (5 h = 2 h from 4.1.2 + 3 h from 4.7.1)
        ('PB22', 'Implement re-ranking of retrieved chunks', 'Nguyen', 3, 6, 6, 'AI'),
        ('PB22', 'Control the context budget of re-ranked results', 'Nguyen', 2, 7, 7, 'AI'),
        # PB42 ablation & reproducibility = Plan 4.7.2 research pipeline execution (10 h)
        ('PB42', 'Define the ablation configuration (re-ranking, context expansion)', 'Nguyen', 2, 9, 9, 'AI'),
        ('PB42', 'Run ablation experiments', 'Vuong', 3, 10, 11, 'AI'),
        ('PB42', 'Log experiment inputs, configuration and results', 'Vuong', 3, 11, 12, 'AI'),
        ('PB42', 'Rerun an experiment from the recorded configuration', 'Khoa', 2, 12, 12, 'QA'),
    ]),
}

# Jira summary prefix per task description (used by build_jira_import.py)
PREFIX = {r[1]: r[6] for s in SPRINTS.values() for r in s['rows']}


def remaining_series(hours: float, first: int, last: int, days: int = 14) -> list[float]:
    """Remaining effort at the start of each day; whole hours spread over first..last (earlier days get the extra hour)."""
    n = last - first + 1
    base, extra = divmod(int(hours), n)
    burn = {first + i: base + (1 if i < extra else 0) for i in range(n)}
    out, rem = [], int(hours)
    for d in range(days):
        out.append(rem)
        rem -= burn.get(d, 0)
    return out


if __name__ == '__main__':
    for n, s in SPRINTS.items():
        per, groups = {}, {}
        for r in s['rows']:
            per[r[2]] = per.get(r[2], 0) + r[3]
            groups[r[0]] = groups.get(r[0], 0) + r[3]
        assert len(s['rows']) <= 48, 'template holds 48 task rows (16-63)'
        print(n, s['module'], 'rows', len(s['rows']), 'total', sum(r[3] for r in s['rows']), per)
        print('   per PB:', groups)
