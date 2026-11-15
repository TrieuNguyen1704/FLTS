# 13. Hạ tầng và triển khai

> Đọc `docker-compose.yml`, 3 Dockerfile, `nginx.conf`, `ci.yml`, tên biến trong `.env.example`, `backend/.env.example`. Không đọc `.env`. Chưa chạy.

## 1. Service

| Service | Image, Build | Cổng host:container | Lệnh chính | Phụ thuộc | Healthcheck |
|---|---|---|---|---|---|
| `mysql` | `mysql:8.4` | `${MYSQL_PORT:-3306}:3306` | | | `mysqladmin ping` |
| `api` | `./backend` | `${API_PORT:-8000}:8000` | Chờ DB → migrate → seed → `artisan serve` | mysql healthy, mailpit | `/api/health` |
| `ai` | `./ai-service` | `${AI_PORT:-8001}:8001` | `uvicorn main:app` | chroma healthy | `/health` |
| `queue-worker` | `./backend` | | `queue:work --queue=documents,default --tries=3 --backoff=5 --timeout=600` | mysql, ai, api healthy | Không |
| `generation-worker` | `./backend` | | `queue:work --queue=generation --tries=1 --timeout=1800` | mysql, ai, api healthy | Không |
| `chroma` | `chromadb/chroma:0.5.23` | `${CHROMA_PORT:-8002}:8000` | | | `/api/v2/heartbeat` |
| `mailpit` | `axllent/mailpit:v1.22` | `${MAILPIT_PORT:-8025}:8025` | SMTP 1025 chỉ nội bộ | | Mặc định của image (tài liệu ghi healthy) |
| `web` | `./frontend` | `${APP_PORT:-8080}:80` | Nginx | api | Không |

Không có khai báo `restart`, giới hạn tài nguyên, hay network tùy chỉnh (dùng mạng mặc định của Compose).

## 2. Volume

| Volume | Gắn vào | Dữ liệu | Mất khi `down -v` |
|---|---|---|---|
| `mysql_data` | mysql | CSDL | Có |
| `document_storage` | api, queue-worker | File gốc | Có |
| `chroma_data` | chroma | Vector | Có |
| `ai_cache` | ai | Cache SQLite | Có |

`generation-worker` không gắn `document_storage` vì không đọc file gốc.

## 3. Build

| Image | Điểm chính |
|---|---|
| backend | 2 stage: `composer:2` cài dependency → `php:8.4-cli`; extension `pdo_mysql, pdo_sqlite, mbstring, xml, intl, zip`; `upload_max_filesize=10M`, `post_max_size=11M` |
| ai-service | `python:3.12-slim`; cài `antiword`; pip từ `requirements.txt` (gồm pytest) |
| frontend | `node:22-alpine`: **chỉ copy `package.json`** rồi `npm install`, sau đó `COPY . .`, build; `nginx:1.27-alpine` |

Chỉ `backend` có `.dockerignore`.

## 4. Nginx (`frontend/nginx.conf`)

- `client_max_body_size 11m`.
- `resolver 127.0.0.11 valid=10s`; `proxy_pass` qua biến để phân giải lại IP.
- `/api/` → `http://api:8000`; connect 5 giây, send và read 620 giây.
- `/` → `try_files` về `index.html`.
- Không có TLS, nén, header bảo mật, cache tĩnh.

## 5. Biến môi trường (chỉ tên)

**Root `.env.example`:** `APP_PORT, API_PORT, AI_PORT, CHROMA_PORT, MYSQL_PORT, MYSQL_DATABASE, MYSQL_USER, MYSQL_PASSWORD, MYSQL_ROOT_PASSWORD, DOCUMENT_MAX_KB, MAILPIT_PORT, MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_ENCRYPTION, MAIL_FROM_ADDRESS, MAIL_FROM_NAME, AI_SERVICE_TOKEN, GEMINI_API_KEY, GEMINI_EMBEDDING_MODEL, GEMINI_GENERATION_MODEL, GEMINI_EMBEDDING_BATCH_SIZE, GEMINI_EMBEDDING_MAX_RETRIES, GEMINI_EMBEDDING_RETRY_BASE_SECONDS, GEMINI_EMBEDDING_RETRY_MAX_SECONDS, GEMINI_QUERY_MAX_RETRIES, CHROMA_COLLECTION, CHROMA_STAGING_COLLECTION`.

**Có trong code nhưng không có trong mẫu:** `GEMINI_GENERATION_MAX_RETRIES`, `GEMINI_GENERATION_RETRY_BASE_SECONDS`, `DB_QUEUE_RETRY_AFTER`, `VITE_API_BASE_URL`, `MAIL_SCHEME` (có trong Compose).

`.env` bị `.gitignore`. `APP_KEY` ghi cứng trong Compose (R2).

## 6. Giới hạn thời gian

| Tầng | Xử lý tài liệu | Sinh topic | Sinh toàn tài liệu |
|---|---|---|---|
| Job, worker | 600 giây | 1.800 giây | 1.800 giây |
| HTTP Laravel → FastAPI | 600 giây | 120 giây | 1.500 giây |
| Retry trong FastAPI | 4 lần embed | 3 lần 5xx | 3 lần 5xx |
| Queue `retry_after` | 240 giây (R12) | 240 giây | 240 giây |

## 7. CI (`.github/workflows/ci.yml`, tên "Sprint 1 checks")

Chạy khi push và pull_request, 3 job:

| Job | Làm gì |
|---|---|
| `backend-quality` | `php -l` trên `app routes config database tests` |
| `backend` | PHP 8.4, composer, `vendor/bin/phpunit` |
| `frontend` | Node 22, `npm ci`, `npm run build` |

**Không có:** Pytest, build Docker, lint JS, phân tích bảo mật, deploy. Không có CD. Kết quả các lần chạy trên GitHub: `UNKNOWN`.

## 8. Khởi động

`docker compose up --build -d`: `mysql` → `api` (migrate, seed) → `chroma` → `ai` → workers → `web`.

## 9. Triển khai thực tế

**As-Is:** chỉ có cấu hình local, `APP_ENV=local`, `APP_DEBUG=true`. Project Plan yêu cầu "Link Hosting/Deployment"; nơi triển khai đang **TBD** (`PROJECT_CONTEXT.md` §21). Repo không có script deploy, HTTPS, backup hay giám sát.

## 10. Quan sát

Log: `storage/logs/laravel.log`, stdout Uvicorn. Không có metrics, tracing, cảnh báo. `AdminDashboardController` có đếm `jobs`, `failed_jobs`.
