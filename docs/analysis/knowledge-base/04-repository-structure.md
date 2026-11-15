# 04. Cấu trúc repository

276 file được Git theo dõi tại `201e37e` (chưa tính `docs/analysis/`).

| Khu vực | File | Số file code | Số dòng code |
|---|---|---|---|
| `backend/` | 128 | | |
| ├ `app/` | | 51 | 5.166 |
| ├ `database/` | | 32 | 932 |
| ├ `routes/` | | 1 | 100 |
| └ `tests/` | | 14 | 2.393 |
| `frontend/` | 68 | | |
| └ `src/` | | 61 | 8.281 (chưa tính 1.857 dòng `main.css`) |
| `ai-service/` | 49 | 46 | 4.817 |
| `docs/` | 22 | | |
| Khác | 9 | | |

```text
FLTS/
├── docker-compose.yml, .env.example, .gitignore, .github/workflows/ci.yml
├── README.md, PROJECT_CONTEXT.md, SESSION_HANDOVER.md, AntigravityTask.md
├── backend/
│   ├── Dockerfile, .dockerignore, composer.json, composer.lock, phpunit.xml, artisan, .env.example
│   ├── bootstrap/app.php         # Routing API, alias middleware, JSON exceptions
│   ├── config/                   # app, cache, database, filesystems, logging, mail, queue, rag, session
│   ├── routes/api.php
│   ├── app/Http/Controllers/     # 16
│   ├── app/Http/Middleware/      # 2
│   ├── app/Jobs/                 # 5
│   ├── app/Mail/                 # 2
│   ├── app/Models/               # 22
│   ├── app/Services/             # RagService, RagServiceException, FsrsService, LearningEventRecorder
│   ├── resources/views/emails/   # 2 Blade
│   ├── database/migrations/      # 31
│   ├── database/seeders/DatabaseSeeder.php
│   └── tests/{CreatesApplication,TestCase}.php, tests/Feature/  # 12 file
├── ai-service/
│   ├── Dockerfile, requirements.txt, pytest.ini
│   ├── main.py, rag_pipeline.py
│   ├── app/{config,security}.py
│   ├── app/routers/              # system, documents, retrieval, learning_objects, fsrs
│   ├── app/schemas/              # common, retrieval, quiz, flashcard, mindmap, slide, fsrs
│   ├── app/services/             # gemini, vector_store, retrieval, ingestion, grounding, citations, fsrs
│   ├── app/generators/           # evidence, quiz, flashcard, mindmap, slides, document_outline, mindmap_structure, quality
│   └── tests/                    # 10 file
├── frontend/
│   ├── Dockerfile, nginx.conf, index.html, package.json, package-lock.json, vite.config.js
│   └── src/{main.js,App.vue,router,stores,services,layouts,components,views,utils,assets}
├── docs/
│   ├── reference/                # Proposal, Plan, User Story, 2 workbook Sprint
│   ├── *_STATUS.md, *_EVIDENCE.md, SPRINT_*, PROJECT_PROGRESS.md, DEVELOPMENT.md, DEMO_*.md
│   ├── CODEBASE_GUIDE_VI.md, RAG_INGESTION_RELIABILITY.md, LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md
│   └── analysis/                 # PROJECT_ANALYSIS.md, knowledge-base/ (chưa commit)
└── sample_document/TemplateDocument.docx
```

Tệp sinh tự động, không tính là code nghiệp vụ: `vendor/`, `node_modules/`, `dist/`, `storage/`, `bootstrap/cache/`.
