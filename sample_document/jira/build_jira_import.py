"""Build the FLTS Jira CSV import (Epic -> Story -> Sub-task) and a review workbook.

Sources (read-only):
  docs/reference/C1SE32_UserStory_FTLS_ver1.1.docx   -> PB/US mapping, statements, acceptance criteria
  docs/reference/C1SE32_FLTS_Sprint1_Capstone.xlsx   -> Sprint 1 sub-tasks, owners, hours
  docs/reference/C1SE32_FLTS_Sprint2_Capstone.xlsx   -> Sprint 2 sub-tasks, owners, hours
  Project Plan v1.0 section 8.1                       -> Sprint 3/4, QA and Release tasks (encoded below)
  git history / docs/*_STATUS.md, *_EVIDENCE.md        -> delivery status, dates, PR evidence (encoded below)

Run from the repository root:
  python sample_document/jira/build_jira_import.py
"""
from __future__ import annotations

import csv
import os
from collections import defaultdict

import docx
import openpyxl
from openpyxl.styles import Alignment, Font, PatternFill

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
OUT = os.path.dirname(os.path.abspath(__file__))
REF = os.path.join(ROOT, 'docs', 'reference')

# ---------------------------------------------------------------- people / sprints
NGUYEN, KHOA, HUNG, VUONG = (
    'Truong Cong Trieu Nguyen', 'Tra Van Minh Khoa', 'Le The Khanh Hung', 'Dang Trung Vuong')
SHORT = {'Nguyen': NGUYEN, 'Khoa': KHOA, 'Hung': HUNG, 'Vuong': VUONG, 'All Members': NGUYEN}
REPORTER = NGUYEN

SPRINT = {
    1: 'FLTS Sprint 1 - Foundation',
    2: 'FLTS Sprint 2 - RAG',
    3: 'FLTS Sprint 3 - MVP',
    4: 'FLTS Sprint 4 - Completion',
    'QA': 'FLTS QA & Stabilization',
    'REL': 'FLTS Final Release',
}
SPRINT_START = {1: '2026-09-25', 2: '2026-10-09', 3: '2026-10-23', 4: '2026-11-06',
                'QA': '2026-11-20', 'REL': '2026-11-30'}
SPRINT_END = {1: '2026-10-08', 2: '2026-10-22', 3: '2026-11-05', 4: '2026-11-19',
              'QA': '2026-11-29', 'REL': '2026-12-05'}

BACKLOG_CREATED = '2026-09-24 09:00'   # Product Backlog v1.0 / User Story v1.1 baseline
TODAY = '2026-11-05 09:00'

DONE, IN_PROGRESS, SELECTED, BACKLOG = 'Done', 'In Progress', 'Selected for Development', 'Backlog'

# ---------------------------------------------------------------- epics
EPICS = [
    ('EP01', 'Core Infrastructure, Authentication & Course Management',
     'Repository, Docker environment, CI, registration/login/recovery, RBAC, account management, '
     'course management and course access (enrollment, join code).'),
    ('EP02', 'Teaching Document Ingestion, Vectorization & Retrieval',
     'Document upload/metadata/management, PDF/DOC/DOCX extraction, cleaning, chunking, embedding, '
     'ChromaDB storage, Top-K retrieval, re-ranking, RAG generation pipeline and resumable ingestion.'),
    ('EP03', 'Grounded Quiz Generation, Review-Publish Workflow & Timed Attempts',
     'Quiz generation and the shared learning-object workflow (validation, parameters, preview, edit, '
     'regenerate, approve/publish, versioning), Student quiz attempts, timer and lecturer results.'),
    ('EP04', 'FSRS Flashcard Generation & Spaced Repetition Learning',
     'Flashcard generation and the FSRS-based review / learn / test experience.'),
    ('EP05', 'Hierarchical Mindmap & Interactive Slide Generation',
     'Mindmap and Interactive Slide generation, whole-document hierarchical RAG and canonical outline.'),
    ('EP06', 'Student Learning Workspace & Lecturer Analytics Drill-down',
     'Student course workspace, Flashcard/Mindmap/Slide interaction, learning events, analytics and '
     'student progress.'),
    ('EP07', 'Admin Control Center, Audit Trail & System Reliability',
     'Admin Control Center, audit log, background task center, runtime hardening, security hygiene and '
     'technical-debt refactoring.'),
    ('EP08', 'RAG Research Evaluation (Dataset, Baseline, Ablation)',
     'Research package required by the Project Plan: dataset & ground truth, baseline vs proposed '
     'method, retrieval/generation metrics, ablation and reproducibility.'),
    ('EP09', 'QA, Documentation & Final Release',
     'Midterm document package, system/AI quality testing, regression, deployment and final submission.'),
]

# ---------------------------------------------------------------- baseline PB meta (PB01-PB42)
# epic, planned sprints (list; >1 = carry-over), status, resolved date, evidence, limitation note
E = {}
def pb(n, epic, sprints, status, resolved=None, evidence='', note=''):
    E[f'PB{n:02d}'] = dict(epic=epic, sprints=sprints, status=status, resolved=resolved,
                           evidence=evidence, note=note)

S1_EVID = 'Commit 35c0636 + PR #2 (Sprint 1 closeout); docs/SPRINT_1_CLOSEOUT_STATUS.md'
pb(1, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; docs/DEVELOPMENT.md')
pb(2, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; docker-compose.yml, .env.example')
pb(3, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; docs/DEVELOPMENT.md (PR checklist)')
pb(4, 'EP01', [1, 2], DONE, '2026-09-26', S1_EVID + '; .github/workflows/ci.yml (backend-quality, backend, frontend)',
   'Carry-over task in Sprint 2 workbook: fix CI PHP version.')
pb(5, 'EP01', [1], DONE, '2026-09-26', S1_EVID)
pb(6, 'EP01', [1], DONE, '2026-09-26', S1_EVID, 'Demo-level auth: one active bearer token per account.')
pb(7, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; PR #4 (SMTP delivery)')
pb(8, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; AuthenticateToken, EnsureRole middleware')
pb(9, 'EP01', [1], DONE, '2026-09-26', S1_EVID + '; PR #3')
pb(10, 'EP01', [1], DONE, '2026-09-26', S1_EVID)
pb(11, 'EP01', [1], DONE, '2026-09-26', S1_EVID)
pb(12, 'EP02', [1], DONE, '2026-09-26', S1_EVID, 'No antivirus / content inspection.')
pb(13, 'EP02', [1, 2], DONE, '2026-10-05', 'PR #7 (processing runs, status state machine); docs/SPRINT_2_E2E_EVIDENCE.md',
   'Partial at Sprint 1 closeout (no pipeline transitions); completed in Sprint 2.')
pb(14, 'EP02', [1], DONE, '2026-09-26', S1_EVID)
S2_EVID = 'PR #7, PR #8; docs/SPRINT_2_EXECUTION_PLAN.md, docs/SPRINT_2_E2E_EVIDENCE.md'
pb(15, 'EP02', [2], DONE, '2026-10-05', S2_EVID, 'Text-based PDF only; scanned PDF returns NO_EXTRACTABLE_TEXT (OCR is future work).')
pb(16, 'EP02', [2], DONE, '2026-10-05', S2_EVID + '; legacy DOC metadata commit')
pb(17, 'EP02', [2], DONE, '2026-10-05', S2_EVID)
pb(18, 'EP02', [2], DONE, '2026-10-05', S2_EVID + '; structure metadata extended in PR #28')
pb(19, 'EP02', [2], DONE, '2026-10-05', S2_EVID, 'Implemented with Gemini gemini-embedding-2 (768-d), not a local embedding model.')
pb(20, 'EP02', [2], DONE, '2026-10-05', S2_EVID)
pb(21, 'EP02', [2], DONE, '2026-10-05', S2_EVID + '; neighbour expansion in ai-service/app/services/retrieval.py')
pb(22, 'EP02', [], BACKLOG, None, '',
   'Not in the Sprint 2 workbook and not implemented: only neighbour expansion / context limit exist, no re-ranker. '
   'Not part of the Sprint 3/4 plan (Project Plan 8.1), so it stays in the Backlog; candidate ablation component for the research evaluation.')
pb(23, 'EP02', [2], DONE, '2026-10-05', S2_EVID + ' (evidence-only RAG with validated citations)')
S3_EVID = 'PR #9; docs/SPRINT_3_EXECUTION_STATUS.md'
pb(24, 'EP03', [3], DONE, '2026-10-06', S3_EVID)
pb(25, 'EP04', [3], DONE, '2026-10-16', 'PR #17, PR #18; docs/SPRINT_4_PHASE1_EVIDENCE.md')
pb(26, 'EP05', [4], DONE, '2026-10-16', 'PR #19; docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md',
   'Mindmap editing limited to node labels; no image/PDF export.')
pb(27, 'EP05', [4], DONE, '2026-10-16', 'PR #19; docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md',
   'No media, no PPTX/PDF export.')
pb(28, 'EP03', [3], DONE, '2026-10-06', S3_EVID + ' (Pydantic structured-output validation)')
pb(29, 'EP03', [3], DONE, '2026-10-06', S3_EVID + '; simplified settings in PR #23 (19/10)')
pb(30, 'EP03', [3], DONE, '2026-10-06', S3_EVID)
pb(31, 'EP03', [3], DONE, '2026-10-06', S3_EVID)
pb(32, 'EP03', [3], DONE, '2026-10-20', 'PR #24; docs/PRIORITY_3_4_EXECUTION_STATUS.md',
   'Covered by automated tests; live Gemini regenerate E2E not yet run (follow-up task in Sprint 4).')
pb(33, 'EP03', [3], DONE, '2026-10-06', S3_EVID + '; published_version_id in PR #24')
pb(34, 'EP03', [3], DONE, '2026-10-20', S3_EVID + '; version history & restore in PR #24')
pb(35, 'EP06', [3], DONE, '2026-10-06', S3_EVID)
pb(36, 'EP03', [3], DONE, '2026-10-06', S3_EVID)
pb(37, 'EP06', [4], DONE, '2026-10-16', 'PR #17, PR #19; docs/SPRINT_4_PHASE1_EVIDENCE.md, docs/SPRINT_4_MINDMAP_SLIDES_EVIDENCE.md')
pb(38, 'EP06', [4], DONE, '2026-10-20', 'PR #24; docs/PRIORITY_3_4_EXECUTION_STATUS.md')
pb(39, 'EP06', [4], DONE, '2026-10-20', 'PR #24; docs/PRIORITY_3_4_EXECUTION_STATUS.md',
   'No trend charts or CSV/PDF export.')
pb(40, 'EP08', [4], SELECTED, None, '', 'Not started: no dataset, ground truth or annotation in the repository yet.')
pb(41, 'EP08', [4], SELECTED, None, '', 'Not started.')
pb(42, 'EP08', [4], SELECTED, None, '', 'Not started.')

# ---------------------------------------------------------------- Sprint 3/4 sub-tasks (Project Plan 8.1, role matrix)
# Sub-tasks for Sprint 1-4 come from the Sprint workbooks. Only PB22 (moved out of the sprint plan) keeps a
# breakdown here; it stays in the Backlog until the team schedules it.
PLAN_SUBTASKS = {
    'PB22': [('AI', 'Implement re-ranking of retrieved chunks', 5, NGUYEN),
             ('AI', 'Control context budget and de-duplicate context', 3, VUONG),
             ('QA', 'Compare re-ranked context with basic Top-K retrieval', 4, HUNG)],
}

# ---------------------------------------------------------------- added scope (PB43+), delivered outside the 42 baseline PBs
# id, title, epic, sprint, resolved, evidence, statement, retro SP, priority, subtasks [(prefix, summary, member)]
ADDED = [
    (43, 'Welcome Email & SMTP Delivery', 'EP01', 1, '2026-09-26', 'PR #4',
     'As a User, I want to receive a welcome e-mail and password-reset e-mails through a real SMTP provider so that account notifications reach my inbox.',
     2, 'Medium', [('BE', 'Configure Gmail SMTP with Mailpit fallback', KHOA), ('BE', 'Send WelcomeMail after registration', KHOA)]),
    (44, 'Vietnamese UI Localization', 'EP01', 1, '2026-09-26', 'PR #5',
     'As a User, I want the interface in Vietnamese so that DTU lecturers and students can use the system comfortably.',
     3, 'Medium', [('FE', 'Localize all views and messages to Vietnamese', HUNG)]),
    (45, 'Course Join Code & Student Enrollment Management', 'EP01', 1, '2026-10-07', 'Commits f4fa9a6, a9c3106; PR #11',
     'As a Lecturer, I want a course join code and a student roster so that students can enroll themselves and I can manage enrollment.',
     5, 'High', [('BE', 'Add enrollment code and join-by-code API', KHOA), ('BE', 'Lecturer enroll/unenroll student API (history preserved)', KHOA),
                 ('FE', 'Join-code card and student roster UI', HUNG), ('QA', 'Test enrollment and join-code rules', VUONG)]),
    (46, 'Background Task Center', 'EP07', 1, '2026-10-06', 'Commit f4fa9a6; BackgroundTaskController',
     'As a Lecturer, I want a global task center so that I can follow document processing and generation jobs and retry failures.',
     5, 'High', [('BE', 'Background task status API', NGUYEN), ('FE', 'BackgroundTaskCenter component and polling store', HUNG)]),
    (47, 'Course & Learning-Object Deletion', 'EP01', 1, '2026-10-07', 'PR #9, PR #14',
     'As a Lecturer, I want to delete a course or a learning object safely so that obsolete content and its vectors are removed.',
     3, 'Medium', [('BE', 'Course deletion with vector cleanup and running-task guard', KHOA), ('BE', 'Cascade deletion of learning objects', KHOA),
                   ('FE', 'Confirmation modals for destructive actions', HUNG), ('QA', 'Deletion API tests', VUONG)]),
    (48, 'Math Formula Rendering (KaTeX) & Formula Correction', 'EP03', 1, '2026-10-07', 'PR #11, PR #12',
     'As a Student, I want mathematical formulas rendered correctly so that generated content from technical textbooks is readable.',
     3, 'Medium', [('FE', 'MathText component with KaTeX', HUNG), ('AI', 'Formula audit and auto-correction rules in generation prompt', NGUYEN)]),
    (49, 'Container Startup Hardening', 'EP07', 1, '2026-10-07', 'PR #13',
     'As a Developer, I want the stack to start reliably so that the API never serves 502 errors after a cold start.',
     2, 'Medium', [('BE', 'Database readiness wait in API container', NGUYEN), ('FE', 'Nginx dynamic DNS resolver for upstream', HUNG)]),
    (50, 'Demo Partial Ingestion (max_pages)', 'EP02', 1, '2026-10-07', 'PR #14',
     'As a Lecturer, I want to process only the first pages of a large document so that a demo finishes within free-tier limits.',
     2, 'Low', [('AI', 'Support max_pages in the ingestion pipeline', VUONG), ('FE', 'Processing mode selector', HUNG)]),
    (51, 'Coursera-style UI/UX Redesign', 'EP01', 2, '2026-10-10', 'PR #15',
     'As a User, I want a consistent, modern EdTech interface so that the platform is easy and pleasant to use.',
     8, 'Medium', [('FE', 'Design tokens in assets/main.css', HUNG), ('FE', 'Redesign topbar, sidebar and course cards', HUNG),
                   ('FE', 'Redesign course detail, quiz and authentication screens', HUNG)]),
    (52, 'Timed Quiz with Backend-enforced Deadline', 'EP03', 2, '2026-10-19', 'PR #20; docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md',
     'As a Lecturer, I want quizzes with a time limit enforced by the server so that attempts are fair.',
     5, 'High', [('BE', 'Attempt timing and deadline enforcement', KHOA), ('BE', 'Save draft answers during an attempt', KHOA),
                 ('FE', 'Countdown timer in Quiz player', HUNG), ('QA', 'Timed attempt tests', VUONG)]),
    (53, 'Lecturer Quiz Results Report', 'EP03', 2, '2026-10-19', 'PR #20',
     'As a Lecturer, I want to see quiz results per student and per attempt so that I can review learning outcomes.',
     3, 'Medium', [('BE', 'Lecturer quiz result API', KHOA), ('FE', 'Quiz results view', HUNG)]),
    (54, 'FSRS Flashcard Study (Review / Learn / Test)', 'EP04', 2, '2026-10-19', 'PR #20; docs/LEARNING_EXPERIENCE_STATUS_2026-10-17.md',
     'As a Student, I want to study flashcards with FSRS scheduling, learn mode and test mode so that I retain knowledge over time.',
     8, 'High', [('AI', 'FSRS scheduling service', VUONG), ('BE', 'Study session, review log and test attempt API', KHOA),
                 ('FE', 'Student flashcard review/learn/test modes', HUNG), ('QA', 'FSRS schedule tests', VUONG)]),
    (55, 'RAG Source Preview before Generation', 'EP02', 2, '2026-10-20', 'PR #23',
     'As a Lecturer, I want to preview the source passages before generating so that I know the content will be grounded.',
     3, 'Medium', [('AI', 'Source preview endpoint', NGUYEN), ('BE', 'Source preview controller', NGUYEN), ('FE', 'Source preview panel', HUNG)]),
    (56, 'Student Progress Experience', 'EP06', 2, '2026-10-20', 'PR #25; docs/STUDENT_PROGRESS_EXPERIENCE_STATUS.md',
     'As a Student, I want a dashboard and a progress page built from my real learning data so that I can see what to study next.',
     5, 'Medium', [('BE', 'Student progress API', KHOA), ('FE', 'Student dashboard and progress view', HUNG), ('QA', 'Progress API tests', VUONG)]),
    (57, 'Lecturer Analytics Drill-down', 'EP06', 2, '2026-10-20', 'PR #24; docs/PRIORITY_3_4_EXECUTION_STATUS.md',
     'As a Lecturer, I want to drill down by student, learning object and activity so that I can find who needs support.',
     5, 'Medium', [('BE', 'Drill-down endpoints (students, learning objects, activity)', KHOA), ('FE', 'Analytics tabs and drill-down views', HUNG)]),
    (58, 'Admin Control Center & Audit Log', 'EP07', 2, '2026-10-21', 'PR #26; docs/ADMIN_CONTROL_CENTER_STATUS.md',
     'As an Administrator, I want an operations dashboard, impact-checked account changes and an audit trail so that I can manage the system safely.',
     8, 'High', [('BE', 'Admin dashboard metrics API', KHOA), ('BE', 'Suspension impact analysis and audit log', KHOA),
                 ('FE', 'Admin dashboard, users and audit log views', HUNG), ('QA', 'Admin control center API tests', VUONG)]),
    (59, 'Resumable Ingestion Checkpoints & Retry Hardening', 'EP02', 2, '2026-10-21', 'PR #27; docs/RAG_INGESTION_RELIABILITY.md',
     'As the System, I want embedding batches checkpointed and retried with backoff so that large documents survive rate limits without duplicates.',
     8, 'High', [('AI', 'Staging-collection checkpoints for embedding batches', VUONG), ('AI', 'Bounded exponential backoff and per-document lock', NGUYEN),
                 ('BE', 'Guard manual retry runs against active locks', NGUYEN), ('QA', 'Resumable ingestion tests', VUONG)]),
    (60, 'Hierarchical Whole-document RAG & Canonical Outline', 'EP05', 3, '2026-10-23', 'PR #28; docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md',
     'As a Lecturer, I want learning objects synthesized from the whole document structure so that Mindmaps and Slides cover every chapter.',
     13, 'High', [('AI', 'Structured chunks and canonical outline extraction', VUONG), ('AI', 'Map-reduce synthesis with SQLite cache', NGUYEN),
                  ('AI', 'Quality gate and citation-scope checks', NGUYEN), ('BE', 'Document sections migration and model', KHOA),
                  ('FE', 'Progressive Mindmap viewer', HUNG)]),
    (61, 'AI-service Modular Refactor', 'EP07', 3, '2026-11-04', 'PR #30; docs/CODEBASE_GUIDE_VI.md section 20 (PR #31)',
     'As a Developer, I want the AI service split into routers, services and generators so that it is maintainable without changing behaviour.',
     5, 'Medium', [('AI', 'Split ai-service main.py into app/ package', NGUYEN), ('QA', 'Regression: pytest and OpenAPI parity check', VUONG)]),
]

# ---------------------------------------------------------------- non-story tasks per sprint (Project Plan 8.1 + workbooks)
# (sprint, epic or None, summary, hours, assignee, status, resolved, labels)
# Work that is real but outside the Project Plan 8.1 sprint scope stays in the Backlog (no sprint, no hours in a sprint).
PLAN_TASKS = [
    (None, 'EP09', '[DOC] Prepare the Midterm document package (Ver 1.0) in sample_document/', 8, NGUYEN, IN_PROGRESS, None, ['midterm', 'out-of-plan']),
    (None, 'EP09', '[DOC] Set up Jira Product Backlog and Sprint Backlog', 4, NGUYEN, IN_PROGRESS, None, ['midterm', 'out-of-plan']),
    (None, None, '[SPR3] Conduct Sprint Review and Retrospective', 2, NGUYEN, BACKLOG, None, ['ceremony', 'out-of-plan']),
    (None, None, '[SPR4] Conduct Sprint Review and Retrospective', 2, NGUYEN, BACKLOG, None, ['ceremony', 'out-of-plan']),
    (None, 'EP09', '[QA] Create / update Sprint 4 Test Plan', 2, VUONG, BACKLOG, None, ['out-of-plan']),
    (None, 'EP03', '[QA] Live-provider E2E for learning-object regenerate (PB32 follow-up)', 2, VUONG, BACKLOG, None, ['pb32', 'out-of-plan']),
    (None, 'EP07', '[BE] Rotate the Gemini API key exposed in commit history', 1, NGUYEN, BACKLOG, None, ['security', 'out-of-plan']),
]
QA_TASKS = [('System-wide functional testing', 16, VUONG), ('Authentication and RBAC testing', 8, KHOA),
            ('Document processing testing', 8, VUONG), ('Retrieval and RAG testing', 10, NGUYEN),
            ('Learning-object quality testing', 10, NGUYEN), ('Student learning workflow testing', 6, HUNG),
            ('API and integration testing', 8, KHOA), ('Regression testing', 8, HUNG),
            ('Bug fixing', 12, KHOA), ('Final QA verification', 6, VUONG)]
REL_TASKS = [('Production deployment', 8, NGUYEN), ('Deployment verification', 6, KHOA),
             ('Final database/data verification', 4, KHOA), ('Final system validation', 8, VUONG),
             ('Research result finalization', 8, NGUYEN), ('Technical documentation finalization', 6, HUNG),
             ('Final demo preparation', 6, HUNG), ('Code freeze and submission', 4, NGUYEN),
             ('Final backup / release package', 6, VUONG)]
PHASE_TASKS = []   # (sprint, summary, hours, assignee, labels, start, due)

# ---------------------------------------------------------------- helpers
FIB = [1, 2, 3, 5, 8, 13]

def hours_to_sp(hours: float) -> int:
    """Closest Fibonacci value to hours / 3.5 (1 SP ~ 3-4 h); ties round up."""
    x = hours / 3.5
    return min(FIB, key=lambda f: (abs(f - x), -f))

PREFIX_OVERRIDES = {
    'Create unit-test foundation': 'QA',
    'Implement logout and session handling': 'FE',
    'Define chunk configuration version and metadata schema': 'AI',
}
# Sprint 3/4 workbook rows (Project Plan 8.1 wording)
for _p, _names in {
    'AI': ['Design the Quiz schema', 'Implement Quiz generation service', 'Implement question validation',
           'Flashcard schema design', 'Implement Flashcard generation', 'Design the Mindmap schema',
           'Implement Mindmap generation', 'Design the Interactive Slide schema', 'Implement Slide generation',
           'Prepare the dataset', 'Select and standardize documents', 'Establish the ground truth',
           'Implement baseline RAG', 'Implement proposed RAG configuration', 'Retrieval evaluation',
           'Generation evaluation', 'Research pipeline execution and bug fixing'],
    'FE': ['Implement Quiz preview', 'Implement Flashcard preview', 'Implement edit UI', 'Implement regenerate UI',
           'Implement lecturer publish UI', 'Implement course learning page', 'Implement Quiz player',
           'Implement Flashcard player', 'Implement Mindmap rendering', 'Implement Slide renderer',
           'Implement slide navigation/interaction'],
    'BE': ['Implement learning-object draft model', 'Implement preview API', 'Implement edit API',
           'Implement regenerate API', 'Implement approval workflow', 'Implement publication status',
           'Implement publish API', 'Implement published-object access', 'Design the learning event model',
           'Implement event recording API', 'Implement Quiz attempt recording', 'Implement basic lecturer analytics'],
    'QA': ['Quiz unit/integration testing', 'Flashcard validation/testing', 'Student access testing',
           'Mindmap validation', 'Annotation and validation'],
}.items():
    for _n in _names:
        PREFIX_OVERRIDES[_n] = _p

# Stories with no sub-task in any workbook (Project Plan 8.1 has no breakdown for them)
DEFAULT_OWNER = {'PB29': KHOA, 'PB37': HUNG, 'PB42': NGUYEN}

def prefix_for_workbook_task(desc: str) -> str:
    if desc in PREFIX_OVERRIDES:
        return PREFIX_OVERRIDES[desc]
    d = desc.lower()
    if 'ui' in d.split() or d.endswith(' ui') or 'vue frontend' in d or 'display' in d:
        return 'FE'
    if d.startswith(('test', 'validate', 'integration test', 'run demo', 'write ')) or 'linting' in d:
        return 'QA'
    ai_words = ('pdf extraction', 'docx', 'legacy doc', 'cleaning', 'chunking', 'embedding', 'chromadb',
                'similarity search', 'rag prototype', 'fastapi')
    if any(w in d for w in ai_words):
        return 'AI'
    return 'BE'

def read_user_stories():
    d = docx.Document(os.path.join(REF, 'C1SE32_UserStory_FTLS_ver1.1.docx'))
    stories, backlog = {}, []
    for t in d.tables:
        first = t.rows[0].cells[0].text.strip()
        if first == 'ID':
            rows = {r.cells[0].text.strip(): r.cells[-1].text.strip() for r in t.rows}
            us_id = rows['ID']
            as_a = next(k for k in rows if k.lower().startswith('as a') or k.lower().startswith('as an') or k.lower().startswith('as the'))
            stories[us_id] = dict(statement=f'{as_a}, {rows[as_a]}', feature=rows.get('Feature', ''),
                                  ac=[x.strip() for x in rows.get('Acceptance Criteria', '').split('\n') if x.strip()])
        elif first == 'PB ID':
            for r in t.rows[1:]:
                c = [x.text.strip() for x in r.cells]
                backlog.append(dict(pb=c[0], us=c[1], feature=c[2], actor=c[3], priority=c[4],
                                    sprint=c[5], hours=float(c[6].rstrip('h'))))
    return stories, backlog

def read_workbook(path):
    """Rows of the Estimate sheet with planned start/due derived from the daily remaining-effort columns.

    The value under a date is the remaining effort at the start of that day, so work on day d is
    value[d] - value[d+1]; planned start/due are the first/last days with work.
    """
    ws = openpyxl.load_workbook(path, data_only=True)['Estimate']
    rows, dates = [], None
    for r in ws.iter_rows(values_only=True):
        if r[0] == 'PB ID':
            dates = [d.strftime('%Y-%m-%d') for d in r[5:19]]
            continue
        if dates is None:
            continue
        if r[0] in (None, 'TOTAL') or r[3] == 'TOTAL':
            break
        series = [float(v or 0) for v in r[5:19]]
        work = [d for d in range(len(series) - 1) if series[d] - series[d + 1] > 1e-9]
        rows.append(dict(pb=str(r[0]).strip(), desc=str(r[1]).strip(), who=str(r[3]).strip(), hours=float(r[4]),
                         start=dates[work[0]] if work else dates[0], due=dates[work[-1]] if work else dates[-1]))
    return rows

def spread_dates(tasks, first_day, last_day):
    """Planned start/due for QA/Release tasks: consecutive slices of the phase proportional to hours."""
    import datetime as _d
    d0 = _d.date.fromisoformat(first_day)
    days = (_d.date.fromisoformat(last_day) - d0).days + 1
    total = sum(h for _, h, _ in tasks)
    out, cum = [], 0.0
    for _, h, _ in tasks:
        s = int(cum / total * days)
        cum += h
        e = min(days - 1, max(s, int(round(cum / total * days)) - 1))
        out.append(((d0 + _d.timedelta(days=s)).isoformat(), (d0 + _d.timedelta(days=e)).isoformat()))
    return out

def dt(day: str | None, hhmm: str = '18:00') -> str:
    return f'{day} {hhmm}' if day else ''

# ---------------------------------------------------------------- build issues
issues = []          # dicts with unified keys
counter = [0]

def new_id():
    counter[0] += 1
    return str(counter[0])

def add(**kw):
    kw.setdefault('labels', [])
    kw.setdefault('sprints', [])
    kw.setdefault('sp', '')
    kw.setdefault('hours', '')
    kw.setdefault('parent', '')
    kw.setdefault('priority', 'Medium')
    kw.setdefault('created', BACKLOG_CREATED)
    kw.setdefault('resolved', '')
    kw['id'] = new_id()
    issues.append(kw)
    return kw['id']

stories, backlog = read_user_stories()
SAMPLE = os.path.join(ROOT, 'sample_document')
WORKBOOKS = {1: os.path.join(REF, 'C1SE32_FLTS_Sprint1_Capstone.xlsx'),
             2: os.path.join(REF, 'C1SE32_FLTS_Sprint2_Capstone.xlsx'),
             3: os.path.join(SAMPLE, 'C1SE32_FLTS_Sprint3_Capstone.xlsx'),   # draft, built from Project Plan 8.1
             4: os.path.join(SAMPLE, 'C1SE32_FLTS_Sprint4_Capstone.xlsx')}   # draft, built from Project Plan 8.1
all_wb = []
for _n, _path in WORKBOOKS.items():
    for t in read_workbook(_path):
        t['sprint'] = _n
        all_wb.append(t)

for _key, _tasks, _prefix, _label in (('QA', QA_TASKS, 'QA', 'qa-phase'), ('REL', REL_TASKS, 'REL', 'release')):
    for i, ((name, h, who), (s, e)) in enumerate(zip(_tasks, spread_dates(_tasks, SPRINT_START[_key], SPRINT_END[_key])),
                                                 1 if _key == 'QA' else 1):
        num = f"{5 if _key == 'QA' else 6}.{i}"
        PHASE_TASKS.append((_key, f'[{_prefix}] {num} {name}', h, who, [_label], s, e))

# Epics
epic_id, epic_items = {}, defaultdict(list)
for code, name, desc in EPICS:
    epic_id[code] = add(type='Epic', summary=f'{code} - {name}', description=desc, status='', assignee=NGUYEN,
                        labels=[code.lower()], priority='High')

def sprint_names(keys):
    return [SPRINT[k] for k in keys]

# Baseline stories PB01-PB42
for row in backlog:
    pbid, meta = row['pb'], E[row['pb']]
    us = stories[row['us']]
    planned = int(row['sprint'].split()[-1])
    early = bool(meta['sprints']) and meta['resolved'] and meta['resolved'] < SPRINT_START[meta['sprints'][0]]
    labels = [pbid.lower(), 'baseline-scope']
    if not meta['sprints']:
        labels += ['carry-over', 'out-of-plan']
    elif len(meta['sprints']) > 1 or meta['sprints'][0] != planned:
        labels.append('carry-over')
    if early:
        labels.append('delivered-early')
    if meta['epic'] == 'EP08':
        labels.append('research')
    lines = [f"*User Story ({row['us']}):* {us['statement']}",
             f"*Actor:* {row['actor']}  |  *Traceability:* {pbid} <-> {row['us']}  |  *Planned:* Sprint {planned}  |  "
             f"*Original estimate:* {row['hours']:g}h (= {hours_to_sp(row['hours'])} SP)",
             '', 'h4. Acceptance Criteria'] + [f'* {a}' for a in us['ac']]
    if meta['resolved'] or meta['evidence']:
        lines += ['', 'h4. Delivery evidence']
        if meta['resolved']:
            lines.append(f"* Actual completion: {meta['resolved']}" + (' (before the planned sprint started)' if early else ''))
        if meta['evidence']:
            lines.append(f"* {meta['evidence']}")
    if meta['note']:
        lines += ['', 'h4. Notes / known limitations', f"* {meta['note']}"]
    sid = add(type='Story', summary=f"[{pbid}] {row['feature']}", description='\n'.join(lines), status=meta['status'],
              parent=epic_id[meta['epic']], priority=row['priority'], sp=hours_to_sp(row['hours']),
              sprints=sprint_names(meta['sprints']), labels=labels, resolved=dt(meta['resolved']), pb=pbid,
              epic=meta['epic'])
    epic_items[meta['epic']].append(sid)

    # sub-tasks: workbook (Sprint 1/2) first, otherwise Project Plan breakdown
    subs = [t for t in all_wb if t['pb'] == pbid]
    owner_hours = defaultdict(float)
    if subs:
        for t in subs:
            who = SHORT[t['who']]
            owner_hours[who] += t['hours']
            sub_done = meta['status'] == DONE
            add(type='Sub-task', summary=f"[{prefix_for_workbook_task(t['desc'])}] {t['desc']}",
                description=f"From Sprint {t['sprint']} workbook ({pbid}). Planned owner: {t['who']}. "
                            f"Planned schedule: {t['start']} to {t['due']}.",
                status=DONE if sub_done else meta['status'], parent=sid, assignee=who, hours=t['hours'],
                labels=[pbid.lower(), f"sprint{t['sprint']}-workbook"],
                resolved=dt(meta['resolved']) if sub_done else '', priority=row['priority'],
                work_sprint=SPRINT[t['sprint']], start=t['start'], due=t['due'])
    else:
        for pre, summ, h, who in PLAN_SUBTASKS.get(pbid, []):
            owner_hours[who] += h
            add(type='Sub-task', summary=f'[{pre}] {summ}', description=f'Proposed breakdown for {pbid}; not scheduled in a sprint yet.',
                status=meta['status'], parent=sid, assignee=who, hours=h, labels=[pbid.lower(), 'out-of-plan'],
                priority=row['priority'], created=TODAY)
    issues[int(sid) - 1]['assignee'] = (max(owner_hours, key=owner_hours.get) if owner_hours
                                        else DEFAULT_OWNER.get(pbid, NGUYEN))

# Added-scope stories PB43+
for n, title, epic, spr, resolved, evid, statement, sp, prio, subs in ADDED:
    pbid = f'PB{n}'
    desc = '\n'.join([f'*User Story:* {statement}',
                      '*Scope:* added after Product Backlog v1.0 (not in User Story v1.1). Story points are a retro-estimate for the team to confirm. Start/Due date = actual delivery date (no planned schedule existed).',
                      '', 'h4. Delivery evidence', f'* Actual completion: {resolved}', f'* {evid}'])
    count = defaultdict(int)
    for _, _, who in subs:
        count[who] += 1
    sid = add(type='Story', summary=f'[{pbid}] {title}', description=desc, status=DONE, parent=epic_id[epic],
              priority=prio, sp=sp, sprints=[SPRINT[spr]], labels=[pbid.lower(), 'added-scope', 'retro-estimate'],
              created=dt(resolved, '09:00'), resolved=dt(resolved), assignee=max(count, key=count.get), pb=pbid, epic=epic,
              start=resolved, due=resolved)   # no plan existed: Start/Due = actual delivery (merge) date
    epic_items[epic].append(sid)
    for pre, summ, who in subs:
        add(type='Sub-task', summary=f'[{pre}] {summ}', description=f'Added-scope work for {pbid}; hours not planned in advance.',
            status=DONE, parent=sid, assignee=who, labels=[pbid.lower(), 'added-scope'],
            created=dt(resolved, '09:00'), resolved=dt(resolved), priority=prio, start=resolved, due=resolved)

# Sprint-level tasks from the four workbooks (ceremonies, integration, research execution)
SPR_EPIC = {'Integrate, fix bugs and prepare the midterm demo': 'EP09', 'Full learning-object integration': 'EP09',
            'Research pipeline execution and bug fixing': 'EP08'}
for t in all_wb:
    if not t['pb'].startswith('SPR'):
        continue
    is_ceremony = any(k in t['desc'] for k in ('Meeting', 'Review', 'Backlog'))
    labels = ['ceremony' if is_ceremony else 'team-activity']
    pre = 'QA' if 'Test Plan' in t['desc'] or 'regression' in t['desc'].lower() else t['pb']
    if t['sprint'] in (1, 2) or (t['sprint'] == 3 and is_ceremony):
        status, resolved = DONE, dt(t['due'])
        labels.append('confirm-status')
    elif t['sprint'] == 3:
        status, resolved = IN_PROGRESS, ''
    else:
        status, resolved = SELECTED, ''
    epic = 'EP09' if pre == 'QA' else SPR_EPIC.get(t['desc'])
    add(type='Task', summary=f"[{pre}] {t['desc']}",
        description=f"From Sprint {t['sprint']} workbook. Owner in workbook: {t['who']}. Planned schedule: {t['start']} to {t['due']}.",
        status=status, assignee=SHORT[t['who']], hours=t['hours'], sprints=[SPRINT[t['sprint']]], labels=labels,
        resolved=resolved, parent=epic_id[epic] if epic else '', start=t['start'], due=t['due'])
for spr, summ, h, who, labels, s, e in PHASE_TASKS:
    add(type='Task', summary=summ, description=f'From Project Plan v1.0 section 8.1. Planned schedule: {s} to {e}.',
        status=BACKLOG, assignee=who, hours=h, sprints=[SPRINT[spr]], labels=labels, parent=epic_id['EP09'],
        created=TODAY, start=s, due=e)
for spr, epic, summ, h, who, status, resolved, labels in PLAN_TASKS:
    add(type='Task', summary=summ, description='Outside the Project Plan 8.1 sprint scope; kept in the Backlog.',
        status=status, assignee=who, hours=h, sprints=[], labels=labels, resolved=dt(resolved),
        parent=epic_id[epic] if epic else '', created=TODAY)

# Planned start/due for stories (from their sub-tasks) and epics (from their children)
def _roll_up(parent_id):
    kids = [i for i in issues if i['parent'] == parent_id and i.get('start')]
    if kids:
        p = issues[int(parent_id) - 1]
        p['start'] = min(k['start'] for k in kids)
        p['due'] = max(k['due'] for k in kids)
for i in issues:
    if i['type'] == 'Story':
        _roll_up(i['id'])
        if not i.get('start') and 'baseline-scope' in i['labels'] and i['sprints']:
            key = next(k for k, v in SPRINT.items() if v == i['sprints'][-1])
            i['start'], i['due'] = SPRINT_START[key], SPRINT_END[key]
for code in epic_id:
    _roll_up(epic_id[code])

# Epic status / resolution from children
for code, _, _ in EPICS:
    eid = epic_id[code]
    kids = [i for i in issues if i['parent'] == eid]
    statuses = {k['status'] for k in kids}
    ep = issues[int(eid) - 1]
    if statuses == {DONE}:
        ep['status'] = DONE
        ep['resolved'] = max(k['resolved'] for k in kids)
    elif statuses & {DONE, IN_PROGRESS}:
        ep['status'] = IN_PROGRESS
    else:
        ep['status'] = SELECTED if SELECTED in statuses else BACKLOG

# ---------------------------------------------------------------- write CSV
MAX_LABELS = max(len(i['labels']) for i in issues)
MAX_SPRINTS = max(len(i['sprints']) for i in issues)
HEADER = (['Issue ID', 'Parent', 'Issue Type', 'Summary', 'Description', 'Priority', 'Status', 'Resolution',
           'Assignee', 'Reporter', 'Story Points', 'Original Estimate', 'Created', 'Resolved',
           'Start date', 'Due date']
          + ['Sprint'] * MAX_SPRINTS + ['Labels'] * MAX_LABELS)

def row_of(i):
    return ([i['id'], i['parent'], i['type'], i['summary'], i['description'], i['priority'], i['status'],
             'Done' if i['status'] == DONE else '', i.get('assignee', ''), REPORTER, i['sp'],
             int(i['hours'] * 3600) if i['hours'] != '' else '', i['created'], i['resolved'],
             dt(i.get('start'), '09:00'), dt(i.get('due'), '17:00')]
            + (i['sprints'] + [''] * MAX_SPRINTS)[:MAX_SPRINTS] + (i['labels'] + [''] * MAX_LABELS)[:MAX_LABELS])

def write_csv(path, items):
    with open(path, 'w', encoding='utf-8', newline='') as f:
        w = csv.writer(f, quoting=csv.QUOTE_ALL)
        w.writerow(HEADER)
        for i in items:
            w.writerow(row_of(i))

write_csv(os.path.join(OUT, 'FLTS_Jira_Import.csv'), issues)
# small test file: EP01, PB01 and its sub-tasks
test_ids = {epic_id['EP01']}
pb01 = next(i for i in issues if i.get('pb') == 'PB01')
test_ids.add(pb01['id'])
test_ids |= {i['id'] for i in issues if i['parent'] == pb01['id']}
write_csv(os.path.join(OUT, 'FLTS_Jira_Import_TEST.csv'), [i for i in issues if i['id'] in test_ids])

# ---------------------------------------------------------------- review workbook
wb = openpyxl.Workbook()
ws = wb.active
ws.title = 'All issues'
cols = ['Issue ID', 'Parent', 'Issue Type', 'Summary', 'Status', 'Assignee', 'Story Points', 'Hours', 'Sprint(s)',
        'Labels', 'Created', 'Resolved', 'Start date', 'Due date', 'Description']
ws.append(cols)
for i in issues:
    ws.append([int(i['id']), int(i['parent']) if i['parent'] else None, i['type'], i['summary'], i['status'],
               i.get('assignee', ''), i['sp'] or None, i['hours'] if i['hours'] != '' else None,
               ', '.join(i['sprints']), ', '.join(i['labels']), i['created'], i['resolved'],
               i.get('start', ''), i.get('due', ''), i['description']])
widths = [8, 8, 10, 60, 22, 26, 8, 8, 34, 40, 17, 17, 12, 12, 80]
for idx, w_ in enumerate(widths):
    ws.column_dimensions[chr(65 + idx)].width = w_
for c in ws[1]:
    c.font = Font(bold=True, color='FFFFFF')
    c.fill = PatternFill('solid', fgColor='1F4E79')
ws.freeze_panes = 'A2'
ws.auto_filter.ref = ws.dimensions
for r in ws.iter_rows(min_row=2):
    r[14].alignment = Alignment(wrap_text=False)

# summary sheet: hours and SP per sprint and member (story SP counted for stories; hours from sub-tasks/tasks)
sm = wb.create_sheet('Sprint summary')
parent_sprint = {i['id']: i['sprints'] for i in issues}
hours, open_hours = defaultdict(float), defaultdict(float)
sp_base, sp_added = defaultdict(float), defaultdict(float)
for i in issues:
    spr = i['sprints'] or parent_sprint.get(i['parent'], [])
    if not spr:
        continue
    if i['type'] == 'Story':
        (sp_added if 'added-scope' in i['labels'] else sp_base)[spr[-1]] += i['sp'] or 0
    if i['hours'] != '':
        where = i.get('work_sprint') or spr[-1]
        hours[(where, i.get('assignee', ''))] += i['hours']
        if i['status'] != DONE:
            open_hours[(where, i.get('assignee', ''))] += i['hours']
MEMBERS = (NGUYEN, KHOA, HUNG, VUONG)
sm.append(['Sprint', 'SP baseline (PB01-42)', 'SP added scope (PB43+)'] + list(MEMBERS) + ['Total hours', 'Open hours (not Done)']
          + [f'Open: {m}' for m in MEMBERS])
for key in SPRINT:
    name = SPRINT[key]
    per = [hours[(name, m)] for m in MEMBERS]
    opn = [open_hours[(name, m)] for m in MEMBERS]
    sm.append([name, sp_base[name], sp_added[name]] + per + [sum(per), sum(opn)] + opn)
for c in sm[1]:
    c.font = Font(bold=True)
    c.alignment = Alignment(wrap_text=True)
for idx, w_ in enumerate([38, 12, 12, 14, 14, 14, 14, 10, 12, 12, 12, 12, 12]):
    sm.column_dimensions[chr(65 + idx)].width = w_
sm.append([])
sm.append(['Hours come from sub-task/task estimates (Sprint workbooks for Sprint 1-2, Project Plan 8.1 for later sprints).'])
sm.append(['Carry-over sub-tasks are counted in the sprint where the workbook planned them; carry-over story SP is counted in its last sprint.'])
sm.append(['Added-scope stories (PB43+) have retro-estimated SP and no hours. Capacity per sprint = 128 h (4 x 32 h).'])
wb.save(os.path.join(OUT, 'FLTS_Jira_Backlog_Review.xlsx'))

# console report
by_type = defaultdict(int)
for i in issues:
    by_type[i['type']] += 1
print('issues:', len(issues), dict(by_type))
for r in sm.iter_rows(min_row=2, max_row=1 + len(SPRINT), values_only=True):
    print(r)
