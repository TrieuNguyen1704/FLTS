# 05. Kiến trúc hệ thống

> Mô tả **As-Is** tại `201e37e`. Phân tích As-Is/To-Be, driver, quyết định: `30-architecture-analysis.md`.

## 1. Kiểu kiến trúc

SPA + API nghiệp vụ + worker bất đồng bộ + dịch vụ AI nội bộ, triển khai bằng 8 container trên một máy (Docker Compose). Đây là kiến trúc đa dịch vụ nhỏ: **Laravel và 2 worker dùng chung một codebase và một CSDL**, FastAPI là dịch vụ riêng. Tài liệu nhóm không gọi đây là microservices nhất quán; `PROJECT_PROGRESS.md` gọi FastAPI là "AI / RAG Microservice".

## 2. Sơ đồ

```mermaid
flowchart TB
  subgraph Actors
    L[Lecturer]; S[Student]; AD[Administrator]
  end
  subgraph Host["Docker Compose (một máy)"]
    W["web: Nginx + Vue SPA"]
    A["api: Laravel"]
    QW["queue-worker"]
    GW["generation-worker"]
    AI["ai: FastAPI"]
    M[("mysql")]
    C[("chroma")]
    F[("volume document_storage")]
    SC[("volume ai_cache: SQLite")]
    MP["mailpit"]
  end
  G["Google Gemini API"]
  SMTP["SMTP ngoài (tùy cấu hình)"]
  L & S & AD -->|HTTP| W
  W -->|"/api"| A
  A --> M
  A --> F
  QW --> M
  QW --> F
  GW --> M
  A -->|"Bearer token"| AI
  QW -->|"Bearer token, multipart"| AI
  GW -->|"Bearer token"| AI
  AI --> C
  AI --> SC
  AI --> G
  A --> MP
  A -.-> SMTP
```

## 3. Ranh giới trách nhiệm

| Thành phần | Sở hữu | Không làm |
|---|---|---|
| Vue | Giao diện, điều hướng, kiểm tra sơ bộ | Không phải ranh giới bảo mật; không gọi FastAPI |
| Laravel API | Xác thực, phân quyền, nghiệp vụ, dữ liệu quan hệ, file gốc | Không gọi Gemini, Chroma trực tiếp |
| Workers | Chạy tác vụ dài, ghi kết quả vào MySQL | |
| FastAPI | Trích xuất, chunking, embedding, truy xuất, sinh nội dung, kiểm định, FSRS | Không biết user; không truy cập MySQL |
| MySQL | Nguồn sự thật nghiệp vụ, hàng đợi | |
| Chroma | Vector và bản sao nội dung chunk để truy xuất | |
| Gemini | Embedding, LLM | |

## 4. Giao tiếp

| Từ → Đến | Giao thức | Đồng bộ | Timeout | Xác thực |
|---|---|---|---|---|
| Trình duyệt → Nginx | HTTP | Có | Proxy đọc 620 giây | |
| Nginx → Laravel | HTTP, DNS Docker | Có | connect 5, send/read 620 giây | Bearer người dùng |
| Laravel → FastAPI | HTTP JSON hoặc multipart | Có | 10–1.500 giây | `AI_SERVICE_TOKEN` |
| API → Worker | Bảng `jobs` | Không | Worker 600, 1.800 giây | |
| Trình duyệt ← trạng thái | Polling 3,5 và 15 giây | | | |
| FastAPI → Chroma | HTTP client | Có | | Không cấu hình xác thực |
| FastAPI → Gemini | HTTPS qua SDK | Có | Theo SDK | API key |
| Laravel → SMTP | SMTP | Có (đồng bộ) | | Theo cấu hình |

Không có WebSocket, message broker, API gateway riêng hay service discovery ngoài DNS của Docker.

## 5. Mẫu kiến trúc đã dùng

| Mẫu | Mục đích | Bằng chứng |
|---|---|---|
| Async request-reply + polling | Tác vụ AI dài không giữ request | Trả 202; `LearningObjectsView::pollPending`, `backgroundTasks.js` |
| Tách hàng đợi theo loại tải | Xử lý tài liệu không chặn sinh học liệu | `docker-compose.yml`, `$this->onQueue` |
| Idempotency key | Chống tạo trùng | `request_id` |
| Staging rồi promote | Dữ liệu dở không vào truy xuất | `ingestion.py` |
| Compensating action | Bù khi ghi MySQL lỗi | `ProcessTeachingDocument::handle` |
| Map-reduce có cache | Tổng hợp tài liệu lớn, tiếp tục khi lỗi | `document_outline.py`, `grounding.py` |
| Citation theo chỉ số | Model không tự tạo định danh nguồn | `citations.py` |
| Quality gate + sửa có giới hạn | Từ chối đầu ra kém | `quality.py`, `mindmap_quality_issues` |
| Versioned content + con trỏ publish | Sửa không ảnh hưởng bản đang học | `published_version_id` |
| Fail closed | Thiếu token thì từ chối | `security.py` |
| Thông điệp lỗi an toàn | Không lộ chẩn đoán nội bộ | `RagService::unwrap` |

## 6. Điểm phụ thuộc đơn

Một máy; một tiến trình mỗi loại; MySQL, Chroma không nhân bản; Gemini là nhà cung cấp duy nhất, không có dự phòng. Không có backup tự động trong repo.
