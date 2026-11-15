# Product

<!-- impeccable:product-schema 1 -->

> PRODUCT.md là **thông tin đầu vào** (sự thật về sản phẩm). Mọi quyết định thẩm mỹ thuộc `docs/redesign/02-design-direction.md` — khi mâu thuẫn, file đó thắng (luật 10 trong `CLAUDE.md`).
> Nguồn: `docs/analysis/knowledge-base/` (01, 02, 12), `docs/redesign/01-audit.md`, `PROJECT_CONTEXT.md`, `flts-logo/README.md`, phỏng vấn người dùng 2026-11-16.

## Platform

web

## Users

**Ưu tiên khi nhu cầu xung đột: Giảng viên trước** (người dùng xác nhận 2026-11-16).

- **Giảng viên (Lecturer)** — người dùng ưu tiên. Chủ khóa học và nội dung: tải tài liệu PDF/DOC/DOCX, xử lý tài liệu, sinh bản nháp học liệu bằng AI, **xem trước – sửa – sinh lại – khôi phục – xuất bản**, theo dõi analytics. Làm việc chủ yếu trên máy tính, với phiên dài, nhiều bảng và trạng thái tác vụ nền.
- **Sinh viên (Student)** — đông nhất về số lượng. Tham gia lớp bằng mã `FLTS-XXXXXX`, học trước giờ lên lớp với học liệu đã xuất bản: làm Quiz (có giới hạn thời gian, tự lưu), học Flashcard (FSRS, ôn tập, kiểm tra), xem Mindmap và Slide, xem tiến độ.
- **Quản trị viên (Administrator)** — quản lý tài khoản, role, trạng thái, xem audit log. Không sửa nội dung khóa học.

## Product Purpose

FLTS (*A RAG-Based Learning Content Generation Platform for Flipped Learning*) giảm công lặp lại của giảng viên khi biến tài liệu giảng dạy tĩnh thành học liệu tự học trước giờ lên lớp (Flipped Learning).

Hệ thống sinh **bản nháp** bốn loại học liệu — Quiz, Flashcard, Mindmap, Interactive Slide — từ chính tài liệu của giảng viên bằng RAG bám nguồn, kèm trích dẫn truy vết được. Giảng viên luôn kiểm duyệt trước khi sinh viên thấy (Human-in-the-Loop).

Thành công trước 05/12/2026: hội đồng Capstone và mentor thấy được trọn quy trình tài liệu → bản nháp có trích dẫn → kiểm duyệt → sinh viên học → analytics, chạy mượt và đáng tin.

## Positioning

Khác NotebookLM, Quizlet hay LMS truyền thống: FLTS không phải công cụ sinh quiz đơn lẻ, mà **tích hợp** vào một quy trình RAG bám nguồn tài liệu của giảng viên, 4 loại học liệu, kiểm duyệt có phiên bản, không gian học của sinh viên và analytics cơ bản. Nội dung AI không tự đến tay sinh viên; nó luôn là bản nháp có trích dẫn cho tới khi giảng viên xuất bản.

## Operating Context

- **Người đánh giá đến 05/12/2026** (người dùng xác nhận):
  - **Hội đồng Capstone / mentor** xem demo trực tiếp trên laptop hoặc máy chiếu, dùng tài khoản demo (trang đăng nhập có nút đăng nhập nhanh).
  - **Đánh giá nghiên cứu (PB40–42)**: dataset, ground truth, baseline, ablation. Hiện **chưa có artifact** (`DOCUMENTED_ONLY`); không có màn hình riêng cho nhà nghiên cứu.
  - Chưa có kế hoạch thử nghiệm với lớp học thật. Không có triển khai production; chỉ chạy Docker Compose cục bộ.
- Tác vụ AI dài (xử lý tài liệu, sinh học liệu) chạy nền qua queue. Giao diện nhận 202 rồi polling, hiển thị trong Trung tâm tác vụ (BackgroundTaskCenter). Trạng thái chờ, lỗi và thử lại là một phần thường trực của trải nghiệm giảng viên.
- Luồng chính (KB 12): F3 khóa học/ghi danh → F4 xử lý tài liệu → F5 sinh học liệu → F6 duyệt/xuất bản → F7–F9 sinh viên học → F10 analytics.
- Trình duyệt mục tiêu theo Proposal: Chrome, Edge, CocCoc, Firefox (chưa kiểm chứng).

## Capabilities and Constraints

- Giao diện **hoàn toàn tiếng Việt**. Nội dung sinh ra giữ ngôn ngữ tài liệu (hiện prompt luôn yêu cầu tiếng Việt).
- Học liệu có công thức (KaTeX) và trích dẫn nguồn (citation) gắn với đoạn tài liệu.
- Quy tắc nghiệp vụ hiển thị cho người dùng: điều kiện xuất bản theo loại (Quiz ≥3 câu, Flashcard ≥3 thẻ, Mindmap ≥2 nhánh, Slide ≥5 slide); đáp án, giải thích và citation chỉ hiện sau khi nộp; speaker notes không hiện cho sinh viên; Mindmap/Slide chỉ hoàn thành khi sinh viên bấm hoàn thành; mỗi lần sửa tạo version mới; Archive là một chiều; xóa khóa học phải gõ đúng mã.
- Thuật ngữ: Học liệu (learning object), Bản nháp / Đã xuất bản / Lưu trữ, Phiên bản, Tài liệu, Xử lý, Sinh lại, Mã tham gia, Trung tâm tác vụ.
- **Ràng buộc kỹ thuật của đợt redesign**: Vue 3 + JavaScript, CSS tự viết với token trong `frontend/src/assets/main.css`, không UI framework, không thêm package khi chưa duyệt. Có dark mode. Chỉ đổi giao diện, không đổi logic, API hay luồng dữ liệu (chi tiết: `CLAUDE.md`, `docs/redesign/00-workflow.md`).
- Ngoài phạm vi sản phẩm: PPT/PPTX, OCR nâng cao, chữ viết tay, agentic AI, LLM cục bộ production, học tập thích ứng đầy đủ.

## Brand Commitments

- **Logo FLTS giữ nguyên** (bộ "Sách tri thức" trong `flts-logo/`: logo ngang, biểu tượng, app icon, favicon; chữ là đường vẽ từ Space Grotesk). Không kéo méo; chừa khoảng trống tối thiểu bằng 1/4 chiều cao biểu tượng.
- **Màu giao diện không bị khóa** theo bảng màu logo (teal `#0F766E`, mint `#5EEAD4`, ink `#141A2E`). Bảng màu UI do `docs/redesign/02-design-direction.md` quyết định (người dùng xác nhận 2026-11-16).
- Font giao diện hiện tại là Be Vietnam Pro. Font này là hiện trạng, không phải cam kết thương hiệu, và được quyết định lại ở `02-design-direction.md`.

## Evidence on Hand

- Tài khoản và dữ liệu demo trong môi trường Docker cục bộ.
- Bằng chứng E2E do nhóm ghi lại (KB 12): xử lý PDF thật, Quiz end-to-end, Flashcard, Mindmap/Slide, FSRS, Analytics/Admin.
- Tài liệu dự án: Proposal, Project Plan, User Story, Database Design, Architecture Design trong `docs/reference/`.
- **Không có**: kết quả nghiên cứu hay đánh giá chất lượng AI, số liệu người dùng thật, testimonial, triển khai production. Không được bịa các số liệu hay tuyên bố này trên giao diện.

## Product Principles

1. **Bản nháp là bản nháp.** Nội dung AI luôn được nhận diện rõ là bản nháp cho tới khi giảng viên xuất bản. Trạng thái, phiên bản và nguồn trích dẫn phải dễ thấy và đáng tin.
2. **Giảng viên làm chủ.** Khi xung đột, ưu tiên luồng biên soạn – kiểm duyệt của giảng viên: tác vụ nền, lỗi và thử lại phải rõ ràng, không bắt giảng viên đoán hệ thống đang làm gì.
3. **Bám nguồn, truy vết được.** Trích dẫn về tài liệu gốc là giá trị cốt lõi, không phải chi tiết phụ.
4. **Học không bị cản trở.** Không gian sinh viên tập trung vào việc học, chỉ hiện nội dung đã xuất bản, và dùng được trên màn hình nhỏ.
5. **Trình diễn được.** Mọi luồng chính phải chạy mạch lạc trong một buổi demo với hội đồng: không lỗi thô, không chuỗi tiếng Anh, không trạng thái trống khó hiểu.

## Accessibility & Inclusion

- **Cơ bản theo luật 7 trong `CLAUDE.md`**: có `:focus-visible`, input có label, icon hoặc ảnh mang nghĩa có mô tả, điều khiển được hoàn toàn bằng bàn phím.
- **Mục tiêu cứng, đo được — độ tương phản theo WCAG 2.1 AA, ở cả light và dark mode**:
  - Chữ thường ≥ **4.5:1**
  - Chữ lớn và thành phần UI (viền điều khiển, icon mang nghĩa, chỉ báo focus) ≥ **3:1**
- **Không yêu cầu** tuân thủ đầy đủ WCAG 2.1 AA trước 05/12/2026 (người dùng xác nhận 2026-11-16).
