# 03. Công nghệ

Phiên bản lấy từ lockfile hoặc manifest, ưu tiên hơn tài liệu.

| Lớp | Công nghệ | Phiên bản | Bằng chứng | Lý do đã ghi nhận trong tài liệu |
|---|---|---|---|---|
| Frontend | Vue | 3.5.43 | `frontend/package-lock.json` | Định hướng Proposal |
| | Vue Router | 4.5.0 | như trên | Refactor 26/09 |
| | Vite | 5.4.21 | như trên | |
| | KaTeX | 0.19.0 | như trên | Hiển thị công thức (`AntigravityTask.md` §14) |
| Web server | Nginx | 1.27-alpine | `frontend/Dockerfile` | SPA, proxy |
| Backend | PHP | 8.4 trong Docker; `^8.2` trong composer | `backend/Dockerfile` | Lockfile yêu cầu ≥ 8.4.1 (`PROJECT_CONTEXT.md` §25) |
| | Laravel | 12.69.2 | `backend/composer.lock` | Định hướng Proposal |
| | PHPUnit | 11.5.56 | như trên | |
| AI service | Python | 3.12-slim | `ai-service/Dockerfile` | |
| | FastAPI | 0.115.0 | `requirements.txt` | Định hướng Proposal |
| | Uvicorn | 0.30.6 | như trên | |
| | pypdf | 5.0.1 | như trên | PDF có text |
| | python-docx | 1.1.2 | như trên | DOCX |
| | antiword | Từ apt | `ai-service/Dockerfile` | DOC cũ (`PROJECT_CONTEXT.md` §29) |
| | google-genai | 2.28.0 | `requirements.txt` | Cần `response_json_schema` |
| | chromadb (client) | 0.5.23 | như trên | |
| | fsrs | 6.3.2 | như trên | Lịch ôn |
| | Pytest | 8.3.3 | như trên | |
| CSDL | MySQL | 8.4 | `docker-compose.yml` | Định hướng Proposal |
| CSDL vector | ChromaDB server | 0.5.23 | `docker-compose.yml` | Quyết định 02/10 (`PROJECT_CONTEXT.md` §28) |
| Cache | SQLite | Theo Python | `grounding.py` | Tiếp tục khi lỗi quota |
| AI ngoài | `gemini-embedding-2`, 768 chiều | Biến môi trường | `app/config.py` | §30, §48 |
| | `gemini-3.5-flash-lite` | Biến môi trường | `app/config.py` | Tương thích free tier, **không phải cam kết sản phẩm** (§48) |
| Email | SMTP, Mailpit v1.22 | | `docker-compose.yml` | |
| Hạ tầng | Docker Compose | | `docker-compose.yml` | Định hướng Proposal |
| CI | GitHub Actions; PHP 8.4, Node 22 | | `.github/workflows/ci.yml` | |

**Lịch sử thay đổi provider:** chưa chọn → OpenAI (26/09) → Gemini `text-embedding-004`, `gemini-1.5-flash` (02/10) → `gemini-embedding-2`, `gemini-2.5-flash` (05/10) → `gemini-3.5-flash-lite` (21/10). Xem `PROJECT_CONTEXT.md` §26, §28, §30, §48.

**Không dùng:** Sanctum, JWT, Pinia, Tailwind, PyMuPDF, Redis, Celery, thư viện re-ranking.

**Công cụ quản lý được nhắc đến:** Jira (`SESSION_HANDOVER.md`), Trello, Zalo, Google Drive, Postman, MySQL Workbench, VS Code (Proposal). Không kiểm chứng được từ repo.

**Công cụ AI hỗ trợ phát triển:** Proposal có AI Usage Disclosure; repo có dấu vết Codex, Antigravity, Claude Code trong nhật ký.
