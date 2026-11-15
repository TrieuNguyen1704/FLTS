# 17. Mâu thuẫn trong tài liệu

## 1. Đính chính `docs/analysis/PROJECT_ANALYSIS.md`

Báo cáo đợt 1 được giữ nguyên làm lịch sử. Khi có khác biệt, **KB này được ưu tiên**.

| Vị trí | Nội dung cũ | Đúng là | Bằng chứng |
|---|---|---|---|
| D14 (§12.1) | Chỉ che email khi đọc từ Chroma; text gốc gửi embedding và lưu MySQL | `clean_text` che email ngay khi trích xuất, trước khi lưu và gửi đi. Chỉ email được che | `rag_pipeline.clean_text` |
| R18 (§12.2) | Chunk gửi Gemini chưa che dữ liệu, kể cả email | Email đã che. Vẫn đúng với dữ liệu nhạy cảm khác | như trên |
| R9 (§12.2) | Chunk thực tế là `sentence-structure-v2` | `sentence-structure-v2` hoặc `sentence-outline-v3` | `attach_document_sections` |
| §13 | Bộ mẫu "theo `SESSION_HANDOVER.md` có 13 mẫu" | Đếm được 14 tài liệu | `21-template-analysis.md` |
| §5.3, phần "Thành phần" | Mô tả chức năng theo tên file | Đã đọc code, chi tiết trong 06 | |
| Toàn bộ | Mức "chưa đọc" | Phạm vi đã mở rộng | `20-source-code-coverage.md` |

Các rủi ro khác của báo cáo đó được đánh giá lại trong `18-technical-risks.md`.

## 2. Tài liệu mâu thuẫn với code

| # | Tài liệu ghi | Code | Bằng chứng |
|---|---|---|---|
| D1 | Laravel 11 (`SESSION_HANDOVER`, `PROJECT_PROGRESS`) | 12.69.2 | `composer.lock` |
| D2 | Sanctum, JWT (`PROJECT_PROGRESS`) | Token tự quản lý | `AuthenticateToken` |
| D3 | Pinia (`SESSION_HANDOVER`) | `reactive()` tự viết | `package.json` |
| D4 | PyMuPDF (`SESSION_HANDOVER`, `PROJECT_PROGRESS`) | pypdf | `requirements.txt` |
| D5 | 66 PHPUnit, 51 Pytest (`SESSION_HANDOVER` §2, §4) | 67, 61 | Đếm `tests/` |
| D6 | PB32 chưa làm (`README:37`, `LEARNING_EXPERIENCE` §5) | Có | `@regenerate` |
| D7 | Model cũ là "Confirmed" (`PROJECT_CONTEXT` §7, §21) | `gemini-embedding-2`, `gemini-3.5-flash-lite` | `app/config.py` |
| D8 | "Hoàn thành toàn bộ Core MVP" (`PROJECT_PROGRESS`) | PB40–42 chưa có; `README:3` nói chưa đủ | |
| D9 | Đã gỡ nút tài khoản demo (`AntigravityTask` §2) | Vẫn có | `LoginView.vue:15`, `:90-95` |
| D10 | FastAPI chỉ trong Docker network (comment) | Publish 8001 | `RagService.php:13`, `docker-compose.yml:86` |
| D11 | Cấu hình giới hạn upload bằng biến (`README:111`) | PHP, Nginx cố định | `backend/Dockerfile:11` |
| D12 | README thiếu cổng 8002 | Chroma publish | `docker-compose.yml:155` |
| D13 | Lệnh `main.chroma_collection()` | Đã chuyển sang `vector_store` | `ai-service/main.py` |
| D14 | "PII Redaction" (`SESSION_HANDOVER` §2) | Chỉ che email | `clean_text` |
| D15 | "Semantic Chunking" (`SESSION_HANDOVER`, `PROJECT_PROGRESS`) | Chia theo câu và độ dài từ, không dùng embedding để chia | `chunk_text` |
| D16 | Background task hiển thị stage trích xuất, làm sạch, phân đoạn, vector, chỉ mục (`SPRINT_3_EXECUTION_STATUS` §2) | Job chỉ ghi queued, extracting, persisting, completed, failed | `ProcessTeachingDocument` |
| D17 | Retry trong Task Center cho mọi tác vụ | Mindmap, Slide không gọi API | `backgroundTasks.js` |
| D18 | "Quiz published bất biến, sửa ở bản nháp" | Đúng về version; `update` vẫn chạy khi có version chưa publish | `@update` |
| D19 | Regenerate "tái sử dụng generation parameters" | Quiz mất `time_limit_minutes`, `passing_score` | `GenerateQuizLearningObject.php:83` |
| D20 | `card_uuid` ổn định (`PROJECT_CONTEXT` §38) | Ổn định khi sửa, **đổi khi regenerate** | `GenerateFlashcardLearningObject` |
| D21 | Dữ liệu hoàn thành: "Quiz/Flashcard dùng attempt/session/test thật" (`STUDENT_PROGRESS`) | Đúng ở tiến độ; analytics giảng viên chỉ dùng event | Hai controller |

## 3. Mâu thuẫn giữa tài liệu

| Chủ đề | Các phiên bản | Đề xuất xử lý |
|---|---|---|
| Tên dự án | FLTS: A RAG-Based…; Teaching And Learning Support System…; Flipped Learning Teaching System | Nhóm thống nhất; `PROJECT_CONTEXT` §18 ưu tiên tên đầu |
| Số thành viên | 4 (Plan, Context); "team has five members" (Proposal, bảng ràng buộc) | Xác nhận 4; có thể là sót từ mẫu |
| Chi phí | 2.120 USD (Plan); 2.560 USD, 1.080 giờ (Proposal); 860 giờ (Plan) | Context §15 ưu tiên Plan |
| Công cụ quản lý | Trello (Proposal, Context); Jira (`SESSION_HANDOVER`) | Xác nhận |
| Phân vai | Mọi người cùng làm; phân vai chuyên môn | Xác nhận |
| Tên nhánh | `feature/<pb>-…`; `feat/…`, `docs/…` | Xác nhận |
| Mapping PB–US | Plan cũ; US v1.1 mới | Dùng US v1.1 |
| Phiên bản User Story | Bìa 1.0; revision 1.1 | Dùng 1.1 |
| Định dạng đầu vào | PDF, DOC, DOCX (đa số); **"PDF and PPT"** (AI Disclosure) | Sửa AI Disclosure |
| Vector DB | Chroma (hiện tại); Chroma/Pinecone/Milvus (Proposal); **Pinecone Cloud** (AI Disclosure) | Chroma là thực tế |
| Bước Sprint | "Sprint 4 for QA" (Plan, dòng tóm tắt); QA riêng | Theo bảng mốc |
| Số mẫu tài liệu | 13 (`SESSION_HANDOVER`); 14 thực tế | 14 |
| Số vector | 551, 645, 1477, 1736 theo thời điểm | Đều đúng tại thời điểm đo |
| Lệch ngày | Plan: Sprint 3 từ 23/10; thực tế code Sprint 3 từ 06/10 | Ghi rõ code đi trước kế hoạch |
| Lời hứa ngôn ngữ | Giữ ngôn ngữ tài liệu (Proposal §8.2); prompt ép tiếng Việt | R43 |
| Bảng màu | Giáo dục (`SPRINT_3`); Coursera (`PROJECT_PROGRESS`, `SPRINT_4`) | `main.css` dùng `--cds-*`; chưa đọc hết |

## 4. Tên file khác với người dùng nhắc

`TempleteDocument.docx` trong yêu cầu; tên thực tế `TemplateDocument.docx`.
