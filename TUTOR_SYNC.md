# FLTS: Đồng bộ kiến thức cho agent gia sư

> **File này dành cho ai:** agent gia sư (Antigravity hoặc agent khác) đang dạy một thành viên nhóm hiểu dự án FLTS.
> **Ai cập nhật:** chỉ Claude Code. Sau mỗi PR được merge, Claude Code thêm một mục vào [§4 Nhật ký kiến thức](#4-nhật-ký-kiến-thức-mới-nhất-ở-trên) và dời [§2 Mốc đồng bộ](#2-mốc-đồng-bộ). Antigravity chỉ đọc file này (quy tắc làm việc song song, xem K-40).
> **Vấn đề file này giải quyết:** gia sư học dự án từ một bản bàn giao chụp tại một thời điểm, trong khi code vẫn thay đổi. File này ghi lại phần đã đổi so với bản bàn giao, viết sẵn để dạy, và kèm cách tự kiểm tra xem gia sư có đang tụt hậu không.

---

## 0. Câu mở đầu dán vào mỗi phiên Antigravity

```
Trước khi dạy, hãy đọc TUTOR_SYNC.md ở thư mục gốc repo FLTS và làm đúng "Giao thức đồng bộ" ở mục 1.
Báo cho anh biết: em đang đồng bộ tới commit nào, có mục nhật ký nào mới so với lần trước,
và có commit nào trên main mà TUTOR_SYNC.md chưa ghi không.
```

---

## 1. Giao thức đồng bộ (gia sư bắt buộc làm đầu mỗi phiên)

1. **Đọc §2 Mốc đồng bộ.** Đây là commit mới nhất mà file này đã giải thích.
2. **So với `main` thật.** Chạy `git log --oneline -15 main` hoặc nhờ người học chạy.
   - Nếu commit đầu tiên của `main` **trùng** mốc ở §2, file này đã đầy đủ.
   - Nếu `main` **mới hơn** mốc, các commit phía trên mốc chưa được giải thích ở đây. Đọc tiêu đề commit, rồi `git show --stat <commit>` để biết file nào đổi. Kiến thức rút ra từ những commit này phải gắn nhãn ❓ **"chưa được Claude Code xác nhận"**, và gia sư nên gợi ý người học hỏi lại Claude Code.
3. **Đọc §3 Sự thật hiện hành.** Bảng này **ghi đè** mọi con số và mô tả cũ trong bản bàn giao `sample_document/FLTS_SYSTEM_TUTOR_HANDOVER_PROMPT.md` (chụp ngày 09/11/2026, commit `9c903bd`).
4. **Đọc các mục ở §4** mới hơn lần đồng bộ trước của gia sư. Nếu không nhớ lần trước, đọc hết.
5. **Kiểm tra code trước khi dạy chi tiết.** Trước khi nói tên hàm, tên file, tên cột hay một con số cụ thể, mở file đó hoặc `grep` để xác nhận. Code ở `main` luôn thắng mọi tài liệu.
6. **Đọc §5 Việc đang dở** để không dạy một việc chưa làm như thể đã xong.

**Thứ tự tin cậy khi các nguồn mâu thuẫn:**
1. Source code trên `main`
2. File này (§3, rồi §4)
3. Phiên mới nhất trong `SESSION_HANDOVER.md` §6
4. `README.md`, `docs/CODEBASE_GUIDE_VI.md`
5. Bản bàn giao gia sư (`sample_document/FLTS_SYSTEM_TUTOR_HANDOVER_PROMPT.md`)
6. `PROJECT_CONTEXT.md`. Phần nhật ký có ngày trong file này là lịch sử.
7. `AntigravityTask.md`: nhật ký lịch sử, dừng ở 16/10/2026.

**Gia sư không sửa file này và không sửa code.** Thấy điểm nào sai hoặc thiếu, gia sư viết sẵn một câu hỏi để người học chuyển cho Claude Code.

---

## 2. Mốc đồng bộ

| Mục | Giá trị |
|---|---|
| Commit đã giải thích tới | `60b86d4` (Merge PR #105), ngày 10/12/2026 |
| Bản bàn giao gia sư làm nền | `sample_document/FLTS_SYSTEM_TUTOR_HANDOVER_PROMPT.md`, commit `9c903bd`, ngày 09/11/2026 |
| PR đã giải thích kể từ bản nền | Toàn bộ **#36 đến #105**. Các PR chỉ sửa tài liệu hoặc chú thích (như #44, #60, #64, #88, #89, #100, #104, #105) không có mục K riêng |
| Cập nhật lần cuối | 10/12/2026, Claude Code |

---

## 3. Sự thật hiện hành (ghi đè bản bàn giao 09/11)

| Chủ đề | Bản bàn giao 09/11 ghi | Hiện trạng đúng (11/11/2026) | Xem ở |
|---|---|---|---|
| Cách cắt tài liệu (chunking) | Khoảng 420 từ/chunk, chồng lấn 60 từ | **Hierarchical chunking**: đoạn con khoảng 180 từ (tối đa 240), chồng lấn 30 từ, không vượt ranh giới mục. Có thêm tóm tắt mục do Gemini viết. Bật/tắt bằng `CHUNKING_MODE=hierarchical\|flat`, mặc định là `hierarchical` | §4 K-03 |
| Tìm nguồn theo chủ đề | Top-K chunk cộng chunk lân cận | Tìm trên đoạn con và tóm tắt mục, rồi trả **khung ngữ cảnh mục cha**: tối đa 6.000 ký tự mỗi mục, 24.000 ký tự tổng | §4 K-03 |
| Học liệu toàn tài liệu | Map-reduce trên toàn bộ chunk | Dựng dàn ý từ **cây tóm tắt mục**. Map-reduce chỉ còn là đường dự phòng. Meta học liệu có `outline_source` | §4 K-03 |
| Mục lục PDF (bookmark) | Lấy bookmark nếu có | Bookmark được **chấm chất lượng**. Bookmark kém thì bị bỏ toàn bộ và hệ thống tự suy luận heading | §4 K-03, K-04 |
| Chặn chủ đề lạc đề | Không có | **TopicGuard**: ngưỡng cosine 0.48 / 0.60 cộng Gemini phán xét, kiểm ở 3 lớp. Trả 422 `TOPIC_NOT_IN_SOURCE` | §4 K-01 |
| Gói Gemini | Gói miễn phí, hay bị 429 | **Tier 1 trả phí** từ 10/11/2026. Model **không đổi**: `gemini-embedding-2` (768 chiều), `gemini-3.5-flash-lite` | §4 K-02 |
| Số test | 69 PHPUnit, 61 pytest | **216 PHPUnit / 1478 assertion** (chạy thật ngày 10/12/2026 trên SQLite, nhánh `feat/learning-object-management`). pytest: **149** (đếm ngày 25/11, chưa đếm lại sau PR #91 có thêm `test_study_qa.py`) | `SESSION_HANDOVER.md` §4 |
| Lớp học phần | Không có; sinh viên ghi danh thẳng vào khóa | Khóa học → **lớp học phần** → sinh viên. Mỗi khóa có ít nhất một lớp (mặc định "Lớp 1"); mã tham gia thuộc về lớp. Tài liệu và vector vẫn ở mức khóa | §4 K-09 |
| CI GitHub | `php -l`, PHPUnit, `npm run build` | 5 job: `backend-quality`, `backend`, `backend-mysql`, `frontend`, `ai-service` (pytest với ChromaDB thật, không cần khóa Gemini). `backend` và `frontend` là check bắt buộc để merge. **Từ 11/11 đến 03/12 CI không chạy** do lỗi file workflow; đã sửa ở PR #76 | §4 K-08, K-28 |
| Rate limit và bảo mật nhập liệu | Không có rate limit | Có giới hạn cho đăng nhập, đăng ký, đặt lại mật khẩu, tạo học liệu, source-preview. Vượt ngưỡng trả 429 `RATE_LIMITED`. Mật khẩu mới cần chữ và số | §4 K-07 |
| Dữ liệu trên máy | Có học liệu và giáo trình cũ | 11/11 đã xóa học liệu và giáo trình cũ. Hiện có đủ 3 giáo trình (doc 17, 21, 22 dùng cho bộ đo tìm kiếm). Tài khoản demo là cô Lan và Khánh Linh, thêm 2 giảng viên Triết học và Kinh tế vi mô. **Server `flts.me`** có dữ liệu demo riêng (tài khoản `@flts.me`, 24 sinh viên, 3 giáo trình, 22 học liệu, hoạt động học rải từ 14/11) | §4 K-04, K-37, K-41 |
| Bảng MySQL mới/đổi | n/a | `document_sections` thêm `content_word_count`, `summary`, `summary_hash`, `summary_source`, `summary_key_points`, `summary_vector_id`. `document_chunks` thêm `node_type`. **Bảng mới `system_settings`** (08/12, cài đặt hệ thống do admin chỉnh) | §4 K-03, K-35 |
| Tài liệu trong `docs/` | 15 file status/evidence/sprint | Đã gỡ 15 file đó. `docs/` còn `CODEBASE_GUIDE_VI.md`, `ADMIN_CONTROL_CENTER_STATUS.md` và `reference/`. Từ 08/12, `reference/` chứa **bộ tài liệu chính thức bản tiếng Anh** (22 file `C1SE.32_<Loại>_FLTS_ver<x.y>`); bản v1.0/v1.1 cũ (Proposal, Project Plan, User Story, Sprint1–4.xlsx) đã gỡ, còn trong lịch sử Git | §4 K-05, K-40 |
| Mục 15 bản bàn giao (bản đồ tài liệu) | Trỏ tới `docs/LEARNING_OBJECT_RAG_QUALITY_ARCHITECTURE.md`, `docs/RAG_INGESTION_RELIABILITY.md`, `docs/SPRINT_*` | Các file này **không còn**. Nội dung kiến trúc RAG hiện nằm trong `README.md`, `docs/CODEBASE_GUIDE_VI.md` và `PROJECT_CONTEXT.md` mục 54 | §4 K-05 |
| Bộ slide (quá nửa trang nằm ngang) | Không nhắc | Được sửa chữ (VNI, chữ tách, chữ dính) rồi được Gemini chia chương và mục theo trang bắt đầu (`structure_source = slide_outline`). Không dựng được mục lục đạt yêu cầu thì là một mục theo tên file | §4 K-23 |
| Deploy | Không có | **Đang chạy thật** tại `https://flts.me` trên máy ảo Google Cloud (`flts-prod`), từ 08/12/2026. Cấu hình `docker-compose.prod.yml` + `deploy/`; mọi lệnh qua `./deploy/prod.sh` | §4 K-26, K-41 |
| Bộ đánh giá RAG | Chưa có | **150 câu hỏi có trang đáp án**, script đo tìm kiếm và script chấm học liệu. Số chính thức hiện hành: **chạy lại 04/12** trên 104 câu đã duyệt (sau khi sửa KT-04, KT-11): top 5 đạt 97,1%, vị trí 1 đạt 78,8%, MRR 0,862. Số 25/11 (77,9%, MRR 0,856) là lần đo trước. **Đo lại trên server 09/12** (89 câu, 3 giáo trình): top 5 96,6%, MRR 0,875, khớp từng giáo trình với lần 04/12. **Chấm học liệu (bài 2) đã xong 08/12**: 12 học liệu, Vương và Khoa chấm độc lập, khớp 85,7% tuyệt đối; Quiz/Flashcard/Slide đạt 4,4–5,0, Mindmap độ phủ chỉ 1,5/5 | §4 K-25, K-27, K-31, K-39, K-41 |
| Hạn mức AI theo ngày | Không có | Admin đặt trong Cài đặt hệ thống: lượt sinh học liệu và lượt xử lý tài liệu mỗi giảng viên, **lượt hỏi trợ lý mỗi sinh viên**, **trần lượt sinh toàn hệ thống**. 0 = không giới hạn. Lượt **lỗi không bị tính**; đặt lại lúc 0 giờ giờ Việt Nam. Vượt hạn trả 429 | §4 K-35, K-38 |
| Đăng ký tài khoản | Đăng ký xong dùng ngay, chỉ có thư chào mừng | Tài khoản **tự đăng ký** phải bấm link kích hoạt trong email (hạn 24 giờ) mới đăng nhập được. Tài khoản cũ, demo, do admin tạo được coi là đã kích hoạt. Cột `users.email_verified_at`. **Giảng viên tự đăng ký** còn phải được admin duyệt (`account_status = pending` → `active`); sinh viên thì không | §4 K-28, K-29 |
| Giới hạn upload | 10 MB (`DOCUMENT_MAX_KB`) | **50 MB** từ một biến `DOCUMENT_MAX_MB`, dùng chung cho PHP, Nginx, Laravel và giao diện (`GET /api/settings/documents`) | §4 K-15 |

---

## 4. Nhật ký kiến thức (mới nhất ở trên)

Mỗi mục có: điều gì thay đổi (nói đơn giản), khái niệm mới cần dạy, file liên quan, điều cũ bị lỗi thời, và câu hỏi kiểm tra.

### K-43 · 10/12/2026 · Nhánh `feat/learning-object-management` · Quản lý thư viện học liệu: sao chép sang lớp khác, tìm và lọc, bỏ lưu trữ, lưu trữ hàng loạt

**Chuyện gì xảy ra.** Mục K-43 này nằm sẵn trong PR của nhánh đó. Bốn việc ghi trong `Hỏi đáp - Hạn chế và Phát triển.md` (10/12) được làm luôn:
- **Sao chép học liệu sang lớp khác** (`POST …/learning-objects/{id}/copy`, body `class_section_id`): tạo học liệu mới ở **trạng thái nháp** trong lớp đích, nội dung lấy từ phiên bản đang xuất bản (chưa xuất bản thì lấy bản mới nhất). **Không gọi AI**, không tốn hạn mức. Chỉ chép trong **cùng khóa học**, vì trích dẫn trỏ vào giáo trình của khóa đó; lớp của khóa khác trả 404. Phiên bản đầu của bản sao có `change_type = copied`.
- **Cột mới `learning_objects.copied_from_id`** (migration `2026_12_10_000039`, cho phép trống, tự về null khi học liệu gốc bị xóa). Danh sách hiện nhãn "Bản sao".
- **Bỏ lưu trữ** (`POST …/{id}/unarchive`): học liệu từng xuất bản trở lại "đã xuất bản", chưa từng xuất bản thì về "bản nháp".
- **Lưu trữ hàng loạt** (`POST …/learning-objects/bulk-archive`, body `ids`, tối đa 200).
- **Thao tác theo lựa chọn:** mỗi thẻ học liệu chỉ còn ô tick, "Chỉnh sửa & Xem" (và "Kết quả" với Quiz). Tick một hay nhiều mục (hoặc "Chọn tất cả") thì hiện thanh "Đã chọn n học liệu" với Sao chép sang lớp khác, Lưu trữ, Bỏ lưu trữ, Xóa, Bỏ chọn. Sao chép, bỏ lưu trữ và xóa nhiều mục gọi API từng mục; mục lỗi được báo riêng.
- **Nút "Xóa" toàn app** (`button--danger-ghost`) nay có viền, cùng cỡ nút bên cạnh, chữ đỏ.
- **Sửa kèm:** quiz bản nháp (ví dụ bản sao mới) trước hiện "— câu hỏi" trên thẻ vì danh sách chỉ đếm câu của quiz đã xuất bản; nay đếm theo phiên bản mới nhất.
- **Đã kiểm thử trên local** bằng trình duyệt tự động: sao chép quiz Lớp A → Lớp B, lưu trữ, bỏ lưu trữ, xóa bản sao; dữ liệu khớp sau từng bước, không có lỗi console.
- **Tìm và lọc** (chỉ ở giao diện, tab "Thư viện học liệu" của trang khóa học): ô tìm theo tên; bộ lọc trạng thái **mặc định "Đang dùng"**, tức ẩn học liệu đã lưu trữ.

**Khái niệm cần dạy.**
- **Sao chép theo phiên bản:** bản sao mang nội dung đã chỉnh tay của học liệu gốc. Quiz chỉ tạo bản ghi câu hỏi (`quizzes`, `quiz_questions`) khi xuất bản, nên chép chỉ cần chép phiên bản.
- **Migration cộng thêm (additive):** thêm cột cho phép trống không đụng dữ liệu cũ. Container `api` tự chạy `php artisan migrate --force` khi khởi động, nên trên server chỉ cần backup rồi build lại.

**File chính:** `backend/app/Http/Controllers/LearningObjectController.php` (`copy`, `unarchive`, `bulkArchive`), `backend/routes/api.php`, `backend/database/migrations/2026_12_10_000039_add_copied_from_id_to_learning_objects.php`, `frontend/src/views/CourseDetailView.vue` (tab "Thư viện học liệu"), `frontend/src/services/learningObjectService.js`, test trong `ClassScopedLearningApiTest`.

**Điều cũ bị lỗi thời.**
- "Lưu trữ là một chiều": nay bỏ lưu trữ được.
- "Học kỳ sau phải sinh lại học liệu bằng AI": nay chép được sang lớp mới.
- "Danh sách hiện cả học liệu đã lưu trữ": nay mặc định ẩn; chọn bộ lọc "Đã lưu trữ" để xem.

**Câu hỏi kiểm tra.**
1. Sao chép một quiz đã xuất bản sang Lớp B thì sinh viên Lớp B thấy ngay không?
   - **Đáp án:** Không. Bản sao là bản nháp; giảng viên phải xuất bản trong Lớp B.
2. Vì sao không cho chép học liệu sang khóa học khác?
   - **Đáp án:** Trích dẫn trong học liệu trỏ tới giáo trình của khóa gốc. Khóa khác không có giáo trình đó nên trích dẫn sẽ hỏng.

### K-42 · 09/12/2026 · Nhánh `fix/calendar-copy-admin-badges` · Lời hướng dẫn đồng bộ lịch; thông báo admin tự cập nhật

**Chuyện gì xảy ra.** Mục K-42 này nằm sẵn trong PR của nhánh đó.
- **Đồng bộ lịch (giảng viên và sinh viên):** hộp thoại viết lại cho người dùng thật trên `flts.me`. Bỏ câu nhắc `localhost` (chỉ đúng khi chạy trên máy). Thêm bước Outlook và bước "bấm Tạo link rồi Sao chép". Tiêu đề thành "Đồng bộ với ứng dụng lịch"; nút mở thành "Đồng bộ lịch"; nút tắt thành "Tắt đồng bộ".
- **Số "chờ duyệt" trên thanh bên admin:** trước đây chỉ tải một lần khi mở web. Duyệt hay từ chối xong, số vẫn còn tới khi F5. Nay số được tải lại mỗi khi admin chuyển trang và ngay sau khi lưu hoặc từ chối một tài khoản (`frontend/src/stores/adminAlerts.js`).
- **Ô "tài liệu/học liệu xử lý lỗi" ở Tổng quan:** trước đây đếm **mọi lượt sinh từng lỗi**, kể cả lượt đã được "Thử lại" thành công, nên không bao giờ tự mất. Nay chỉ đếm học liệu mà **lượt sinh mới nhất** còn lỗi (`latestGenerationRun`). Dải cảnh báo cũng không còn hiện trống khi chỉ có tác vụ hàng đợi lỗi.
- **Trang Vận hành** mở từ ô lỗi đó nay lọc sẵn "Chỉ lỗi" (đọc `?status=failed`).

**Khái niệm cần dạy.**
- **Trạng thái dùng chung trong Vue:** một `ref` khai báo ở cấp module (ngoài component) là một biến dùng chung. Thanh bên và trang Tài khoản cùng đọc và cập nhật nó, nên không cần thư viện quản lý trạng thái.
- **Đếm theo trạng thái hiện tại, không theo lịch sử:** bảng `learning_object_generation_runs` lưu mọi lượt thử. Cảnh báo phải hỏi "lượt mới nhất có lỗi không", nếu không lỗi đã sửa vẫn bị đếm.

**File chính:** `frontend/src/views/CalendarView.vue`, `frontend/src/components/AppSidebar.vue`, `frontend/src/stores/adminAlerts.js`, `frontend/src/views/AdminUsersView.vue`, `frontend/src/views/AdminDashboardView.vue`, `frontend/src/views/AdminOperationsView.vue`, `backend/app/Http/Controllers/AdminDashboardController.php`, `backend/app/Http/Controllers/ClassSessionController.php`, test `test_dashboard_failed_generation_alert_ignores_runs_fixed_by_retry`.

**Điều cũ bị lỗi thời.**
- "Phải F5 thì số chờ duyệt mới mất": nay tự mất.
- "`operations.failed_generation_runs` ở Tổng quan là tổng số lượt sinh lỗi": nay là số học liệu đang lỗi. Trang Vận hành vẫn đếm theo lượt (đó là trang lịch sử).

**Câu hỏi kiểm tra.**
1. Học liệu A lỗi lần 1, thử lại lần 2 thành công. Ô lỗi ở Tổng quan đếm A không?
   - **Đáp án:** Không. Chỉ xét lượt mới nhất, mà lượt mới nhất đã hoàn tất.
2. Vì sao thanh bên không gọi API Tổng quan để lấy số chờ duyệt nữa?
   - **Đáp án:** API Tổng quan tính rất nhiều thứ (biểu đồ, sức khỏe AI). Gọi mỗi lần chuyển trang là phí; gọi danh sách tài khoản lọc `status=pending` chỉ cần đọc `pagination.total`.

### K-41 · 09/12/2026 · PR #98, #99, #101 · Server `flts.me` chạy thật; đo lại tìm kiếm trên server; tắt telemetry Chroma; gỡ 2 bộ câu hỏi

**Chuyện gì xảy ra.**
- **Deploy (08/12, không qua PR):** hệ thống chạy tại `https://flts.me` trên máy ảo Google Cloud `flts-prod`, theo `deploy/README.md`. Sao lưu bằng `./deploy/backup.sh` trước mỗi lần sửa dữ liệu.
- **Dữ liệu demo trên server** (nạp bằng API và script PHP, không chạy seeder): cô Lan, Khánh Linh, 2 giảng viên Triết học và Kinh tế vi mô, thêm 23 sinh viên; email đều đuôi `@flts.me`. 3 khóa, 4 lớp học phần, 3 giáo trình, 22 học liệu (20 đã xuất bản), 10 buổi học. Sinh viên tự làm học liệu qua API: 90 lượt làm Quiz, 60 phiên Flashcard, 101 lượt hoàn thành; thời điểm được rải lùi từ 14/11 đến 09/12. Mật khẩu chung **không** nằm trong repo.
- **PR #98:** tắt telemetry của ChromaDB (`ANONYMIZED_TELEMETRY=False` trong `ai-service/Dockerfile` và service `chroma` của cả hai file compose). Trước đó mỗi lần chạy in dòng lỗi "Failed to send telemetry event… capture() takes 1 positional argument" do Chroma 0.5.23 không hợp với bản `posthog` mới. Lỗi này vô hại, không ảnh hưởng kết quả.
- **PR #101:** biến môi trường ở PR #98 tắt việc gửi dữ liệu nhưng **không** làm mất dòng lỗi, vì Chroma vẫn gọi `posthog.capture()` theo cách gọi cũ và lỗi xảy ra trước khi kịp xét cờ tắt. Sửa bằng cách khóa `posthog<6` trong `ai-service/requirements.txt` (server đang dùng 5.4.0).
- **PR #99:** gỡ `lap-trinh-php.csv` và `vat-ly-thien-van.csv` khỏi `ai-service/evaluation/questions/`, vì hai giáo trình này không có trên server và không nằm trong bộ đo chính thức. `questions/README.md` ghi lệnh lấy lại từ commit `049e507` và cách chạy đo trên server.
- **Đo tìm kiếm trên server (09/12):** 89 câu đã duyệt của 3 giáo trình, file `ai-service/evaluation/results/retrieval_2026-12-09_prod.json`.

| | n | Hit@1 | Hit@5 | MRR@10 |
|---|---|---|---|---|
| Toán rời rạc | 30 | 96,7% | 100% | 0,975 |
| Triết học | 30 | 70,0% | 96,7% | 0,812 |
| Kinh tế vi mô | 29 | 75,9% | 93,1% | 0,836 |
| **Tổng** | 89 | 80,9% | 96,6% | 0,875 |

  Từng giáo trình khớp đúng với lần đo 04/12 trên máy phát triển. Câu trượt duy nhất vẫn là TH-02.

  Chạy lại lần hai sau PR #101: kết quả tìm kiếm trùng từng câu. Chỉ bộ chặn lạc đề lệch: chặn **17/20** câu lạc đề (lần đầu 18/20; TH-X08 "Tư tưởng Lão Tử về Đạo" lần này lọt), 0/89 câu đúng chủ đề bị chặn nhầm ở cả hai lần. Khi báo cáo ghi "17–18/20 tùy lần chạy".

**Khái niệm cần dạy.**
- **Đo lại trên môi trường khác để kiểm tra tính tái lập:** cùng model, cùng cách cắt, cùng câu hỏi thì số phải như nhau. Số khớp cho thấy kết quả không phụ thuộc máy.
- **Bộ chặn lạc đề không tất định:** câu sát ngưỡng cosine được Gemini phán xét, và Gemini không trả lời giống nhau mọi lần. Vì vậy số chặn lạc đề nên báo theo khoảng, còn số tìm kiếm (chỉ dùng embedding) thì lặp lại y hệt.
- **Code nằm trong image:** service `ai` chép code vào image khi build (`COPY . .`). Sau `git pull` phải chạy `./deploy/prod.sh up -d --build ai chroma`, không thì container vẫn chạy code cũ.

**File chính:** `ai-service/Dockerfile`, `ai-service/requirements.txt`, `docker-compose.yml`, `docker-compose.prod.yml`, `ai-service/evaluation/questions/`, `ai-service/evaluation/results/retrieval_2026-12-09_prod.json`.

**Điều cũ bị lỗi thời.**
- "Chưa có server thật; chờ mua VPS" (§3, §5): nay server đã chạy.
- "Còn phải duyệt `vat-ly-thien-van.csv`" (§5): bộ câu hỏi này đã gỡ.

**Câu hỏi kiểm tra.**
1. Vì sao trên server không dùng `php artisan tinker` hay seeder để tạo dữ liệu demo?
   - **Đáp án:** Image production không có tinker, và seeder tạo tài khoản với mật khẩu công khai. Dữ liệu được tạo qua API thật, cộng vài script PHP chạy bằng `prod.sh exec`.
2. Anh `git pull` trên server xong nhưng thư mục câu hỏi trong container vẫn còn 5 file. Vì sao?
   - **Đáp án:** Chưa build lại image `ai`. Code được chép vào image lúc build.

### K-40 · 08/12/2026 · PR #96 · Dọn `sample_document`, `docs/reference` là bộ tài liệu tiếng Anh; quy tắc làm việc song song

**Chuyện gì xảy ra.**
- **`.gitignore`:** git bỏ qua file Word, Excel, PowerPoint, PDF, drawio nằm ngay trong `sample_document/`, thư mục `sample_document/Hỏi đáp/` và file tạm Office. Bộ tài liệu tiếng Việt `C1SE.32_*` chỉ nằm trên máy người làm. Các file `.md` bàn giao và `sample_document/jira/` vẫn trong repo. Thêm `sample_document/DINH_DANG_TAI_LIEU_CHUAN.md` (chuẩn định dạng tài liệu, rút từ Proposal).
- **`docs/reference/`:** gỡ 10 file cũ (Proposal v1.1, Project Plan v1.1, User Story v1.1, DatabaseDesign v1.0, ArchitectureDesign REVIEW v1.1, Sprint1–4.xlsx) và thay bằng **22 tài liệu bản tiếng Anh** (khoảng 93 MB, lớn nhất là Project Document PDF 42 MB). `CODEBASE_GUIDE_VI.md` và bản bàn giao gia sư đã trỏ sang bộ mới.
- **Quy tắc làm việc song song** (không nằm trong code; anh Triều Nguyên chốt 08/12):
  - Antigravity làm trong thư mục chính `D:\CMU\Capstone1\FLTS`; Claude Code làm trong worktree `D:\CMU\Capstone1\FLTS-work`. Không bên nào đụng thư mục của bên kia.
  - Mỗi task một nhánh, giao cho đúng một bên; hai bên không sửa cùng một file một lúc.
  - Antigravity giữ quyền chạy docker (up, restart, rebuild, migrate). Thay đổi dữ liệu thì backup DB trước.
  - `TUTOR_SYNC.md`, `PROJECT_CONTEXT.md`, `README.md` chỉ Claude Code sửa.

**Khái niệm cần dạy.**
- **`.gitignore` chỉ chặn file chưa được theo dõi.** File đã nằm trong repo (như `TemplateDocument.docx`, file xlsx trong `jira/`) vẫn được theo dõi dù khớp mẫu ignore.
- **Git worktree:** một repo có thể checkout ra nhiều thư mục, mỗi thư mục ở một nhánh. Một nhánh không thể được checkout ở hai thư mục cùng lúc.

**File chính:** `.gitignore`, `docs/reference/`, `docs/CODEBASE_GUIDE_VI.md`, `sample_document/FLTS_SYSTEM_TUTOR_HANDOVER_PROMPT.md`.

**Điều cũ bị lỗi thời.**
- "Số giờ chính thức nằm trong `docs/reference/C1SE32_FLTS_Sprint{1..4}.xlsx`": nay là `docs/reference/C1SE.32_SprintBacklog_FLTS_ver1.4.xlsx` và `C1SE.32_ProjectPlan_FLTS_ver1.2.docx`. Các script cũ trong `sample_document/jira/` vẫn đọc file Sprint1–4 đã gỡ; phần import Jira đã xong nên không sửa.

**Câu hỏi kiểm tra.**
1. Clone repo mới về, có thấy `C1SE.32_TestCase_FLTS_ver1.3.docx` (bản tiếng Việt) không?
   - **Đáp án:** Không. Bản tiếng Việt bị ignore trong `sample_document/`. Chỉ có bản tiếng Anh `ver1.4` trong `docs/reference/`.

### K-39 · 08/12/2026 · PR #95 · Kết quả chấm học liệu S3a (bài 2)

**Chuyện gì xảy ra.** Vương và Khoa chấm độc lập 12 học liệu theo rubric 14 tiêu chí, thang 1–5. Bộ học liệu gồm Quiz, Flashcard, Slide và Mindmap của chương 2 trong 3 giáo trình: Toán rời rạc 102–105, Triết học 120–123, Kinh tế vi mô 124–127. Tổng 516 ô điểm, không ô lỗi.

| Loại | Điểm trung bình theo tiêu chí |
|---|---|
| Quiz | Đúng nguồn 5,0 · Một đáp án đúng 5,0 · Đúng chủ đề 5,0 · Rõ ràng 4,85 · Đáp án nhiễu tốt 4,4 |
| Flashcard | Đúng nguồn 4,93 · Một ý 5,0 · Không trùng 4,87 |
| Slide | 5,0 cả 3 tiêu chí |
| Mindmap | **Đủ chương và mục chính 1,5** · Đúng cấu trúc 3,0 · Không bịa nút 3,0 |

- Độ khớp giữa 2 người (258 cặp ô): 85,7% giống hệt, 94,2% lệch không quá 1 điểm. Trung bình: Vương 4,82, Khoa 4,78.
- 18 điểm dưới 3: 11 ở Mindmap, 5 ở Quiz 102 và 120, 2 ở Flashcard.

**Khái niệm cần dạy.**
- **Chấm hai người độc lập** để đo độ tin cậy của điểm. Độ khớp cao nghĩa là rubric đủ rõ, điểm ít phụ thuộc người chấm.
- **Điểm yếu chính là Mindmap toàn chương**, và nó xuất phát từ việc nhận diện mục lục: hệ thống chỉ nhận ra một phần mục lục (nhất là Kinh tế vi mô), mà Mindmap dựng theo mục lục đó, nên thiếu mục chính.

**File chính:** `ai-service/evaluation/grading/BO_HOC_LIEU_CHAM.md` (cách chọn học liệu, kết quả, ghi chú), `ai-service/evaluation/grading/export/`, `ai-service/evaluation/results/grading_2026-12-08.json`. Phiếu CSV gốc nằm ở `grading/sheets/` (bị ignore, chỉ có trên máy anh Triều Nguyên).

**Những điểm người học hay hiểu nhầm.**
- **"Một đáp án đúng 5,0" không có nghĩa là quiz không lỗi.** Quiz 102 câu Q10 có 2 đáp án đúng (phương án C cũng đúng khi A, B rời nhau). Vương ghi lỗi này vào tiêu chí "Đáp án nhiễu" (1 điểm) và nhóm quyết định giữ nguyên điểm. Khi báo cáo phải nêu riêng.
- Khoa gõ nhầm "15" ở một ô, đã sửa thành 5 sau khi Khoa xác nhận.

**Câu hỏi kiểm tra.**
1. Muốn nâng điểm Mindmap, nên sửa phần sinh Mindmap hay phần nhận diện mục lục?
   - **Đáp án:** Phần nhận diện mục lục trước. Mindmap toàn chương dựng từ cây mục lục; mục lục thiếu thì Mindmap thiếu dù Gemini làm đúng.

### K-38 · 08/12/2026 · PR #94 · Hạn mức AI cho sinh viên và toàn hệ thống; gọn lại trang admin

**Chuyện gì xảy ra.**
- **Hạn mức mới trong Cài đặt hệ thống** (`SystemSettingService`):
  - `ai_daily_qa_limit_per_student`: số câu một sinh viên được hỏi trợ lý giáo trình mỗi ngày;
  - `ai_daily_global_generation_limit`: trần tổng lượt sinh học liệu của cả hệ thống mỗi ngày.

  Cả hai mặc định 0 (không giới hạn). Vượt hạn trả 429 kèm câu báo tiếng Việt.
- **Cách đếm hạn mức đổi:** lượt có trạng thái `failed` **không bị tính**. "Một ngày" tính từ 0 giờ đến 23:59 **giờ Việt Nam**, kể cả khi app chạy múi giờ khác.
- **API mới** `GET /api/me/ai-quota`: trả số đã dùng, giới hạn và số còn lại của người đang đăng nhập. Sinh viên thấy hạn mức hỏi đáp; giảng viên thấy hạn mức sinh học liệu, xử lý tài liệu và trần chung.
- **Trợ lý giáo trình** hiện "Hôm nay: x/y câu" ở đầu khung chat khi có đặt giới hạn.
- **Trang admin gọn lại:** bỏ thanh sức khỏe hạ tầng (database, AI service, Chroma, hàng đợi), bỏ danh sách job lỗi trong `failed_jobs`, bỏ khung cấu hình webhook cảnh báo.

**Khái niệm cần dạy.**
- **Lượt hỏi được đếm từ bảng `learning_events`** (sự kiện `study_qa_asked`). Sự kiện được ghi sau mỗi câu trả lời, kể cả câu trợ lý từ chối vì ngoài giáo trình, nên câu bị từ chối vẫn tốn một lượt.
- Giảng viên hỏi trợ lý không bị giới hạn lượt; chỉ bị chặn khi admin tắt hẳn AI.

**File chính:** `backend/app/Services/SystemSettingService.php`, `backend/app/Http/Controllers/StudentStudyQaController.php`, `AdminSettingsController.php`, `backend/routes/api.php`, `frontend/src/components/StudyQaAssistant.vue`, `frontend/src/views/AdminSettingsView.vue`, `AdminOperationsView.vue`, `AdminDashboardView.vue`.

**Điều cũ bị lỗi thời.**
- "Admin cấu hình webhook Slack/Discord trên giao diện" (K-35): giao diện đã bỏ. Backend vẫn giữ cài đặt `alert_webhook_url` và vẫn gửi cảnh báo giảng viên chờ duyệt nếu cài đặt này có giá trị, nhưng không còn chỗ nhập trên giao diện.

**Câu hỏi kiểm tra.**
1. Admin đặt 5 câu/ngày. Sinh viên hỏi 5 câu lúc 23:50 tối, 23:59 hỏi tiếp, 0:01 hỏi lại. Kết quả?
   - **Đáp án:** 23:59 bị chặn (429). 0:01 hỏi được, vì hạn mức đặt lại lúc 0 giờ giờ Việt Nam.
2. Giảng viên tạo 3 học liệu, 1 cái lỗi. Với hạn 3 lượt/ngày, còn tạo được không?
   - **Đáp án:** Còn 1 lượt. Lượt lỗi không bị tính.

### K-37 · 08/12/2026 · PR #92, #93 · Tài khoản demo là cô Lan và Khánh Linh; bỏ nút đăng nhập nhanh

**Chuyện gì xảy ra.**
- **PR #92:** seeder không còn tạo "Demo Lecturer" (`lecturer@flts.test`), "Demo Student" (`student@flts.test`) và khóa mẫu `FLIP-101`. Seeder giờ tạo:
  - giảng viên **ThS. Nguyễn Thị Lan** `lan.nguyen@flts.test`;
  - sinh viên **Nguyễn Khánh Linh** `khanhlinh.mth@flts.test`;
  - khóa `MTH 254` Toán Rời Rạc của cô Lan, có Khánh Linh ghi danh.

  `admin@flts.test` giữ nguyên. Mật khẩu vẫn là `DemoPass123!`.
- **Nhánh `feat/remove-demo-login-buttons`:** xóa hẳn hàng nút "Tài khoản Demo: Giảng viên / Sinh viên / Admin" ở trang đăng nhập, gồm cả hàm `fillDemo` và CSS `.demo-accounts`. Muốn đăng nhập thì gõ email và mật khẩu như người dùng thật. Mục K-37 này nằm sẵn trong PR của nhánh đó.
- **Dữ liệu trên máy dev**, tạo bằng script, không nằm trong seeder:
  - **ThS. Phạm Minh Tuấn** `tuan.pham@flts.test` dạy khóa PHI 150 Triết Học Mác-Lênin (khóa 25);
  - **ThS. Lê Thu Hương** `huong.le@flts.test` dạy khóa ECO 251 Kinh Tế Vi Mô (khóa 26);
  - 2 khóa này trước đó do cô Lan tạo để làm bộ học liệu chấm S3a, nay được chuyển chủ;
  - cả 24 sinh viên lớp MTH 254 đều tham gia thêm 2 khóa này;
  - mỗi khóa có 4 học liệu đã xuất bản (Quiz, Flashcard, Slide, Mindmap; mã 120–127);
  - 2 giảng viên mới có đủ trang cá nhân: ảnh đại diện, ảnh bìa, giới thiệu, giờ tiếp sinh viên, số điện thoại, liên kết.

**Khái niệm cần dạy.**
- **Seeder chạy mỗi lần container `api` khởi động** và dùng `firstOrCreate`. Vì vậy seeder chỉ tạo khi chưa có, không sửa và không xóa dữ liệu đã có. Trên máy dev, 2 tài khoản cũ `lecturer@flts.test` và `student@flts.test` **vẫn còn** trong database, chỉ là seeder không tạo nữa. Khóa 5, 8, 9 của `lecturer@flts.test` chứa 3 giáo trình (doc 17, 21, 22) mà bộ đo tìm kiếm chính thức dùng.
- **Chuyển chủ khóa học** là đổi `courses.lecturer_id` và người tạo trong `teaching_documents.uploaded_by`, `document_processing_runs.requested_by`, `learning_objects.created_by`, `learning_object_versions.created_by`. Nội dung học liệu không đổi. Bộ chấm vẫn dùng đúng phiên bản 1.
- **Không tạo học liệu mới** cho 2 khóa này, nên không tốn Gemini. 8 học liệu này **cũng là bộ học liệu chấm S3a bài 2**, không được sửa hay tạo lại.

**File chính:** `backend/database/seeders/DatabaseSeeder.php`, `backend/tests/Feature/ClassSectionFoundationTest.php` (test seeder đổi `FLIP-101` thành `MTH 254`), `frontend/src/views/LoginView.vue`, `frontend/src/assets/main.css`, `README.md`, `docs/CODEBASE_GUIDE_VI.md`.

**Kiểm tra thật:**
- Test seeder đạt.
- Đăng nhập bằng Khánh Linh qua API: thấy 3 khóa (Toán Rời Rạc 8 học liệu, Triết học 4, Kinh tế vi mô 4).
- `npm run build` đạt sau khi xóa nút.
- Trước khi sửa dữ liệu đã sao lưu database: `backups/flts-before-demo-lecturers-2026-12-08.sql`.

**Điều cũ bị lỗi thời.**
- "Tài khoản demo là `lecturer@flts.test` / `student@flts.test`, khóa mẫu `FLIP-101`": nay là cô Lan và Khánh Linh, khóa `MTH 254`.
- "Trang đăng nhập có nút điền nhanh tài khoản demo": nay đã bỏ.

**Câu hỏi kiểm tra.**
1. Sau PR #92, đăng nhập bằng `lecturer@flts.test` trên máy dev còn được không? Trên một máy cài mới thì sao?
   - **Đáp án:** Trên máy dev vẫn được, vì tài khoản đã có sẵn trong database và seeder không xóa. Trên máy cài mới thì không, vì seeder không còn tạo tài khoản này.
2. Vì sao chuyển chủ khóa Triết học và Kinh tế vi mô thay vì tạo khóa mới cho 2 giảng viên mới?
   - **Đáp án:** Không phải tải và xử lý lại giáo trình, không tốn Gemini. Bộ học liệu chấm S3a vẫn giữ nguyên nội dung. Cô Lan chỉ còn dạy Toán rời rạc, đúng với kịch bản demo.

### K-36 · 08/12/2026 · PR #91 · Trợ lý hỏi đáp theo giáo trình cho sinh viên

**Chuyện gì xảy ra.** Sinh viên có một **khung chat nổi** khi xem Mindmap, xem Slide và xem lại bài Quiz. Sinh viên hỏi bằng tiếng Việt, trợ lý trả lời **chỉ dựa trên giáo trình của khóa** và kèm trích dẫn nguồn. Câu ngoài giáo trình bị từ chối.

**Cách hoạt động (từ dễ đến kỹ thuật):**
1. Sinh viên gõ câu hỏi. Giao diện gửi kèm tối đa 6 lượt chat trước và một "gợi ý ngữ cảnh", ví dụ nút mindmap hay slide đang xem, hoặc câu quiz đang xem lại.
2. **Backend** `POST /api/courses/{course}/study-qa` (`StudentStudyQaController`) kiểm tra:
   - người hỏi là sinh viên của khóa hoặc giảng viên chủ khóa;
   - admin chưa tắt AI;
   - khóa đã có giáo trình được xử lý.

   Giới hạn **20 câu mỗi phút mỗi người** (`throttle:study-qa`). Câu hỏi dài 3–1.500 ký tự.
3. **AI service** `POST /internal/v1/tutor/ask` (`app/generators/study_qa.py`):
   - Tìm các đoạn giáo trình liên quan trong Chroma. Câu hỏi ngắn thì ghép thêm câu hỏi trước và gợi ý ngữ cảnh để tìm cho đúng.
   - Nếu độ giống cao nhất dưới ngưỡng TopicGuard (`TOPIC_MIN_SIMILARITY`), trợ lý **từ chối ngay mà không gọi Gemini**: "Câu hỏi này nằm ngoài phạm vi giáo trình…".
   - Nếu không, Gemini trả JSON gồm `supported`, câu trả lời và số thứ tự nguồn. Prompt bắt chỉ dùng các đoạn được đưa vào, và coi câu hỏi, lịch sử chat, gợi ý là **dữ liệu không đáng tin**, không phải lệnh, để chống prompt injection.
   - Gemini tự nhận nguồn không đủ thì trả lời từ chối. Số nguồn sai bị loại bỏ.
4. Mỗi câu sinh viên hỏi được ghi một `learning_events` loại `study_qa_asked`, kèm có trả lời được hay không và số trích dẫn.

**Khái niệm cần dạy.**
- **RAG hỏi đáp và RAG tạo học liệu dùng chung một nền:** cùng kho vector, cùng TopicGuard, cùng cách trích dẫn. Khác nhau ở đầu ra (câu trả lời thay vì quiz) và ở chỗ có lịch sử hội thoại.
- **Hai lớp chặn lạc đề:** lớp ngưỡng độ giống thì rẻ, không tốn Gemini. Lớp Gemini tự đánh giá thì bắt được trường hợp đoạn văn giống chữ nhưng không trả lời được câu hỏi.

**File chính:** `ai-service/app/generators/study_qa.py`, `ai-service/app/routers/retrieval.py`, `ai-service/app/schemas/retrieval.py`, `backend/app/Http/Controllers/StudentStudyQaController.php`, `frontend/src/components/StudyQaAssistant.vue`, `frontend/src/views/StudentMindmapView.vue`, `StudentSlideView.vue`, `QuizAttemptView.vue`. Test: `ai-service/tests/test_study_qa.py`, `backend/tests/Feature/StudentStudyQaApiTest.php`.

**Điều cũ bị lỗi thời.** "Sinh viên chỉ học bằng học liệu dựng sẵn, không hỏi được AI": nay hỏi được, trong phạm vi giáo trình.

**Những điểm người học hay hiểu nhầm:**
- "Đây là chatbot như ChatGPT": sai. Trợ lý chỉ trả lời từ đoạn giáo trình tìm được và phải ghi nguồn. Câu ngoài giáo trình bị từ chối.
- "Bộ đo S3a đã đo trợ lý này": sai. Bộ đo tìm kiếm chỉ đo phần tìm đoạn. **Chất lượng câu trả lời của trợ lý chưa được đo.**

**Câu hỏi kiểm tra.**
1. Sinh viên hỏi "còn ví dụ khác không?". Làm sao hệ thống biết đang nói về chủ đề nào?
   - **Đáp án:** Câu hỏi ngắn dưới 40 ký tự thì truy vấn tìm kiếm được ghép thêm câu hỏi trước của sinh viên và gợi ý ngữ cảnh (nút mindmap, slide, câu quiz đang xem). Gemini cũng nhận tối đa 6 lượt chat gần nhất.
2. Vì sao câu lạc đề rõ ràng có thể bị từ chối mà không tốn lượt gọi Gemini?
   - **Đáp án:** Nếu độ giống cao nhất của các đoạn tìm được thấp hơn ngưỡng TopicGuard, AI service trả lời từ chối ngay, trước bước gọi Gemini.

### K-35 · 08/12/2026 · PR #90 · Trung tâm quản trị: thống kê, vận hành, cài đặt hệ thống, từ chối giảng viên

**Chuyện gì xảy ra.** Admin có thêm nhiều trang và chức năng:
- **Dashboard có biểu đồ** (thư viện `chart.js` và `vue-chartjs`) và tình trạng hệ thống: AI service còn sống không, đang dùng model nào.
- **Trang Khóa học** (`/admin/courses`): danh bạ mọi khóa học.
- **Trang Vận hành** (`/admin/operations`):
  - xem các lần xử lý tài liệu và các job hàng đợi bị lỗi;
  - **chạy lại** lần xử lý tài liệu bị lỗi;
  - chạy lại hoặc xóa job lỗi.
- **Trang Cài đặt** (`/admin/settings`), lưu trong bảng mới **`system_settings`** (cặp khóa–giá trị):
  - bật hoặc tắt toàn bộ AI (`ai_generation_enabled`);
  - giới hạn số lượt tạo học liệu và số lượt xử lý tài liệu **mỗi giảng viên mỗi ngày** (0 là không giới hạn);
  - **thông báo hệ thống**: một dải thông báo hiện trên đầu mọi trang, gọi qua `GET /api/system/announcement`;
  - **webhook cảnh báo**: gửi tin khi có giảng viên mới chờ duyệt; có nút gửi thử. Cài đặt `alert_on_failed_jobs_threshold` (ngưỡng job lỗi) lưu được nhưng **chưa có code nào dùng nó để gửi cảnh báo**.
- **Quản lý tài khoản:**
  - đăng xuất cưỡng bức một người dùng;
  - gửi lại thư kích hoạt;
  - **từ chối giảng viên chờ duyệt** kèm lý do (bắt buộc 5–500 ký tự). Tài khoản bị chuyển sang `suspended`, phiên đăng nhập bị thu hồi, có ghi nhật ký quản trị `lecturer_rejected`, và giảng viên nhận thư `LecturerRejectedMail`.
- **Nhật ký quản trị xuất được ra file CSV** (`/admin/audit-logs/export`).

**Khái niệm cần dạy.**
- **Công tắc và hạn mức đặt ở backend, không phải ở giao diện:** `SystemSettingService::ensureGenerationAllowed` và `ensureDocumentProcessingAllowed` được gọi trong mọi API tạo học liệu và xử lý tài liệu. Bị chặn thì trả **429** kèm câu giải thích. Trợ lý hỏi đáp (K-36) cũng tôn trọng công tắc tắt AI.
- **Cài đặt hệ thống lưu trong database** chứ không phải `.env`, nên admin đổi được ngay trên web mà không phải khởi động lại. Mỗi khóa có kiểu (bool, int, string) và giá trị mặc định khai báo trong code (`SystemSettingService::SCHEMA`).
- **Cảnh báo là "gửi và quên":** webhook có thời gian chờ 3 giây. Gửi lỗi chỉ ghi log, không làm hỏng việc đăng ký.

**Bảng mới:** `system_settings` (`key` duy nhất, `value`, `updated_by` trỏ tới `users`), migration `2026_12_08_000038_create_system_settings_table`.

**File chính:** `backend/app/Services/SystemSettingService.php`, `AdminAlertService.php`, `backend/app/Http/Controllers/AdminSettingsController.php`, `AdminOperationsController.php`, `AdminCourseController.php`, `AdminUserController.php` (`reject`, `revokeSession`, `resendVerification`), `backend/app/Mail/LecturerRejectedMail.php`, `frontend/src/views/AdminSettingsView.vue`, `AdminOperationsView.vue`, `AdminCoursesView.vue`, `frontend/src/components/AdminCharts.vue`, `frontend/src/layouts/AppShell.vue` (dải thông báo). Test: `backend/tests/Feature/AdminControlCenterApiTest.php`.

**Điều cũ bị lỗi thời.**
- "Admin chỉ duyệt giảng viên bằng cách đổi trạng thái sang Hoạt động, không từ chối được" (K-29): nay có nút từ chối kèm lý do và thư báo.
- "Muốn tắt AI phải sửa `.env`": nay admin tắt được trên web.

**Câu hỏi kiểm tra.**
1. Admin đặt giới hạn 5 lượt tạo học liệu mỗi ngày. Giảng viên gọi thẳng API lần thứ 6 (không qua giao diện) thì sao?
   - **Đáp án:** Bị chặn với HTTP 429 và câu "Bạn đã đạt giới hạn tạo học liệu AI trong ngày (5 lượt/ngày)…", vì kiểm tra nằm trong controller ở backend.
2. Từ chối một giảng viên khác gì tạm khóa họ?
   - **Đáp án:** Từ chối chỉ áp dụng cho tài khoản đang `pending`, bắt buộc có lý do, ghi nhật ký `lecturer_rejected` và gửi thư kèm lý do. Kết quả cuối vẫn là `suspended` và phiên bị thu hồi.

### K-34 · 07/12/2026 · PR #87 · Đổi dấu `o` thành `x` ở 20 câu lạc đề

**Chuyện gì xảy ra.** Ở cột `verified`, 20 câu lạc đề đang đánh `o` thay vì `x`: TRR-X01 đến X10 (Toán rời rạc) và TH-X01 đến X10 (Triết học). Người duyệt xác nhận các câu này đã duyệt xong, nên PR #87 đổi `o` thành `x`. Ngoài ô này, không có gì khác thay đổi.

**Khái niệm cần dạy.**
- **Số đo không đổi:** script coi ô có ký tự bất kỳ là đã duyệt, nên trước và sau PR #87, `--verified-only` chọn đúng cùng một bộ câu. Kết quả chính thức 04/12 (K-31) giữ nguyên:
  - TopicGuard chặn **17/20** câu lạc đề;
  - TopicGuard chặn nhầm **0/104** câu hợp lệ.
- **Ý nghĩa của việc đổi:** trước đây không rõ `o` có nghĩa là "chưa chắc" hay không. Nay đã rõ, nên 3 câu lọt TopicGuard (TH-X06 Platon, TH-X08 Lão Tử, TH-X09 Einstein) là **kết quả thật**, phải báo cáo, không được loại ra.
- **Hiện trạng các bộ câu hỏi:**
  - Toán rời rạc 40/40, Triết học 40/40, Lập trình PHP 15/15 đã duyệt.
  - Kinh tế vi mô 29/40 đã duyệt. Còn KT-15 và 10 câu lạc đề.

**File chính:** `ai-service/evaluation/questions/toan-roi-rac.csv`, `ai-service/evaluation/questions/triet-hoc.csv`.

**Điều cũ bị lỗi thời.** Câu hỏi kiểm tra số 3 của K-31 ("Nếu `o` nghĩa là chưa chắc…") và việc "hỏi người duyệt dấu `o`" ở §5: không còn cần nữa.

**Câu hỏi kiểm tra.**
1. Vì sao đổi `o` thành `x` mà Hit@k, MRR và tỉ lệ chặn đều không đổi?
2. Ba câu lạc đề lọt TopicGuard đều nói về triết gia hoặc nhà khoa học. Vì sao loại câu này khó chặn hơn câu "Cách nấu phở bò"?

### K-33 · 05/12/2026 · PR #85 · Số câu, thẻ, slide theo phạm vi nguồn chỉ còn là khuyến nghị

**Chuyện gì xảy ra.** Trên trang tạo học liệu (chế độ **Theo chủ đề**), mỗi phạm vi nguồn (Tập trung, Cân bằng, Mở rộng) có một mức số lượng `scopeCaps`. Trước đây mức này là **trần cứng**:
- nó là `max` của ô nhập;
- nhập vượt hoặc đổi sang phạm vi hẹp hơn thì số bị tự giảm;
- bấm Tạo thì báo lỗi "Phạm vi … hỗ trợ tối đa …".

Điều này mâu thuẫn với bước Kiểm tra nguồn, vốn có thể đề xuất nhiều hơn. Ví dụ khi thử ở mức Cân bằng, mức cứng là 12 nhưng Kiểm tra nguồn đề xuất 16. Nay với Quiz, Flashcard, Slide:
- trần ô nhập là **trần backend** (Quiz 20, Flashcard 15, Slide 10, theo `LearningObjectController`);
- `scopeCaps` chỉ còn là mức khuyến nghị. Dòng gợi ý đổi thành "Khuyến nghị khoảng N … với phạm vi nguồn đang chọn.";
- nhập vượt mức khuyến nghị thì hiện cảnh báo màu vàng "Vượt mức khuyến nghị; nguồn có thể không đủ, nội dung dễ bị lặp. Nên chọn phạm vi rộng hơn.", không chặn, không tự giảm số. Đổi phạm vi cũng không tự giảm.

**Không đổi:**
- **Mindmap:** độ sâu vẫn bị chặn theo phạm vi (2/3/4 tầng), vì độ sâu là cấu trúc sơ đồ, không phải số lượng.
- **Chế độ Toàn tài liệu:** trần như cũ. Trần đó vốn đã bằng trần backend.
- **Backend, AI service,** `top_k`, `max_pages`, `recommended_output_limit`: không đổi. Phạm vi nguồn vẫn quyết định AI lấy bao nhiêu đoạn và bao nhiêu trang.

**Khái niệm cần dạy.**
- **Gợi ý mềm và trần cứng:** trần cứng đặt ở nơi có lý do bắt buộc (backend validate, cấu trúc sơ đồ). Còn mức phụ thuộc lượng nguồn chỉ là ước lượng, nên để người dùng quyết định và cảnh báo khi rủi ro.
- **Kiểm tra nguồn vẫn là chốt an toàn:** số yêu cầu lớn hơn mức gợi ý của AI service thì kết quả là `limited` (nguồn hạn chế), không phải `insufficient` (không đủ nguồn), nên vẫn tạo được. Nút "Dùng mức đề xuất N" vẫn còn.
- **Rủi ro còn lại:** ở chế độ Theo chủ đề, AI service bắt buộc Gemini trả đúng số mục và không trùng câu hỏi, sai thì báo lỗi `QUIZ_SCHEMA_INVALID` (Flashcard và Slide tương tự). Xin nhiều mục trên nguồn hẹp thì dễ gặp lỗi này hơn.

**File chính:** `frontend/src/views/LearningObjectsView.vue` (`generationSettings.backendMax`, `activeOutputMax`, `activeRecommendedMax`, `exceedsRecommendation`, `outputHint`, `setSourceScope`, `generate`).

**Kiểm tra thật (05/12):** `npm run build` đạt. Frontend chưa có test tự động, nên thử bằng Playwright trên bản build mới, tài khoản `lecturer@flts.test`, khóa Toán rời rạc:
- Quiz mức Cân bằng, nhập 18: giữ 18, có cảnh báo. Đổi sang Tập trung: vẫn 18. Nhập 25: bị đưa về 20.
- Kiểm tra nguồn báo "Nguồn còn hạn chế; nên tạo tối đa khoảng 16 mục", nút Tạo vẫn bấm được. Tạo xong **quiz 18 câu** (học liệu 118).
- Mindmap mức Cân bằng, độ sâu 5: bị đưa về 3.
- Chưa bấm thử Flashcard, Slide (dùng chung code với Quiz) và chế độ Toàn tài liệu.

**Điều cũ bị lỗi thời.** "Mỗi mức ánh xạ sang … giới hạn khối lượng đầu ra" (`PROJECT_CONTEXT.md` mục 40): với Quiz, Flashcard, Slide nay chỉ là khuyến nghị; mục 40 đã có dòng "Cập nhật 05/12/2026 (PR #85)".

**Câu hỏi kiểm tra.**
1. Vì sao Mindmap vẫn chặn độ sâu theo phạm vi, còn Quiz thì không?
2. Giảng viên nhập 18 câu ở mức Tập trung: những gì xảy ra từ lúc nhập tới lúc tạo xong, và điểm nào có thể làm lần tạo thất bại?

### K-32 · 05/12/2026 · PR #83 · Chọn tài liệu bằng `--document` khi trùng tên file

**Chuyện gì xảy ra.** Người học tạo thêm một tài khoản giảng viên thử (`lan.nguyen@flts.test`, khóa 24) và tải lại đúng file `Giao trinh Toan Roi rac.pdf` (doc 55). Khi chạy `retrieval_eval.py` cho Toán rời rạc, script dừng với thông báo "matches several documents": tên trong cột `document_file` khớp cả doc 17 (khóa 5, bản đo chính thức) lẫn doc 55. Người học muốn giữ tài khoản thử, nên PR #83 sửa script thay vì xóa dữ liệu.

**Khái niệm cần dạy.**
- **Tùy chọn `--document <id>`:**
  - Khi một `document_file` khớp nhiều tài liệu, script chọn tài liệu có id được truyền vào. Có thể lặp lại, ví dụ `--document 17 --document 22`.
  - Không truyền thì script vẫn dừng như cũ, và thông báo chỉ cách dùng `--document`. Script cố ý không tự đoán tài liệu, để không âm thầm đo sai giáo trình.
  - Id tài liệu đã chọn được ghi vào mục `documents` trong file kết quả, nên vẫn biết lần đo dùng tài liệu nào.
- **Dòng `Failed to send telemetry event ...`:** đây là cảnh báo của thư viện Chroma khi gửi thống kê sử dụng. Dòng này vô hại, không liên quan đến kết quả đo.

**Kiểm tra thật (05/12):**
- Không có `--document`: script dừng và hiện thông báo mới.
- Có `--document 17`, 30 câu Toán rời rạc đã duyệt, `--no-guard`: Hit@1 96,7%, Hit@5 100%, MRR 0,975. Kết quả **khớp đúng** với phần Toán rời rạc của lần đo 25/11. File kết quả của lần chạy thử đã được xóa, không lưu vào repo.

**File chính:** `ai-service/evaluation/retrieval_eval.py` (`locate`, `main`).

**Điều cũ bị lỗi thời.** "Mỗi file chỉ tải một lần trên toàn server, nếu không script dừng" (K-31): nay tải trùng vẫn đo được bằng `--document <id>`. Điều kiện "mỗi môn một khóa riêng, trong khóa chỉ có giáo trình đó" **vẫn giữ nguyên**.

**Câu hỏi kiểm tra.**
1. Vì sao script dừng khi tên file khớp 2 tài liệu, thay vì tự chọn tài liệu có id nhỏ hơn?
2. Đo cả 4 bộ câu hỏi một lần mà chỉ Toán rời rạc bị trùng: lệnh cần thêm gì?

### K-31 · 04/12/2026 · PR #81 · Sửa 2 câu Kinh tế vi mô, chạy lại bộ đo tìm kiếm

**Chuyện gì xảy ra.** Người học rà lại 4 file câu hỏi cùng Claude Code. Claude Code đọc chữ từng trang của 4 file PDF đang lưu trong hệ thống và so với cột `quote`: **105/105 câu có đáp án** có câu trích nằm đúng trang ghi trong `answer_pages`. So bản nháp 21/11 với bản đã duyệt: người duyệt **không sửa** câu hỏi, số trang hay câu trích, chỉ điền `verified` và `note`. Dựa vào ghi chú của người duyệt, PR #81 sửa 2 câu rồi chạy lại cả bộ `--verified-only`.
- **KT-04:** câu hỏi cũ "Vì sao tiền lương bỏ lỡ lại là khoản tốn kém lớn nhất…" đổi thành "Theo sách, nhiều người coi khoản nào là chi phí lớn nhất khi đi học đại học?". Trang 8 chỉ nêu đó là cách nhiều người hiểu, không giải thích vì sao.
- **KT-11:** `answer_pages` từ `28` thành `28;29`. Trang 29 cũng nói về điểm cân bằng.

**Kết quả chạy lại** (`results/retrieval_2026-12-04.json`, 104 câu):

| | Hit@1 | Hit@3 | Hit@5 | Hit@10 | MRR@10 |
|---|---|---|---|---|---|
| 25/11 | 77,9% | 93,3% | 97,1% | 99,0% | 0,856 |
| **04/12** | **78,8%** | 93,3% | **97,1%** | 99,0% | **0,862** |

- Chỉ KT-11 đổi hạng (3 → 1). 103 câu còn lại giữ nguyên hạng: phần tìm kiếm ổn định giữa 2 lần chạy.
- TopicGuard vẫn chặn **17/20** câu lạc đề (lọt TH-X06 Platon, X08 Lão Tử, X09 Einstein), chặn nhầm **0/104**. TH-16 và TH-19 được Gemini chấm "partial" thay vì "full" nhưng vẫn cho qua: phần phán xét có dao động nhẹ.
- Câu trượt duy nhất vẫn là TH-02.

**Khái niệm cần dạy.**
- **Các chỉ số khác chưa có trong script.** Script chỉ tính Hit@k và MRR@10. Claude Code tính thêm từ danh sách đoạn đã lưu của lần chạy 25/11 (chưa nằm trong script, chưa tính cho lần 04/12): Recall@5 96,2%, Recall@10 98,6%, Precision@5 45,2%, Precision@10 28,9%. Hit@k và Recall@k chỉ khác nhau ở 17 câu có nhiều trang đáp án. Precision bị đánh giá thấp vì chỉ trang đáp án được tính là đúng. nDCG, MAP, kappa, RAGAS, latency, chi phí, baseline và ablation đều **chưa có**.
- **Cột `verified`:** script coi **ô có ký tự bất kỳ** là đã duyệt, kể cả `o`.
- **Dùng lại bộ câu hỏi trên server:** script tìm tài liệu theo `document_file` (đoạn tên file PDF), không dùng `course_id`, `document_id`. Điều kiện:
  - tải đúng file PDF cũ, giữ tên;
  - **mỗi môn một khóa riêng, trong khóa chỉ có giáo trình đó**, như máy phát triển (khóa 5, 8, 9, 21), vì script tìm trong cả khóa;
  - mỗi file chỉ tải một lần trên toàn server, nếu không script dừng vì tên khớp 2 tài liệu.
- **Chạy trên server:** image `ai` có sẵn thư mục `evaluation` (`COPY . .`), nên chạy được `deploy/prod.sh exec ai python -m evaluation.retrieval_eval --verified-only`. Phải chép file kết quả ra bằng `deploy/prod.sh cp`, vì build lại container là mất file.
- **`topic_guard_set.json` đã cũ:** file tìm 5 môn theo `mth254`, `POS 151`, `HIS 361`, `PHI 150`, `Vi Mô`. Máy phát triển hiện chỉ còn `PHI 150` và `Vi Mô`. Chạy lại hiệu chỉnh bây giờ chỉ được 2/5 môn.

**File chính:** `ai-service/evaluation/questions/kinh-te-vi-mo.csv`, `ai-service/evaluation/results/retrieval_2026-12-04.json`.

**Điều cũ bị lỗi thời.** "Số chính thức: vị trí 1 đạt 77,9%, MRR 0,856" (K-27, §3): nay là 78,8% và 0,862. Hit@5 vẫn 97,1%.

**Những điểm người học hay hiểu nhầm:**
- "Nói RAG đúng 97%": sai. 97,1% là tỉ lệ có đoạn đúng trang trong top 5. Chất lượng học liệu chưa có số vì bài chấm học liệu chưa làm.
- "Trên server nên dồn các giáo trình vào một khóa demo": sai. Gộp khóa thì câu hỏi tìm lẫn sang sách khác, số không so được với máy phát triển.

**Câu hỏi kiểm tra.**
1. Vì sao sửa `answer_pages` của KT-11 làm MRR toàn bộ tăng từ 0,856 lên 0,862?
2. Trên server, Triết học có mã tài liệu 3 thay vì 21. Có phải sửa CSV không?
3. Nếu `o` nghĩa là "chưa chắc", tỉ lệ chặn câu lạc đề trong số câu đánh `x` là bao nhiêu?

### K-30 · 03/12/2026 · PR #79 · Email báo giảng viên đã được duyệt

**Chuyện gì xảy ra.** Sau K-29, giảng viên chờ duyệt không biết lúc nào được duyệt, phải tự thử đăng nhập lại. Nay khi admin chuyển tài khoản từ **Chờ duyệt** sang **Hoạt động**, hệ thống gửi thư "Tài khoản giảng viên FLTS đã được duyệt" kèm link trang đăng nhập.

**Khái niệm cần dạy.**
- **Gửi đúng một lần, đúng lúc:**
  - Thư chỉ gửi khi trạng thái đổi **từ `pending` sang `active`**.
  - Mở khóa một tài khoản từng bị tạm khóa (`suspended` → `active`) không phải là "duyệt", nên không gửi thư.
- **Gửi sau khi lưu xong:**
  - Thư được gửi **sau** transaction ghi trạng thái và nhật ký quản trị, và nằm trong `try/catch`.
  - Nếu Gmail lỗi, việc duyệt vẫn được lưu, chỉ ghi cảnh báo vào log. Giảng viên vẫn đăng nhập được bình thường.
  - Cách làm này giống thư kích hoạt ở K-28.
- **Mailable:** mỗi loại thư là một class trong `app/Mail/` cộng một view Blade trong `resources/views/emails/`. Hiện có 3 loại:
  - `WelcomeMail`: thư kích hoạt;
  - `PasswordResetMail`: thư đặt lại mật khẩu;
  - `LecturerApprovedMail`: thư báo đã được duyệt.

**File chính:** `backend/app/Mail/LecturerApprovedMail.php`, `backend/resources/views/emails/lecturer-approved.blade.php`, `backend/app/Http/Controllers/AdminUserController.php` (`update`), `backend/tests/Feature/LecturerApprovalApiTest.php`.

**Điều cũ bị lỗi thời.** "Giảng viên phải tự thử đăng nhập lại để biết đã được duyệt chưa" (K-29): nay có thư báo.

**Kiểm tra thật:**
- PHPUnit 204/204 (1334 assertion) trên SQLite. Test kiểm tra 3 điều: duyệt thì gửi đúng 1 thư; chưa duyệt thì không gửi; khóa rồi mở lại thì không gửi thêm.
- Thư được render thử trong container dev: tiêu đề và nội dung đúng. Không gửi thư thật trong lúc test.

**Câu hỏi kiểm tra.**
1. Vì sao gửi thư sau transaction chứ không gửi bên trong?
2. Admin khóa rồi mở lại một giảng viên đã được duyệt từ trước: giảng viên có nhận thư không? Vì sao?

### K-29 · 03/12/2026 · PR #77 · Giảng viên tự đăng ký phải được admin duyệt

**Chuyện gì xảy ra.** Trước đây ai đăng ký cũng tự chọn được vai trò giảng viên, nên một sinh viên có thể tự tạo tài khoản giảng viên rồi mở khóa học. Nay tài khoản giảng viên tự đăng ký ở trạng thái **chờ duyệt** cho tới khi admin duyệt. Sinh viên không bị ảnh hưởng.

**Khái niệm cần dạy.**
- **Thêm trạng thái thay vì thêm cột:** `users.account_status` có thêm giá trị `pending`, cạnh `active` và `suspended`. Nhờ vậy dùng lại được những gì đã có:
  - middleware `AuthenticateToken` vốn chặn mọi tài khoản không phải `active`;
  - màn hình đổi trạng thái của admin;
  - nhật ký `admin_audit_logs`.

  "Duyệt" chỉ là đổi `pending` → `active`.
- **Thứ tự kiểm tra khi đăng nhập** (đều là HTTP 403):
  1. bị khóa;
  2. chưa kích hoạt email (`email_unverified`);
  3. chờ duyệt (`account_pending`).

  Email được kiểm trước để admin chỉ phải duyệt những người có hộp thư thật.
- **Đổi enum bằng `->change()`:** MySQL chạy `ALTER TABLE … MODIFY`, còn SQLite dựng lại bảng. Rollback chuyển `pending` thành `suspended` chứ không thành `active`, để tài khoản chưa duyệt không được mở khóa ngoài ý muốn.
- **Giao diện admin:** dashboard có dòng "Giảng viên chờ duyệt". Bấm vào mở danh sách tài khoản lọc `?status=pending`. Ô chọn trạng thái chỉ hiện "Chờ duyệt" khi tài khoản đang ở trạng thái đó.
- **Tài khoản đang chờ duyệt** vẫn yêu cầu đặt lại mật khẩu và gửi lại thư kích hoạt được; chỉ tài khoản bị khóa mới bị chặn.

**File chính:** `backend/app/Http/Controllers/AuthController.php` (`register`, `login`), `AdminUserController.php`, `AdminDashboardController.php`, `backend/database/migrations/2026_12_03_000037_add_pending_account_status.php`, `backend/tests/Feature/LecturerApprovalApiTest.php`, `frontend/src/views/RegisterView.vue`, `AdminDashboardView.vue`, `AdminUsersView.vue`, `AdminAuditLogView.vue`.

**Điều cũ bị lỗi thời.**
- "Trạng thái tài khoản chỉ có Hoạt động / Tạm khóa": nay có thêm Chờ duyệt.
- "Đăng ký giảng viên xong là tạo khóa học được": nay phải kích hoạt email **và** được admin duyệt.

**Kiểm tra thật:**
- PHPUnit 204/204 trên MySQL 8.4. CI trên commit của PR: 5/5 job đạt.
- Trên stack dev:
  - giảng viên chờ duyệt bị chặn (`account_pending`);
  - dashboard đếm 1, danh sách lọc thấy đúng tài khoản;
  - admin duyệt xong thì giảng viên đăng nhập được;
  - tài khoản thử đã được xóa.

**Câu hỏi kiểm tra.**
1. Vì sao thêm giá trị `pending` vào `account_status` lại ít việc hơn thêm một cột `approved_at`?
2. Một giảng viên vừa đăng ký, chưa bấm link email, đăng nhập thì nhận thông báo nào? Vì sao không phải "chờ duyệt"?
3. Khi rollback migration, vì sao tài khoản `pending` thành `suspended` chứ không thành `active`?

### K-28 · 03/12/2026 · PR #76 · Kích hoạt tài khoản qua email; CI chạy lại sau 3 tuần

**Chuyện gì xảy ra.** Trước đây ai cũng đăng ký được bằng email không phải của mình, và đăng ký xong là đăng nhập ngay. Nay thư gửi lúc đăng ký chứa **link kích hoạt**; chưa bấm link thì không đăng nhập được. Khi sửa PR này, nhóm phát hiện **CI GitHub đã không chạy từ 11/11**, nên PR này cũng sửa luôn CI và một test chỉ lỗi trên MySQL.

**Khái niệm cần dạy.**
- **Link ký số (signed URL):** server gắn vào link một chữ ký tạo từ khóa bí mật `APP_KEY`, kèm thời điểm hết hạn. Sửa một ký tự là chữ ký sai. Vì vậy không cần lưu token trong database như khi đặt lại mật khẩu.
  - Chữ ký tính trên **đường dẫn tương đối** (`URL::temporarySignedRoute(..., false)` và `hasValidSignature(false)`). Link đi qua frontend (`FRONTEND_URL/api/auth/verify-email/{id}?expires=…&signature=…`), nên tên máy khác `APP_URL` vẫn hợp lệ, cả trên máy dev lẫn sau khi deploy.
- **Ai phải kích hoạt:** chỉ tài khoản tự đăng ký (`register` ghi `email_verified_at = null`). Hook `User::booted()` tự đánh dấu "đã kích hoạt" cho tài khoản tạo bằng seeder, admin hoặc test. Migration đánh dấu mọi tài khoản đã có là đã kích hoạt, nên không ai bị khóa.
- **Thứ tự kiểm tra khi đăng nhập:** sai mật khẩu → 422; bị khóa → 403; chưa kích hoạt → 403 với `code: email_unverified`. Mật khẩu được kiểm trước, nên người lạ không dò được email nào chưa kích hoạt.
- **Gửi lại thư:** `POST /api/auth/verify-email/resend` luôn trả cùng một câu, dù email có tồn tại hay không (giống đặt lại mật khẩu). Giới hạn 2 lần/phút mỗi email, 30 lần/giờ mỗi IP.
- **`autocomplete` trên ô mật khẩu:** `new-password` ở trang đăng ký, đặt lại và đổi mật khẩu, nên trình duyệt không tự điền tài khoản đã lưu vào form đăng ký; `current-password` ở trang đăng nhập.
- **Vì sao CI chết mà không ai biết:** khối `env` ở cấp job dùng `${{ runner.temp }}`, mà ngữ cảnh `runner` chỉ dùng được trong từng bước. GitHub từ chối cả file, không tạo job nào, và ghi lượt chạy là "failure" với tên là đường dẫn file. Check bắt buộc vì vậy treo ở "Waiting" mãi.
- **SQLite dễ dãi hơn MySQL:** một test gỡ bảng `class_sections` trong khi bảng `class_sessions` (thêm ngày 17/11) vẫn trỏ khóa ngoại vào nó. SQLite cho gỡ, MySQL thì không. Đây đúng là lý do có job `backend-mysql`.

**File chính:** `backend/app/Http/Controllers/AuthController.php` (`register`, `login`, `verifyEmail`, `resendVerification`), `backend/app/Models/User.php`, `backend/app/Mail/WelcomeMail.php`, `backend/resources/views/emails/welcome.blade.php`, `backend/database/migrations/2026_12_03_000036_add_email_verified_at_to_users.php`, `backend/tests/Feature/EmailVerificationApiTest.php`, `frontend/src/views/LoginView.vue`, `RegisterView.vue`, `components/BaseInput.vue`, `.github/workflows/ci.yml`, `backend/tests/Feature/ClassSectionFoundationTest.php`.

**Điều cũ bị lỗi thời.**
- "Đăng ký xong là đăng nhập được": nay phải kích hoạt trước. Tài khoản demo vẫn đăng nhập bình thường.
- "Mail chạy local đi vào Mailpit": máy dev của nhóm gửi **thư thật qua Gmail SMTP** (cấu hình `MAIL_*` trong `.env`). Container Mailpit vẫn có nhưng không dùng. Đừng test đăng ký bằng địa chỉ giả.
- "CI đã chạy cho mọi PR từ 11/11": sai, CI chỉ chạy thật trở lại từ PR #76.

**Kiểm tra thật:** PHPUnit 202/202 trên SQLite và trên MySQL 8.4; `npm run build` đạt; trên stack dev: đăng ký → đăng nhập bị chặn → link bị sửa thì bị từ chối → link đúng thì kích hoạt → đăng nhập được. Người học đã tự đăng ký bằng email thật và kích hoạt thành công. CI trên commit cuối của PR: 5/5 job đạt.

**Những điểm người học hay hiểu nhầm:**
- "Form đăng ký hiện sẵn email và mật khẩu là lỗi dữ liệu": không, đó là Chrome tự điền tài khoản đã lưu. Đã sửa bằng `autocomplete`.

**Câu hỏi kiểm tra.**
1. Vì sao link kích hoạt không cần lưu token trong database mà vẫn không giả mạo được?
2. Nếu deploy mà quên cấu hình SMTP thật, chuyện gì xảy ra với người dùng mới?
3. Vì sao một test đạt trên SQLite lại có thể lỗi trên MySQL?

### K-27 · 24–25/11/2026 · PR #74 · Script đo tìm kiếm, script chấm học liệu, số đo chính thức đầu tiên

**Chuyện gì xảy ra.** S3a có đủ công cụ: `retrieval_eval.py` đo tìm kiếm trên bộ câu hỏi; `grading_eval.py` cùng lệnh `evaluation:export-learning-objects` để chấm học liệu. 104 câu đã được Vương, Khoa và anh Triều Nguyên duyệt và đo chính thức.

**Khái niệm cần dạy.**
- **Hai bài kiểm tra:**
  - **Bài 1 (tìm kiếm):** có đáp án đúng là số trang, nên máy tự so được.
  - **Bài 2 (học liệu):** không có bản đúng duy nhất, nên người chấm cho điểm 1–5 theo barem; máy chỉ tạo phiếu và cộng điểm.
  - **Không script nào dùng LLM để chấm.**
- **Hit@k:** đáp án đúng nằm trong k đoạn đầu. **MRR:** trung bình của 1/hạng của đoạn đúng đầu tiên. "Trúng" nghĩa là đúng tài liệu **và** khoảng trang của đoạn chứa một trang đáp án.
- **`document_file`:** tìm tài liệu theo tên file PDF, nên bộ câu hỏi không phụ thuộc ID database. Chạy được trên máy từng thành viên và trên server.
- **`--verified-only`:** chỉ tính các câu đã có người duyệt. Đây là số chính thức; chạy toàn bộ chỉ để xem trước.
- **Kết quả 25/11 (104 câu):** top 5 đạt 97,1%, vị trí 1 đạt 77,9%, MRR 0,856. Câu `paraphrase` yếu nhất ở vị trí 1 (69%). TopicGuard chặn 17/20 câu lạc đề, chặn nhầm 0/104.

**Những điểm người học hay hiểu nhầm:**
- "Chưa tick `verified` thì không chạy được": sai. Script chạy mọi câu; `verified` chỉ để lọc số chính thức.
- "Database mỗi người khác nhau thì không duyệt chung được": sai. Duyệt chỉ cần CSV và PDF.
- **Excel vùng Việt Nam** lưu CSV bằng dấu `;` và cắt số trang dạng `7;8`. Nên duyệt bằng Google Sheets, hoặc kiểm tra lại sau khi lưu.

**File chính:** `ai-service/evaluation/retrieval_eval.py`, `grading_eval.py`, `questions/` (README + 5 CSV), `grading/` (README, `rubric.csv`), `results/retrieval_2026-11-25.json`, `backend/app/Console/Commands/ExportLearningObjects.php`.

**Câu hỏi kiểm tra:**
1. Một câu có đáp án ở trang 60, hệ thống trả 3 đoạn ở trang 58, 59–61, 102. Hạng và điểm MRR của câu là bao nhiêu?
2. Vì sao số liệu đưa vào báo cáo phải chạy bằng `--verified-only`?

### K-26 · 21/11/2026 · PR #73 · Cấu hình production để deploy lên VPS

**Chuyện gì xảy ra.** Nhóm chọn deploy lên **một VPS Ubuntu 24.04 (2 vCPU / 4 GB RAM) chạy Docker Compose**, dự kiến là gói VPS LINUX NVMe U.2 Plan 4 của InterData, khoảng 319.000đ/tháng đã gồm VAT. Thời gian chạy tới hết tháng 12 để bảo vệ. PR #73 chuẩn bị toàn bộ cấu hình và script; **chưa có server thật**.

**Khái niệm cần dạy.**
- **Vì sao không dùng Vercel + Supabase hay Firebase:**
  - FLTS có worker chạy nền tới 21–30 phút, mà hàm serverless bị giới hạn thời gian chạy.
  - Kho vector và file tải lên cần ổ đĩa lâu dài.
  - Database là MySQL, không phải Postgres.
  - Chuyển sang các nền tảng đó gần như phải viết lại backend.
- **`docker-compose.prod.yml`** chạy dưới tên project cố định **`flts-prod`**, nên có volume riêng (`flts-prod_*`) và không đụng bản đang code (`flts_*`) dù chạy trên cùng máy.
  - So với bản đang code: không mở cổng MySQL, Chroma và AI ra ngoài; tắt debug; giới hạn RAM cho từng dịch vụ; tự khởi động lại khi lỗi.
  - **Không chạy seeder demo**, vì seeder tạo `admin@flts.test` với mật khẩu công khai `DemoPass123!`. Tài khoản quản trị tạo bằng `deploy/create-admin.sh`, mật khẩu gõ tay.
- **Caddy** là cổng vào duy nhất (80/443), tự xin và tự gia hạn chứng chỉ HTTPS Let's Encrypt, rồi chuyển mọi yêu cầu tới Nginx của `web`.
- **Lỗi chỉ xuất hiện khi đã deploy (đã sửa):**
  - Sau 2 lớp proxy, Laravel thấy mọi người dùng có cùng một IP, nên giới hạn đăng nhập theo IP bị **cả lớp dùng chung**.
  - Nay `bootstrap/app.php` tin các proxy trong mạng Docker khi có biến `TRUSTED_PROXIES` (chỉ đặt ở production), và Nginx chuyển tiếp `X-Forwarded-For` / `X-Forwarded-Proto`.
- **Script trong `deploy/`:**
  - `setup-server.sh`: tường lửa 22/80/443, swap 4 GB, Docker, tài khoản `deploy`; tùy chọn `--lock-ssh` chỉ cho đăng nhập bằng khóa.
  - `prod.sh`: mọi lệnh production chạy qua đây; script **từ chối `-v`** (lệnh xóa volume).
  - `backup.sh` / `restore.sh`: MySQL + 4 volume, giữ 7 bản. Restore hỏi xác nhận và tự sao lưu trước khi khôi phục.

**Kết quả chạy thử thật trên laptop (21/11/2026):**
- Xử lý slide PHP 541 trang và Triết học 243 trang, rồi tạo 2 quiz. **Tổng RAM cao nhất khoảng 990 MB**; không dịch vụ nào bị dừng vì hết RAM. Gói 4 GB dư khoảng 2,5 GB.
- Đã chạy thử đạt: không có tài khoản demo, debug tắt, Laravel nhận đúng IP người dùng, sao lưu và khôi phục chạy được.

**Điều cũ bị lỗi thời:** "deploy là chạy nguyên `docker-compose.yml`" (bản đó dành cho phát triển: mở cổng database, bật debug, tạo tài khoản demo).

**Những điểm người học hay hiểu nhầm:**
- Cấu hình **không gắn với InterData**: VPS Ubuntu nào cũng chạy được (DigitalOcean qua GitHub Student Pack cũng được). Cloud lớn như AWS hay GCP phải mở thêm cổng ở tường lửa trên trang quản trị của họ.
- Chạy bản production trên laptop **không xóa** dữ liệu đang code, vì hai bản có volume khác nhau.
- Hôm bảo vệ vẫn có thể demo trực tiếp trên laptop; VPS chỉ cần khi hội đồng cần một link chạy liên tục.

**File chính:** `docker-compose.prod.yml`, `deploy/` (`README.md`, `Caddyfile`, `production.env.example`, `prod.sh`, `setup-server.sh`, `create-admin.sh`, `backup.sh`, `restore.sh`), `backend/bootstrap/app.php`, `frontend/nginx.conf`, `.gitattributes`.

**Câu hỏi kiểm tra:**
1. Vì sao bản production không chạy `db:seed` như bản đang code?
2. Nếu Laravel không tin proxy, điều gì xảy ra khi 6 sinh viên nhập sai mật khẩu trong cùng một phút?
3. Lệnh nào **không được** chạy trên server, và `prod.sh` chặn nó thế nào?

### K-25 · 21/11/2026 · PR #72 · Bộ câu hỏi ground truth và phiếu chấm cho S3a

**Chuyện gì xảy ra.** Anh Triều Nguyên nhận phần soạn dữ liệu đánh giá thay cho Vương và Khoa. Claude Code soạn nháp **150 câu hỏi** kèm trang đáp án, cộng mẫu phiếu chấm học liệu. **Script đo (Hit@5, MRR) chưa có.**

**Khái niệm cần dạy.**
- **Hai loại đánh giá:**
  - **Tìm kiếm** có đáp án đúng (câu hỏi nằm ở trang nào), nên máy tự so được.
  - **Học liệu** không có bản đúng duy nhất, nên người chấm theo barem 1–5.
- **Bộ câu hỏi** (`ai-service/evaluation/questions/*.csv`):
  - 30 câu cho mỗi giáo trình (Toán rời rạc, Triết học, Kinh tế vi mô) cộng 10 câu lạc đề mỗi môn.
  - 15 câu cho slide PHP và 15 câu cho 4 file Vật lý thiên văn.
  - Mỗi câu có `answer_pages` (**số trang của file PDF**, không phải số in ở chân trang) và `quote` chép nguyên văn từ trang đó.
  - Mọi câu trích đã được kiểm tra tự động là nằm đúng trang.
- **Kiểu câu** (`type`):
  - `definition`: định nghĩa.
  - `fact`: sự kiện hoặc con số.
  - `paraphrase`: hỏi bằng từ khác sách, khó nhất với tìm kiếm.
  - `concept`: giải thích hoặc so sánh.
  - `multi_page`: đáp án trải trên nhiều trang.
  - `off_topic`: câu phải bị chặn.

  Tách điểm theo kiểu để thấy hệ thống yếu ở đâu.
- **Phiếu chấm** (`ai-service/evaluation/grading/`): `rubric.csv` có 14 tiêu chí cho 4 loại học liệu; `grading_sheet.csv` để trống cho người chấm điền.
- Người duyệt chỉ cần đọc `question`, ghi `x` vào `verified`, ghi chú ở `note`. File lưu UTF-8 có BOM để Excel đọc đúng dấu; khi lưu từ Excel phải chọn "CSV UTF-8".

**Những điểm người học hay hiểu nhầm:**
- Bộ câu hỏi **không** phải "đáp án của học liệu"; nó là đáp án của bước tìm kiếm.
- Câu hỏi được đặt từ chữ của PDF gốc, **không** dùng chức năng tìm kiếm của hệ thống, để tránh đo vòng tròn.
- `course_id` và `document_id` là ID trên máy phát triển. S3a sẽ thêm cột `document_file` để script tìm tài liệu theo tên file, nên bộ câu hỏi vẫn dùng được sau khi deploy.
- Rerank (S4) dời sang Capstone 2; S3a vẫn làm ở Capstone 1 vì là số liệu để bảo vệ.

**File chính:** `ai-service/evaluation/questions/` (5 CSV + `README.md`), `ai-service/evaluation/grading/rubric.csv`, `grading_sheet.csv`.

**Câu hỏi kiểm tra:**
1. Vì sao mỗi câu cần cột `quote` khi đã có `answer_pages`?
2. Trang 52 của file PDF Kinh tế vi mô in số trang mấy ở chân trang?

### K-24 · 18/11/2026 · PR #71 · UX3: bỏ chữ kỹ thuật khỏi giao diện giảng viên

**Chuyện gì xảy ra.** Rà mọi màn hình giảng viên dùng, sửa 23 chỗ còn chữ kỹ thuật (16 mục cũ cộng 7 mục mới), anh Triều Nguyên duyệt cả 23.

**Khái niệm cần dạy.**
- Câu chữ viết theo **kết quả cho giảng viên**, không theo cách hệ thống làm. Ví dụ "Tài liệu giáo trình đã xử lý RAG" đổi thành "Tài liệu đã sẵn sàng tạo học liệu".
- **Bỏ hẳn** hai lựa chọn:
  - "Xử lý nhanh cho Demo (25 trang đầu)": giao diện không gửi `max_pages` nữa, luôn xử lý toàn bộ tài liệu. API vẫn nhận tham số này.
  - Khối "Cài đặt nguồn nâng cao" (Top K, ChromaDB): thay bằng 3 mức Tập trung / Cân bằng / Mở rộng.
- Kiểm tra tài liệu chỉ giữ kết luận và các đoạn trích, bỏ số đếm đoạn và điểm giống nhau (ví dụ "0.734").
- Trích dẫn không có trang hiện "Không rõ trang". Thông báo lỗi viết lại để nói giảng viên nên làm gì, ví dụ "Hãy giảm số lượng hoặc chọn thêm tài liệu".

**Điều cũ bị lỗi thời:** các ảnh chụp hoặc tài liệu còn "Top K", "ChromaDB", "Xử lý nhanh 25 trang".

**File chính:** các view giảng viên trong `frontend/src/views/`, thông báo phía server trong `backend/app/Http/Controllers/` và `backend/lang/`.

**Câu hỏi kiểm tra:** giảng viên muốn học liệu bám sát một mục hẹp thì chọn mức nào, và mức đó thay cho tham số kỹ thuật nào trước đây?

### K-23 · 18–19/11/2026 · PR #70 · Bộ slide có chương và mục, sửa chữ hỏng trong slide, mindmap không lỗi với tài liệu một mục

**Chuyện gì xảy ra.** Giáo trình PHP dạng slide (hơn 500 trang) và 4 file Vật lý thiên văn cho học liệu rất kém. Từ K-19, cả bộ slide chỉ là một mục, nên chế độ toàn tài liệu không có dàn ý. Chữ trong slide cũng hỏng: font VNI cũ ("CHUYEÅN ÑOÄNG"), chữ bị tách ("Gi ới thi ệu") hoặc dính liền ("Thiênvănhọclàmột…"). Mindmap toàn tài liệu của PHP còn lỗi 3 lần liền.

**Khái niệm cần dạy.**
- **Mọi thứ của S9 chỉ chạy cho bộ slide:** bộ slide là tài liệu có quá nửa số trang nằm ngang (cờ `slide_deck`). Giáo trình in dọc không đi qua code mới. Ba giáo trình (doc 17, 21, 22) đã được so lại với `main` và giống hệt về chữ, mục, chunk và metadata.
- **Sửa chữ trong slide (`ai-service/slide_deck.py`)**, chạy trước khi cắt chunk:
  - Gỡ chữ bị in đôi hoặc đổ bóng ("Câu lệnh if Câu lệnh if").
  - Gỡ tên ký hiệu của font ("/checkbld") và ký tự riêng của font.
  - Sửa chữ cái mã cũ: ñ→đ, ð→Đ.
  - Đổi font VNI sang Unicode **theo từng trang**. Chỉ đổi khi trang có ít nhất 3 ký tự chỉ VNI mới có, nên chữ Unicode bình thường như "phòng", "xuân" không bị đụng.
  - Nối âm tiết bị tách và tách chữ dính bằng luật ghép vần tiếng Việt cộng tần suất âm tiết trong chính tài liệu.
  - Mỗi bước sửa chỉ bật khi tài liệu thật sự có lỗi đó (ít nhất 5 chỗ), nên slide sạch và code giữ nguyên.
- **Mục lục cho slide (`app/services/slide_outline.py`):**
  - Lấy dòng tiêu đề của từng slide.
  - Một lần gọi Gemini (có cache) nhóm các slide thành chương (mỗi bài giảng) và mục (2–12 mục mỗi chương), theo trang bắt đầu (`structure_source = slide_outline`).
  - Code kiểm tra lại: trang phải tăng dần và nằm trong chương; bỏ mục trùng tên chương.
  - Kết quả "lười" (chương 8 slide trở lên mà có ít hơn 2 mục) bị từ chối và Gemini được hỏi lại 1 lần. Vẫn không đạt thì quay về một mục như K-19.
  - Lỗi 429 hoặc Gemini sập thì báo lỗi, không lặng lẽ quay về.
- **Chunk theo trang bắt đầu:** mục slide sở hữu các trang của nó, giống bookmark PDF.
- **Mindmap lỗi 3 lần:** tài liệu chỉ có một mục (tên file) bị bắt buộc dùng đúng 1 nhánh chính, trong khi bộ kiểm tra đòi ít nhất 2 nhánh. Nay một mục đơn lẻ không còn bị bắt buộc làm nhánh chính (`reliable_root_branches`).
- **"[Source 1]" sót cuối lời giải thích:** đã được gỡ. Bước này áp dụng cho mọi tài liệu.

**Kết quả đo thật (18/11/2026):**
- PHP (doc 49) có 16 chương, 91 mục, 168 chunk.
- Bốn file Vật lý thiên văn (doc 50–53) đều có mục lục; doc 52 (VNI) đã ra chữ Unicode sạch.
- Tạo đủ 4 loại học liệu × 2 chế độ (chủ đề / toàn tài liệu) cho PHP: 8/8 thành công. Quiz theo chủ đề lỗi một lần vì Gemini trích nguồn không tồn tại; bước kiểm tra đã chặn, tạo lại thì được.
- Tìm kiếm: 12 câu hỏi có đáp án, 12/12 đúng tài liệu, 10/12 có kết quả đầu đúng mục.
- pytest 144 passed.

**Điều cũ bị lỗi thời:** "bộ slide luôn là một mục đặt theo tên file" (K-19). Nay chỉ khi Gemini không dựng được mục lục đạt yêu cầu.

**Những điểm người học hay hiểu nhầm:**
- Các sửa này là quy tắc chung, không gắn với file PHP hay Vật lý.
- Tài liệu đã tải lên **trước** S9 chỉ được hưởng khi bấm xử lý lại. 13 file Lecture của Software Process (doc 36–48) chưa xử lý lại, vì mindmap #66 và #88 đang dùng chúng.
- Giáo trình in dọc bị lỗi VNI hoặc chữ dính **không** được sửa, vì phần sửa chữ chỉ chạy cho slide.
- Mục lục do Gemini dựng có thể khác nhau giữa hai lần xử lý lại.

**Giới hạn còn biết:**
- Chữ hoa trộn hai font ("BOÁN MÙA") không đổi được, vì "BOÁN" cũng là Unicode hợp lệ.
- Chữ dính lẫn tiếng Anh hoặc số ("Là1tậptinđượcserver") chưa tách được.
- Tiêu đề mindmap toàn tài liệu đôi khi mất dấu.
- Slide dạng ảnh scan vẫn chưa đọc được.

**File chính:** `ai-service/slide_deck.py`, `ai-service/app/services/slide_outline.py`, `ai-service/rag_pipeline.py` (`_extract_pdf`, `slide_sections`, `hierarchical_chunk_text`), `ai-service/app/services/ingestion.py`, `ai-service/app/generators/document_outline.py`, `ai-service/app/services/grounding.py`, `ai-service/tests/test_slide_deck_text.py`.

**Câu hỏi kiểm tra:**
1. Một giáo trình in dọc dùng font VNI được tải lên thì chữ có được đổi sang Unicode không? Vì sao?
2. Gemini trả mục lục mà mỗi chương chỉ có một mục trùng tên chương thì hệ thống làm gì, theo thứ tự?
3. Vì sao trang có cả "Nguyễn Nhật Kim Ngân" (Unicode) và "MAËT TRÔØI" (VNI) vẫn chỉ đổi phần VNI?

### K-22 · 17/11/2026 · PR #68 · Hồ sơ cá nhân, xếp hạng lớp, trang cá nhân, lịch dạy và lịch học

**Chuyện gì xảy ra.** Một nhánh lớn gồm ba nhóm tính năng cho người dùng, kèm 2 migration (đã sao lưu và chạy thử trên MySQL tạm trước khi chạy trên DB thật).

**Khái niệm cần dạy.**
- **Hồ sơ và ảnh (R1):** `users.avatar_path` và cột JSON `users.profile` (giới thiệu, tối đa 5 liên kết `https://`, số điện thoại, giờ tiếp sinh viên, tùy chọn hiện email, ẩn danh, ẩn hồ sơ, ảnh bìa). Ảnh tải lên được GD đọc lại, cắt và lưu WebP (đại diện 256×256, bìa 1200×300), nên mất hết thông tin ẩn như vị trí GPS và chặn tệp không phải ảnh. Ảnh có tên ngẫu nhiên, phục vụ ở `/api/avatars/{tên}` không cần token vì thẻ `<img>` không gửi được token. Image `api` phải cài thêm GD.
- **Điểm và chuỗi ngày học (R2):** tính lại từ `learning_events` và `flashcard_review_logs`, không thêm bảng. Luật điểm: quiz và bài kiểm tra flashcard = điểm ÷ 10, chỉ 2 lần đầu mỗi bài mỗi ngày; xem hết mindmap/slide = 2 điểm, 1 lần mỗi học liệu mỗi ngày; mỗi thẻ ôn = 1 điểm, tối đa 40/ngày; hệ số 1 + 0,1 × (chuỗi − 1), tối đa 2. Hôm nay chưa học thì chưa mất chuỗi.
- **Xếp hạng lớp (R3):** chỉ so sinh viên cùng **lớp học phần**, chỉ tính hoạt động trong lớp đó. Sinh viên thấy top 10 và dòng của mình ("top X%"), bật được "Ẩn danh tôi"; bằng điểm thì cùng hạng. Giảng viên thấy tên thật cả lớp và tắt được bảng xếp hạng (`class_sections.ranking_enabled`).
- **Trang cá nhân:** xem được khi là bạn cùng lớp học phần, giảng viên của khóa (luôn được), hoặc sinh viên xem giảng viên của mình. Ẩn hồ sơ hoặc đang ẩn danh thì bạn cùng lớp bị chặn (403). Email chỉ hiện khi chủ hồ sơ cho phép (giảng viên mặc định hiện, sinh viên mặc định ẩn). Trang khóa học của sinh viên có thẻ giảng viên kèm liên hệ và danh sách "Thành viên lớp".
- **Lịch (L1–L3):** bảng `class_sessions` (buổi học thuộc lớp học phần, có chuỗi lặp hằng tuần qua `series_id`, chương của giáo trình) và bảng nối với học liệu. **Hạn chuẩn bị = giờ bắt đầu buổi**; làm sau giờ học vẫn ghi nhận nhưng gắn "làm sau buổi học" và không tính là đã chuẩn bị. Giảng viên thấy màu sẵn sàng (đỏ: chưa có học liệu, cam: còn nháp, xanh: đã xuất bản) và nút "Tạo học liệu cho buổi này" (điền sẵn chủ đề và chương, tạo xong tự gắn). Sinh viên thấy học liệu cần làm, trạng thái và số thẻ đến hạn ôn. Trang Tổng quan có khối nhắc 7 ngày tới. Giao diện lịch dùng FullCalendar 6.1.20.
- **Đồng bộ lịch:** link đăng ký riêng `/api/calendar/feed/{token}.ics`, ứng dụng lịch tự tải lại; chỉ lưu SHA-256 của token; tạo link mới thì link cũ ngừng. Chỉ dùng được khi FLTS chạy trên máy chủ công khai.

**Điều cũ bị lỗi thời:** "sinh viên chỉ thấy tên giảng viên"; "tệp .ics là ảnh chụp, không tự cập nhật"; "chưa có bảng xếp hạng hay lịch".

**Những điểm người học hay hiểu nhầm:** điểm xếp hạng không phải điểm học tập chính thức; nó được tính lại mỗi lần mở trang từ dữ liệu gốc, nên đổi luật điểm không cần sửa dữ liệu.

**File chính:** `backend/app/Services/LearningPoints.php`, `backend/app/Http/Controllers/{AvatarController,LearningRankingController,ProfileController,ClassSessionController}.php`, `backend/database/migrations/2026_11_17_000034_*.php`, `..._000035_*.php`, `frontend/src/views/{AccountView,RankingView,ProfileView,CalendarView}.vue`, `frontend/src/components/{ActivityHeatmap,ClassMembers,UpcomingSessions}.vue`.

**Câu hỏi kiểm tra:**
1. Sinh viên làm cùng một quiz 3 lần trong ngày với điểm 80, 60, 100 thì được bao nhiêu điểm thô? Vì sao?
2. Vì sao ảnh đại diện phục vụ không cần token, mà vẫn không lộ ảnh của người khác một cách dễ dàng?
3. Sinh viên làm xong học liệu sau giờ học thì giảng viên thấy gì ở mục "đã chuẩn bị đủ trước giờ học"?

### K-21 · 17/11/2026 · PR #67 · Mindmap toàn tài liệu dựng từ mục lục; bookmark Triết học lồng sai

**Chuyện gì xảy ra.** Mindmap toàn tài liệu (tick đủ chương) không còn bám mục lục và không chạm tới mục con thấp nhất: Triết học Chương I chỉ còn 1 nhánh, Kinh tế vi mô chỉ 31 nút.

**Khái niệm cần dạy.**
- **Nguyên nhân 1, chọn chương lấy thiếu mục:** chương được mở rộng theo liên kết cha–con, mà 3 mục cấp 2 của Chương I Triết học không có liên kết về chương. Nay một chương là **mọi mục từ tiêu đề chương tới trước tiêu đề cùng cấp kế tiếp** theo thứ tự trong sách; không tick chương nào hoặc tick đủ mọi chương thì dùng cả tài liệu.
- **Vì sao 3 mục mất liên kết:** trong file PDF, tác giả lồng bookmark "B. NỘI DUNG", "I. …", "II. …" dưới bookmark "Phương pháp: Thuyết trình…" (một dòng mục tiêu bài học). Bước làm sạch bookmark loại dòng câu văn đó và đưa con của nó lên cấp cao nhất. Nay mục như vậy được gắn vào tiêu đề cấp cao hơn gần nhất phía trước.
- **Nguyên nhân 2, AI tự chọn nhánh:** số nút mục tiêu chỉ là gợi ý, bộ kiểm tra chỉ đòi khoảng 18 nút và 3 tầng, nên AI bỏ mục con và mỗi lần một khác. Nay **khung mindmap dựng từ mục lục đã lưu** (`mindmap_skeleton.py`) xuống đúng số tầng đã chọn; dưới mỗi mục thấp nhất là 2–4 ý chính. AI chỉ đặt tên mindmap và rút gọn ý thành nhãn. Bỏ mục "BÀI TẬP", "CÂU HỎI ÔN TẬP". "Mức độ chi tiết" giờ chỉ quyết định số ý dưới mỗi mục.

**Điều cũ bị lỗi thời:** "mindmap toàn tài liệu do AI tự chọn nhánh chính"; "chương = chương và các mục con theo liên kết cha–con".

**Những điểm người học hay hiểu nhầm:** mindmap chỉ chi tiết được tới mức mục lục hệ thống đọc ra. Kinh tế vi mô không có bookmark, tiêu đề được đoán từ chữ nên chương 2–5 chỉ có 1–2 mục; muốn dày hơn phải cải thiện bước nhận tiêu đề, không phải sửa mindmap.

**File chính:** `ai-service/app/generators/mindmap_skeleton.py`, `ai-service/app/generators/mindmap.py`, `ai-service/rag_pipeline.py` (`clean_pdf_bookmarks`), `backend/app/Models/DocumentSection.php` (`scopeKeys`).

**Câu hỏi kiểm tra:**
1. Chọn độ sâu 5 thì mục con ở tầng thứ 6 của mục lục đi đâu?
2. Vì sao mindmap Kinh tế vi mô vẫn mỏng hơn Triết học dù cùng cách dựng?

### K-20 · 17/11/2026 · PR #65 · Chọn chương cho chế độ toàn tài liệu, công thức toán và số dẫn chứng trong học liệu

**Chuyện gì xảy ra.** Slide "Lý Thuyết Tổ Hợp" của Toán rời rạc chỉ xoay quanh mục 2.3 dù chương 2 dài trang 17–48. PR #65 cho chọn chương ở chế độ toàn tài liệu, và sửa ba lỗi gặp khi thử: công thức hỏng trong flashcard, số "[28, 29]" lọt vào chữ, mindmap theo một chương luôn thất bại.

**Khái niệm cần dạy.**
- **Theo chủ đề khác toàn tài liệu thế nào:** theo chủ đề lấy khoảng 6–15 đoạn văn giống câu chủ đề nhất, nên không hiểu "chương"; toàn tài liệu đọc mọi đoạn của phạm vi đã chọn.
- **Chọn chương:** danh sách tài liệu trả thêm `chapters` (mục cấp 1). Laravel đổi chương đã tick thành `section_keys` (`<document_id>:<section_key>`, gồm mọi mục con) và lưu vào tham số tạo học liệu; AI service chỉ giữ đoạn văn thuộc các mục đó. Không tick chương nào thì dùng cả tài liệu.
- **Công thức hỏng vì JSON:** Gemini viết `\frac` với một dấu `\`; trong JSON `\f`, `\b`, `\t` là ký tự điều khiển, nên `\frac` thành "␌rac". Sửa ở nơi nhận kết quả (`restore_latex_escapes`) và ở `MathText.vue` cho học liệu đã lưu.
- **Số dẫn chứng lọt vào chữ:** dàn ý toàn tài liệu đánh số "[Evidence n]"; AI chép số vào cuối câu. Trích dẫn thật vẫn lưu riêng; nay cụm số ở cuối câu bị bỏ (`strip_evidence_markers`, và `MathText.vue`).
- **Lời nhắc toàn tài liệu thiếu yêu cầu LaTeX:** slide, flashcard, quiz toàn tài liệu trước đây viết "n!" như chữ thường. Nay có `WHOLE_DOCUMENT_TEXT_RULES`.
- **Mindmap một chương:** bộ kiểm tra bắt nhánh chính giữ các mục cấp 1 ("CHƯƠNG 2") và phải có ít nhất 2 nhánh, nên luôn thất bại. Nay một chương thì các mục con "2.1.", "2.2." là nhánh chính.

**Điều cũ bị lỗi thời:** "muốn học liệu theo chương thì đặt chủ đề là tên chương"; "mindmap toàn tài liệu luôn lấy chương làm nhánh chính".

**Những điểm người học hay hiểu nhầm:**
- "Số thẻ, số câu là cố định" — là giới hạn do lập trình viên đặt (Quiz 3–20, Flashcard 5–15, Slide 5–10, Mindmap 2–5 tầng), nới được nhưng không nên nới chung cho chế độ theo chủ đề.
- "Nguồn còn hạn chế thì không tạo được" — vẫn tạo được; vượt quá nhiều thì dễ bị bộ kiểm tra chất lượng loại sau một lần sửa.

**File chính:** `backend/app/Models/DocumentSection.php` (`scopeKeys`), `backend/app/Http/Controllers/LearningObjectController.php`, `backend/app/Http/Controllers/DocumentController.php`, `ai-service/app/services/retrieval.py`, `ai-service/app/services/grounding.py`, `ai-service/app/generators/document_outline.py`, `ai-service/app/schemas/common.py`, `frontend/src/views/LearningObjectsView.vue`, `frontend/src/components/MathText.vue`.

**Câu hỏi kiểm tra:**
1. Vì sao đặt chủ đề "Chương 2. Lý Thuyết Tổ Hợp" ở chế độ theo chủ đề vẫn chỉ ra mục 2.3?
2. `\frac` bị lưu thành ký tự gì, và vì sao `\neq` chỉ được sửa khi nằm trong `$...$`?
3. Chọn đúng một chương thì mindmap lấy gì làm nhánh chính?

### K-19 · 15/11/2026 · PR #62, #63 · Bộ slide thành một mục, chữ hoa tiếng Việt, thao tác hàng loạt trên tài liệu

**Chuyện gì xảy ra.** Môn Software Process & Quality chỉ có 13 file slide rời. Mindmap toàn tài liệu tạo từ chúng có 21 nhánh lộn xộn và thiếu 7 bài. PR #62 sửa gốc lỗi; PR #63 thêm thao tác hàng loạt trên danh sách tài liệu.

**Khái niệm cần dạy.**
- **Vì sao slide làm hỏng chế độ toàn tài liệu:** chế độ này dựng dàn ý từ tóm tắt của từng mục. Slide không có mục lục, nên hoặc không có mục nào (không có tóm tắt, tài liệu "vô hình"), hoặc dòng chữ in hoa trên slide bị nhận làm tiêu đề mục ("MONITOR AND").
- **Một tài liệu, một mục:** tài liệu không có mục, hoặc là bộ slide có tiêu đề đoán ra, thành một mục duy nhất đặt theo tên file (`structure_source = document`). Bộ slide được nhận ra khi quá nửa số trang nằm ngang. PDF có bookmark dùng được thì giữ nguyên.
- **Thứ tự tài liệu theo tên file**, số so theo giá trị (Lecture 2 trước Lecture 10).
- **Lỗi chữ hoa tiếng Việt ở bước xử lý:** `clean_text` đổi "CHI PHÍ" thành "CHI PH ⊆", "HÌNH" thành "H ⊂ NH" ngay trong nội dung chunk. K-16 mới sửa phần hiển thị; lần này sửa ở nguồn. Chỉ ký tự đứng riêng giữa hai khoảng trắng mới được coi là ký hiệu tập hợp.
- **"BÀI n" nối tiếp số chương là chương:** Kinh tế vi mô có "CHƯƠNG 1–6" rồi "BÀI 7"; trước đây "BÀI 7" nằm dưới chương 6.
- **Thao tác hàng loạt:** tải nhiều tệp một lần; tick nhiều tài liệu để tải về, xử lý / xử lý lại, hoặc xóa. Giao diện gọi API cũ cho từng tệp, nên API không đổi; tệp lỗi được nêu tên, các tệp khác vẫn chạy.
- **Trạng thái xử lý tự cập nhật:** trang khóa học dựa vào bộ theo dõi tác vụ nền (hỏi server 3,5 giây một lần khi có tác vụ chạy) để tải lại danh sách tài liệu, không cần F5.

**Điều cũ bị lỗi thời:** cảnh báo "trên 300 trang" và biến `DOCUMENT_LARGE_PAGES` (đã gỡ); câu "hệ thống chỉ đọc lớp chữ, sách scan nên chạy OCR trước" ở ô tải lên; "mỗi lần chỉ tải một tệp".

**Những điểm người học hay hiểu nhầm:** "chọn 14 tài liệu ở chế độ toàn tài liệu thì hệ thống không chạy được". Hệ thống vẫn nhận nhiều tài liệu; kết quả sai là do slide không có mục. Dữ liệu cũ chỉ đổi sau khi bấm "Xử lý lại".

**File chính:** `ai-service/rag_pipeline.py` (`whole_document_section`, `document_title`, `clean_text`, `_heading_level`), `ai-service/app/services/ingestion.py`, `ai-service/app/services/retrieval.py` (`document_order`), `ai-service/app/generators/document_outline.py`, `frontend/src/views/CourseDetailView.vue`, `frontend/src/components/FileDropzone.vue`.

**Câu hỏi kiểm tra:**
1. Vì sao một bài giảng không có mục nào lại không xuất hiện trong mindmap toàn tài liệu?
2. Sau PR #62, cần làm gì để 13 bài giảng đã upload từ trước có mục mới?
3. Xóa 5 tài liệu đã tick thì giao diện gọi API mấy lần? Một tệp xóa lỗi thì bốn tệp kia ra sao?

### K-18 · 14/11/2026 · PR #59 · OCR cho trang PDF không có lớp chữ (S8b)

**Chuyện gì xảy ra.** Trước đây trang scan hoặc ảnh bị bỏ qua (chỉ cảnh báo, theo 8a). Nay các trang đó được dựng thành ảnh và cho Gemini chép lại chữ (phương án A). Anh Triều Nguyên yêu cầu làm 8b trước S3.

**Khái niệm cần dạy.**
- **OCR lai (hybrid):** trang có lớp chữ vẫn đọc bằng pypdf (nhanh, miễn phí). Chỉ trang có dưới 20 ký tự (`OCR_MIN_CHARS`) mới gửi OCR, và chữ OCR chỉ được dùng khi dài hơn chữ pypdf đọc được.
- **Dựng trang thành ảnh bằng pypdfium2**, không dùng PyMuPDF vì giấy phép AGPL.
- **Model đọc ảnh là chính `gemini-3.5-flash-lite`** đang dùng để sinh học liệu; không đổi model. Prompt yêu cầu chép nguyên văn, công thức viết LaTeX, trang trống trả `[BLANK]`.
- **Cache theo hash ảnh trang** trong `ai_cache`: bấm thử lại hay xử lý lại không tốn lời gọi cho trang đã đọc. Câu trả lời rỗng (Gemini đôi khi dừng với lý do RECITATION) được hỏi lại tối đa 3 lần và không cache.
- **Ba loại trang thiếu chữ:** đọc được bằng OCR (`ocr_pages`; giao diện **không** cảnh báo vì người dùng không hiểu "OCR" là gì, anh Triều Nguyên chốt 14/11); OCR xác nhận trống (`blank_pages`, không cảnh báo); chưa đọc được do vượt `OCR_MAX_PAGES` (80) hoặc Gemini không trả lời (vẫn là `skipped_pages`, cảnh báo như 8a).
- **Marker `[Page n]` giữ nguyên**, nên chunking, trích dẫn số trang và mục lục chạy như cũ.

**Số liệu đã chạy thật:** PDF 12 trang chỉ có ảnh (dựng từ trang 20–31 giáo trình Triết học): 12/12 trang đọc được, lần đầu khoảng 17–22 giây, chạy lại 2 giây nhờ cache. So với lớp chữ gốc: CER 4,45%, WER 8,20% (chỉ là kiểm tra nhanh, chưa phải số đo chính thức với bản gõ tay).

**Điều cũ bị lỗi thời:** "Hệ thống chưa có OCR"; "PDF scan trả lỗi `NO_EXTRACTABLE_TEXT`" (nay chỉ khi OCR cũng không đọc được gì).

**Những điểm người học hay hiểu nhầm:** bài giảng Software Process & Quality báo "1/23 trang không có chữ" sau khi xử lý lại. Trang 16 là slide trống thật, không phải ảnh; trang có hình ở cuối (trang 23) đã có sẵn lớp chữ nên không cần OCR. Sau bản sửa, trang trống không còn bị cảnh báo.

**File chính:** `ai-service/app/services/ocr.py`, `ai-service/rag_pipeline.py` (`_extract_pdf`), `ai-service/app/services/gemini.py` (`read_page_image`), `ai-service/app/config.py`, `ai-service/evaluation/ocr_accuracy.py`, `backend/app/Http/Controllers/DocumentController.php`, `frontend/src/composables/useDocumentSettings.js`.

**Câu hỏi kiểm tra:**
1. Một trang có 300 ký tự lớp chữ có được gửi OCR không? Vì sao?
2. Xử lý lại một tài liệu scan 50 trang lần thứ hai thì tốn bao nhiêu lời gọi OCR?
3. Trang OCR trả `[BLANK]` khác gì trang bị bỏ qua vì vượt `OCR_MAX_PAGES`?

### K-17 · 13/11/2026 · PR #56, #57 · Trang tài khoản, nút "Xử lý lại", breadcrumb, timeout xử lý tài liệu (UX2)

**Chuyện gì xảy ra.** Nhánh `feat/ux2-account-reprocess-breadcrumbs` được merge hai lần: PR #56 là phần chính, PR #57 là các sửa thêm (thời gian giữ job của hàng đợi, breadcrumb, lời giới thiệu trang đăng nhập).

**Khái niệm cần dạy.**
- **Tự đổi họ tên và mật khẩu:** `PATCH /api/auth/me` chỉ nhận `name`; vai trò và email gửi kèm bị bỏ qua. `PUT /api/auth/password` cần đúng mật khẩu hiện tại, mật khẩu mới phải khác mật khẩu cũ và có cả chữ lẫn số, tối đa 5 lần mỗi phút.
- **Đăng xuất mọi nơi:** mỗi tài khoản chỉ có một token (`users.api_token_hash`). Đổi mật khẩu thì xóa giá trị này, nên mọi thiết bị, kể cả máy đang dùng, đều phải đăng nhập lại.
- **Xử lý lại không làm hỏng học liệu cũ:** trích dẫn lưu sẵn tên tài liệu và số trang. `vector_id` chỉ dùng làm khóa hiển thị, nên chunk đổi mã cũng không sao.
- **Ba con số timeout phải xếp đúng thứ tự:** HTTP client chờ AI service 1200 giây < job và worker xử lý tài liệu 1260 giây (để lỗi timeout được ghi lại trước khi worker ngắt job) < thời gian giữ job của hàng đợi `retry_after` 1860 giây. `retry_after` phải lớn hơn timeout dài nhất (worker tạo học liệu 1800 giây); nếu nhỏ hơn, job đang chạy dở sẽ bị coi là treo và giao cho worker khác chạy trùng.
- **Breadcrumb:** `AppBreadcrumb.vue` thay nút "Quay lại" ở 13 trang. Gốc đường dẫn đổi theo vai trò (giảng viên: "Khóa học"; sinh viên: "Khóa học của tôi"). Tên khóa được nhớ trong lúc trang còn mở; trang chi tiết khóa học truyền tên mới vào nên đổi tên là hiện ngay.

**Điều cũ bị lỗi thời:** timeout xử lý tài liệu 600 giây; `DB_QUEUE_RETRY_AFTER` mặc định 240; nút "Quay lại …" trên các trang con; lời giới thiệu trang đăng nhập cũ ("Nâng cao chất lượng dạy và học với AI & RAG").

**File chính:** `backend/app/Http/Controllers/AuthController.php`, `backend/routes/api.php`, `backend/bootstrap/app.php`, `backend/config/queue.php`, `backend/app/Jobs/ProcessTeachingDocument.php`, `backend/app/Services/RagService.php`, `docker-compose.yml`, `frontend/src/views/AccountView.vue`, `frontend/src/components/AppBreadcrumb.vue`, `frontend/src/views/CourseDetailView.vue`, `frontend/src/views/LoginView.vue`.

**Câu hỏi kiểm tra:**
1. Vì sao đổi mật khẩu xong thì chính máy đang dùng cũng bị đăng xuất?
2. Nếu `retry_after` là 240 giây mà một job xử lý tài liệu chạy 900 giây, chuyện gì có thể xảy ra khi có hai worker?
3. Xử lý lại một giáo trình thì quiz đã tạo trước đó có mất trích dẫn không? Vì sao?

### K-16 · 13/11/2026 · PR #55 · Chữ "HÌNH" hiện thành "H ⊂ NH" trên mindmap

**Chuyện gì xảy ra.** Node mindmap của giáo trình Triết học hiện "HỌC THUYẾT H ⊂ NH THÁI". Dữ liệu và font đều đúng; lỗi nằm ở component hiển thị công thức `MathText.vue`.

**Khái niệm cần dạy.**
- **Lỗi font Symbol cũ:** file Word soạn bằng MathType đôi khi đọc ra ký hiệu toán thành chữ có dấu (Ì thay cho ⊂, È thay cho ∪). `MathText` có quy tắc đổi ngược lại.
- **Vì sao hỏng:** quy tắc đổi cả chữ nằm giữa hai chữ cái, mà È, Ì, Í cũng là chữ hoa tiếng Việt. Nay chỉ đổi khi ký tự đứng riêng giữa hai khoảng trắng ("A Ì B").
- **Vì sao trang biên tập vẫn đúng:** ô sửa chữ không đi qua `MathText`. Flashcard, Quiz và mindmap thì có, nên đều được sửa.

**File chính:** `frontend/src/components/MathText.vue`.

**Câu hỏi kiểm tra:**
1. Vì sao cùng một node, ô biên tập hiện đúng mà sơ đồ hiện sai?
2. Sau bản sửa, chuỗi "AÌB" (không có khoảng trắng) có còn được đổi thành "A ⊂ B" không?

### K-15 · 13/11/2026 · PR #54 · Phiên đăng nhập và thông báo (UX1), giới hạn upload và trang không có chữ (S7+8a)

**Chuyện gì xảy ra.** PR #54 gộp hai nhánh nối tiếp nhau: UX1 (`fix/ux-essentials`) và S7+8a (`feat/upload-limits-empty-page-warning`).

**Khái niệm cần dạy.**
- **UX1:** hết phiên đăng nhập thì phát sự kiện `flts:session-expired` và đưa về trang đăng nhập; `useUnsavedChanges` chặn rời trình soạn khi chưa lưu; `AppModal` dùng được bằng bàn phím; toast có hàng đợi và `aria-live`; thông báo lỗi API bằng tiếng Việt (`lang/vi`).
- **Một nguồn cho giới hạn upload:** `DOCUMENT_MAX_MB` (mặc định 50). Container `api` ghi `upload_max_filesize`/`post_max_size` khi khởi động, container `web` ghi `client_max_body_size` (thêm 1 MB cho phần bao multipart). Laravel đọc qua `config/documents.php`, không gọi `env()` trực tiếp vì `env()` trả null khi đã cache config.
- **Ba tầng chặn file quá lớn:** Nginx trả 413 (vượt hẳn), PHP và Laravel trả 422 tiếng Việt kèm con số.
- **Trang không có chữ (8a):** pypdf chỉ đọc lớp chữ. Trang scan hoặc ảnh được đếm vào `skipped_pages` và hiện cảnh báo "N/M trang không có chữ". Tài liệu xử lý trước 8a trả `null` (không rõ), không phải 0.
- **Tài liệu lớn:** chọn toàn tài liệu với tổng > 300 trang (`DOCUMENT_LARGE_PAGES`) thì giao diện cảnh báo, không chặn.

**Điều cũ bị lỗi thời:** "giới hạn 10 MB", biến `DOCUMENT_MAX_KB`.

**Những điểm người học hay hiểu nhầm:** sau H1, lần xử lý đầu tiên chậm hơn trước vì có thêm bước Gemini tóm tắt từng mục. Giáo trình Triết học 243 trang, 62 mục, 977 chunk đã vượt 600 giây ở lần đầu; lần thử lại dùng cache chỉ mất 19 giây.

**File chính:** `backend/config/documents.php`, `backend/app/Http/Controllers/DocumentController.php`, `backend/Dockerfile`, `frontend/docker-entrypoint.d/40-upload-limit.sh`, `frontend/src/composables/useDocumentSettings.js`, `ai-service/rag_pipeline.py`.

**Câu hỏi kiểm tra:**
1. Upload file 55 MB thì tầng nào chặn, mã lỗi gì? File 50,5 MB thì sao?
2. Vì sao Laravel đọc giới hạn qua `config()` chứ không qua `env()`?
3. Một sách scan 200 trang upload lên thì hệ thống báo gì, và các trang đó có được dùng làm nguồn không?

### K-14 · 13/11/2026 · PR #53 · Nhận diện thương hiệu FLTS

**Chuyện gì xảy ra.** Nhóm có bộ logo chính thức (thư mục `flts-logo/`, phương án B "Sách tri thức"). Giao diện thay chữ "F" bằng logo thật và đổi màu nhấn theo bộ nhận diện.

**Khái niệm cần dạy.**
- **Design token:** màu được khai báo một lần ở `frontend/src/assets/main.css` (`--color-accent`…). Đổi token là đổi màu toàn hệ thống: xanh dương `#1e5eff` thành teal `#0F766E` (theme sáng) và mint `#5EEAD4` (theme tối).
- **Logo theo theme:** component `BrandLogo.vue` có bản biểu tượng và bản ngang. Bản ngang tự đổi sang logo trắng khi bật theme tối.
- **Favicon, icon ứng dụng, web manifest:** khai báo trong `frontend/index.html`, file nằm ở `frontend/public/`. Nginx phục vụ manifest với `application/manifest+json`.
- **Giữ màu phân biệt:** Flashcard trước dùng teal, nay trùng màu nhấn nên đổi sang indigo.

**File chính:** `flts-logo/`, `frontend/public/`, `frontend/src/components/BrandLogo.vue`, `frontend/src/assets/main.css`, `frontend/index.html`, `frontend/nginx.conf`.

**Câu hỏi kiểm tra:**
1. Muốn đổi màu nhấn của toàn hệ thống thì sửa ở đâu, và vì sao chỉ cần sửa một chỗ?
2. Vì sao màu của loại Flashcard phải đổi theo?

### K-13 · 11/11/2026 · PR #52 · Sửa lỗi xóa khóa học trên MySQL và chạy test trên MySQL

**Chuyện gì xảy ra.** C4 phát hiện trên MySQL không xóa được khóa học còn sinh viên hoặc học liệu (`ERROR 1451`). Tệ hơn, vector Chroma và file đã bị xóa trước khi DB từ chối.

**Khái niệm cần dạy.**
- **Thứ tự xóa trong transaction:** xóa các dòng trỏ tới lớp (học liệu, enrollment) trước, rồi mới xóa khóa, để khóa ngoại RESTRICT không chặn cascade.
- **Đưa tác vụ bên ngoài vào transaction:** gọi xóa vector **trong** transaction; Chroma lỗi thì database rollback hết. File chỉ xóa sau khi commit.
- **Rào an toàn của test:** `tests/CreatesApplication.php` luôn ép SQLite để PHPUnit không xóa DB demo. Muốn chạy MySQL phải bật `FLTS_TEST_DB=mysql` (qua `phpunit.mysql.xml`) **và** dùng database tên `*_test`. CI có job `backend-mysql`.
- **Khác biệt nhỏ của MySQL:** cột JSON trả lại key theo thứ tự riêng, nên test so sánh JSON dùng `assertEquals` thay vì `assertSame`.

**File chính:** `backend/app/Http/Controllers/CourseController.php` (`destroy`), `backend/tests/CreatesApplication.php`, `backend/phpunit.mysql.xml`, `.github/workflows/ci.yml`.

**Câu hỏi kiểm tra:**
1. Vì sao gọi xóa vector bên trong transaction lại an toàn hơn gọi trước transaction?
2. Điều kiện nào phải đúng thì PHPUnit mới chạy trên MySQL, và vì sao phải chặt như vậy?

### K-12 · 11/11/2026 · PR #50, #51 · Sửa `AppModal` và kiểm thử cách ly lớp học phần (Epic C4)

**Chuyện gì xảy ra.**
- PR #50 sửa `AppModal`: nhận `v-model` là bản ghi (không chỉ Boolean), có thêm `hideConfirm`, `cancelLabel`.
- PR #51 thêm bộ kiểm thử chứng minh các lớp tách biệt nhau, kèm file bằng chứng E2E.

**Khái niệm cần dạy.**
- **Ma trận cách ly:** 5 vai trò × 12 thao tác = 60 ô, mỗi ô một test (PHPUnit data provider). Mỗi ô ghi mã HTTP kỳ vọng: 403 khi vai trò không được dùng route, 404 khi sinh viên chạm học liệu lớp khác.
- **Kiểm thử ràng buộc ở tầng database:** ghi thẳng vào DB, bỏ qua controller, để chứng minh luật "một sinh viên một lớp" do database giữ chứ không chỉ do code.
- **E2E có dọn dữ liệu:** dữ liệu kiểm thử mang tiền tố `E2E-C4`, đếm số bản ghi trước và sau để chứng minh không để lại rác.
- **Bài học SQLite và MySQL:** test chạy SQLite nhưng production chạy MySQL. Hai hệ thống xử lý cascade khóa ngoại khác nhau, nên C4 tìm ra một lỗi mà toàn bộ test SQLite không bắt được (xem §5).

**File chính:** `backend/tests/Feature/ClassIsolationMatrixTest.php`, `ClassSectionConstraintsTest.php`, `sample_document/CLASS_SECTIONS_E2E_EVIDENCE.md`, `frontend/src/components/AppModal.vue`.

**Câu hỏi kiểm tra:**
1. Vì sao cùng một lệnh xóa khóa học lại chạy được trên SQLite nhưng lỗi trên MySQL?
2. Dữ liệu E2E được dọn thế nào, và làm sao biết đã dọn sạch?

### K-11 · 11/11/2026 · PR #49 · Giao diện lớp học phần (Epic C3)

**Chuyện gì xảy ra.** Backend lớp học phần (C1, C2) đã xong; C3 đưa lên giao diện cho giảng viên và sinh viên.

**Khái niệm cần dạy.**
- **Composable `useClassSections`:** một hàm Vue dùng chung để tải danh sách lớp và giữ "lớp đang chọn". Lựa chọn được nhớ **theo từng khóa** trong `localStorage` (khóa `flts.classSection.<courseId>`), nên trang khóa học, thư viện học liệu và analytics cùng hiển thị một lớp.
- **Vì sao bọc try/catch quanh `localStorage`:** ở chế độ riêng tư hoặc khi trình duyệt chặn dữ liệu trang, truy cập có thể ném lỗi. Khi đó trang vẫn chạy, chỉ là không nhớ lựa chọn.
- **Nơi lớp xuất hiện trên giao diện:** thanh "Lớp đang chọn" và tab "Lớp học phần" ở trang khóa học; "Tạo Quiz mới cho {lớp}" ở thư viện học liệu; bảng "So sánh các lớp" ở analytics; "Mã tham gia lớp" và tên lớp ở phía sinh viên; tên lớp ở Task Center.
- **Không sửa backend:** giao diện chỉ dùng các API đã có từ C1, C2.

**File chính:** `frontend/src/composables/useClassSections.js`, `services/classSectionService.js`, `components/ClassSectionPicker.vue`, `components/ClassSectionManager.vue`, `views/CourseDetailView.vue`, `LearningObjectsView.vue`, `CourseAnalyticsView.vue`, `StudentDashboardView.vue`.

**Điều cũ bị lỗi thời.** "Mã ghi danh khóa học" trên giao diện: giờ là mã tham gia của từng lớp.

**Câu hỏi kiểm tra:**
1. Vì sao lựa chọn lớp được lưu theo từng khóa mà không lưu một giá trị chung?
2. Giảng viên mở analytics với "Tất cả lớp" thì số liệu khác gì so với khi chọn một lớp?

### K-10 · 11/11/2026 · PR #48 · Học liệu, phân quyền và analytics theo lớp (Epic C2)

**Chuyện gì xảy ra.** Sau C1, lớp đã có trong dữ liệu nhưng học liệu vẫn dùng chung cả khóa. C2 làm cho mỗi lớp có bộ học liệu riêng, sinh viên chỉ học được học liệu của lớp mình, và analytics không trộn số liệu giữa các lớp.

**Khái niệm cần dạy.**
- **Một nơi quyết định phạm vi:** `app/Services/ClassSectionScope.php`. Mọi controller phía sinh viên gọi `ensureStudentCanReach`: không thuộc khóa thì 403, học liệu thuộc lớp khác thì **404**.
- **Vì sao trả 404 thay vì 403:** 403 tiết lộ rằng học liệu có tồn tại nhưng thuộc lớp khác; 404 trả lời như thể không có.
- **Chọn lớp khi tạo học liệu:** khóa chỉ có một lớp thì không cần gửi `class_section_id`, nên giao diện cũ không gãy. Khóa có từ hai lớp thì bắt buộc gửi, thiếu thì 422.
- **Mẫu số đúng trong analytics:** tỷ lệ hoàn thành của một quiz chia cho số sinh viên **của lớp sở hữu quiz**, không phải cả khóa. Endpoint mới `learning-analytics/class-sections` so sánh các lớp cạnh nhau.
- **Bẫy của Laravel đã gặp:** `->when()` trên quan hệ belongsToMany được chuyển xuống query builder thường, nên `wherePivot` bên trong biến thành `where pivot = ...` và luôn trả rỗng. Phải dùng `if` thường.
- **Phần cố ý giữ ở mức khóa:** tài liệu, xử lý tài liệu, source preview, TopicGuard.

**File chính:** `backend/app/Services/ClassSectionScope.php`, `LearningObjectController.php`, `QuizAttemptController.php`, `FlashcardStudyController.php`, `LearningEventController.php`, `StudentProgressController.php`, `LearningAnalyticsController.php`, `LecturerQuizResultController.php`, `BackgroundTaskController.php`, test `ClassScopedLearningApiTest.php`.

**Điều cũ bị lỗi thời.** "Sinh viên trong khóa thấy mọi học liệu đã publish": giờ chỉ thấy học liệu của lớp mình.

**Câu hỏi kiểm tra:**
1. Sinh viên lớp A mở link quiz của lớp B nhận mã HTTP nào? Vì sao không phải 403?
2. Khi nào giảng viên bắt buộc phải gửi `class_section_id` lúc tạo học liệu?
3. Vì sao tỷ lệ hoàn thành của một quiz không chia cho tổng số sinh viên của khóa?

### K-09 · 11/11/2026 · PR #47 · Lớp học phần: nền dữ liệu và API (Epic C1)

**Chuyện gì xảy ra.** Sau Midterm, thầy góp ý rằng một học phần có nhiều lớp. Hệ thống thêm một tầng **lớp học phần** (`class_sections`) giữa khóa học và sinh viên.

**Khái niệm cần dạy.**
- **Ba quyết định của Epic:** một sinh viên chỉ thuộc một lớp trong một khóa; mỗi lớp do giảng viên chủ khóa quản lý; mỗi lớp có bộ học liệu riêng. Tài liệu, chunk và vector **vẫn dùng chung ở mức khóa**, nên không phải embed lại.
- **Backfill trong migration:** migration tự tạo "Lớp 1" (mã `L01`) cho mỗi khóa đang có, chuyển mã tham gia cũ sang lớp này, rồi gán mọi enrollment, học liệu và event vào lớp. Sinh viên đang giữ mã cũ vẫn tham gia được.
- **Lớp chính:** lớp có id nhỏ nhất của khóa. Endpoint cũ ở mức khóa thao tác trên lớp chính, nên frontend cũ không gãy.
- **Pivot model `CourseEnrollment`:** nhờ khai báo `->using(CourseEnrollment::class)`, lệnh `attach()` đi qua model này và hook `creating` tự điền lớp chính khi code không chỉ định lớp.
- **Ràng buộc bằng database:** unique (`course_id`, `student_id`) có sẵn tự đảm bảo "một sinh viên một lớp mỗi khóa". Khóa ngoại `restrictOnDelete` chặn xóa lớp còn sinh viên hoặc học liệu.
- **An toàn dữ liệu thật:** trước khi rebuild, dump MySQL, chạy thử migration trên MySQL tạm và so số bản ghi trước/sau (4 khóa, 5 enrollment, 8 học liệu, 32 event, sau migration có 4 lớp).

**File chính:** `backend/database/migrations/2026_11_11_000033_create_class_sections.php`, `backend/app/Models/ClassSection.php`, `CourseEnrollment.php`, `Course.php` (`primarySection`, `sectionOf`), `backend/app/Http/Controllers/ClassSectionController.php`, `CourseController.php` (`join`), test `ClassSectionFoundationTest.php`, `ClassSectionApiTest.php`.

**Điều cũ bị lỗi thời.** "Mã tham gia thuộc khóa học": giờ mã thuộc lớp, cột `courses.enrollment_code` chỉ còn là bản sao của lớp chính. Response cho sinh viên không còn `course.enrollment_code`.

**Câu hỏi kiểm tra:**
1. Vì sao tài liệu và vector không bị tách theo lớp?
2. Sinh viên đang ở "Lớp 1" nhập mã của "Lớp 2" cùng khóa thì nhận kết quả gì? Ràng buộc nào bảo đảm điều đó?
3. Vì sao migration phải tạo "Lớp 1" cho các khóa cũ thay vì để trống?

### K-08 · 11/11/2026 · PR #46 · Dọn nợ kỹ thuật (Session S5)

**Chuyện gì xảy ra.** Một loạt lỗi nhỏ tích tụ từ các sprint trước được dọn trong một PR.

**Khái niệm cần dạy.**
- **Nhãn phải phản ánh sự thật:** mỗi lần xử lý tài liệu lưu `pipeline_config.chunking`. Trước đây Laravel ghi cứng `paragraph-window-v1`, một chiến lược đã bỏ từ lâu. Giờ run bắt đầu với `pending`, và job ghi lại đúng các `chunking_strategy` mà ai-service trả về (ví dụ `hierarchical-child-v1`).
- **Không phải exception nào cũng là `RuntimeException`:** khi ai-service tắt, Laravel ném `ConnectionException`. Lớp này không kế thừa `RuntimeException`, nên `catch (\RuntimeException)` bỏ sót và người dùng nhận lỗi 500. Source-preview giờ bắt cả hai và trả 503 kèm thông báo tiếng Việt.
- **CI chạy pytest:** GitHub Actions dựng ChromaDB làm "service container" cho một test tích hợp. Mọi lời gọi Gemini trong test đều được mock, nên CI không cần khóa API.
- **File sinh ra khi chạy không nên commit:** `backend/.phpunit.result.cache` được gỡ khỏi Git và đưa vào `.gitignore`.

**File chính:** `backend/app/Http/Controllers/DocumentProcessingController.php`, `backend/app/Jobs/ProcessTeachingDocument.php`, `backend/app/Http/Controllers/LearningObjectSourcePreviewController.php`, `.github/workflows/ci.yml`, `backend/database/seeders/DatabaseSeeder.php`.

**Điều cũ bị lỗi thời.** "CI chưa chạy pytest." Nhãn `paragraph-window-v1` trong `pipeline_config` của các run **cũ** vẫn còn trong DB, vì không sửa dữ liệu cũ.

**Câu hỏi kiểm tra:**
1. Vì sao `catch (\RuntimeException)` không bắt được lỗi khi ai-service tắt?
2. Job pytest trong CI cần những gì để chạy, và vì sao không cần `GEMINI_API_KEY`?

### K-07 · 11/11/2026 · PR #45 · Rate limit và bảo mật nhập liệu (Session S2)

**Chuyện gì xảy ra.** Trước PR này, API không giới hạn số request. Một người có thể đoán mật khẩu liên tục, hoặc bấm tạo học liệu liên tục và đốt tiền Gemini (gói trả phí). Chủ đề giảng viên gõ được chèn thẳng vào prompt, nên có thể chứa câu lệnh kiểu "bỏ qua mọi quy tắc".

**Khái niệm cần dạy.**
- **Rate limit (throttle):** đếm số request theo một khóa (email, IP, hoặc id người dùng) trong một khoảng thời gian, vượt ngưỡng thì trả **429 Too Many Requests**. Laravel định nghĩa limiter có tên bằng `RateLimiter::for(...)` và gắn vào route bằng middleware `throttle:<tên>`.
- **Ngưỡng đã chọn:** đăng nhập 5/phút theo email + IP; đăng ký 20/giờ theo IP; xin link đặt lại mật khẩu 3/phút theo email; tạo, regenerate, retry học liệu dùng chung 6/phút và 60/giờ cho mỗi giảng viên; source-preview 20/phút. Ngưỡng theo IP để rộng vì cả lớp có thể dùng chung một IP.
- **Thứ tự middleware:** Laravel tự xếp `ThrottleRequests` lên trước các middleware không có trong danh sách ưu tiên. Lúc đầu throttle chạy trước bước xác thực token, nên không biết ai đang gọi và mọi giảng viên dùng chung một khóa IP. Đã sửa bằng `prependToPriorityList` để `AuthenticateToken` chạy trước.
- **Kiểm tra dữ liệu vào:** metadata của learning event tối đa 20 key, 3 cấp, 2048 byte; tham số `q` khi tìm sinh viên là chuỗi tối đa 100 ký tự; mật khẩu mới `Password::min(8)->letters()->numbers()`.
- **Prompt injection:** dữ liệu người dùng bị model hiểu nhầm thành lệnh. Cách giảm: đặt topic trong khối `<requested_topic>` dưới dạng chuỗi JSON (escape `<` `>`) và dặn model coi đó là dữ liệu.

**File chính:** `backend/bootstrap/app.php`, `backend/routes/api.php`, `backend/app/Http/Controllers/LearningEventController.php`, `AuthController.php`, `CourseController.php`, `ai-service/app/schemas/common.py` (`topic_data_block`), `ai-service/app/generators/*.py`, test `backend/tests/Feature/RateLimitInputHardeningApiTest.php`, `ai-service/tests/test_topic_prompt_isolation.py`.

**Điều cũ bị lỗi thời.** "Hệ thống chưa có rate limit." Mật khẩu chỉ cần 8 ký tự. Gọi không kèm token tới tài nguyên không tồn tại giờ nhận 401 thay vì 404.

**Câu hỏi kiểm tra:**
1. Vì sao rate limit tạo học liệu đếm theo id giảng viên mà không đếm theo IP?
2. Nếu bỏ dòng `prependToPriorityList`, điều gì sẽ xảy ra khi hai giảng viên cùng tạo học liệu?
3. Tài khoản demo có mật khẩu `DemoPass123!` có bị chặn đăng nhập bởi chính sách mật khẩu mới không? Vì sao?

### K-06 · 11/11/2026 · PR #43 · Tóm tắt mục không còn làm hỏng cả tài liệu

**Chuyện gì xảy ra.** Upload lại Toán rời rạc thì hệ thống báo "xử lý thất bại". Mục `section-0034` chỉ có 4 đoạn con (Source 1–4), nhưng Gemini trích dẫn một Source có số lớn hơn 4, tức là một nguồn không tồn tại. Cơ chế chống trích dẫn bịa cho sửa một lần; sửa vẫn sai thì báo lỗi `UNGROUNDABLE_CITATION`, và lỗi của **một mục** làm hủy **cả tài liệu**. Laravel hiện thông báo "AI output failed grounded quality validation".

**Cách sửa.** Kiểm tra trích dẫn nghiêm ngặt và cho sửa một lần như trước. Nếu vẫn sai, hệ thống gọi lại Gemini với một luật trích dẫn ghi rõ ("chỉ dùng số 1..N") rồi **bỏ mọi số ngoài khoảng**. Hệ thống **không tự đoán lại** số đúng, vì đoán là tạo dẫn chứng giả. Ý chính không còn trích dẫn hợp lệ vẫn được lưu nhưng **không được dùng làm bằng chứng**. Học liệu (Quiz, Flashcard, Slide, Mindmap) vẫn giữ kiểm tra nghiêm ngặt.

**Khái niệm cần dạy:** grounding (neo nội dung vào nguồn), trích dẫn ngoài phạm vi, vì sao "bỏ" an toàn hơn "đoán", tính không tất định của mô hình ngôn ngữ (cùng câu hỏi có thể ra kết quả khác nhau).

**File:** `ai-service/app/services/summaries.py` (hàm `build_section_summaries`, `summary_instruction_with_citation_rule`), `ai-service/app/services/grounding.py`.

**Còn rủi ro:** Gemini quá tải (503) hoặc giới hạn tần suất (429), JSON sai khuôn, quá thời gian 600 giây. Các lỗi này vẫn làm tài liệu thất bại, nhưng bấm "Thử lại" là chạy tiếp, vì phần đã embed và các tóm tắt đã xong được giữ lại.

**Kiểm chứng thật:** Toán rời rạc có 115 mục, 97 tóm tắt, 228 ý chính đều có trích dẫn hợp lệ, 59 lượt gọi Gemini. `section-0034` lặp lại lỗi trích dẫn sai và đã được xử lý đúng.

**Câu hỏi kiểm tra:**
1. Vì sao tóm tắt mục được "khoan dung" hơn Quiz khi gặp trích dẫn sai?
2. Tại sao hệ thống không đổi số 7 thành số 4 cho hợp lệ?
3. Nếu Gemini trả 503 giữa lúc tóm tắt thì điều gì xảy ra, và bấm "Thử lại" có tốn lại tiền embed không?

### K-05 · 11/11/2026 · PR #42 · Đồng bộ tài liệu Markdown

**Thay đổi:**
- Viết lại `README.md`.
- `SESSION_HANDOVER.md` thêm Phiên 09–11 và snapshot mới.
- `PROJECT_CONTEXT.md` thêm mục 54 (hierarchical chunking).
- `docs/CODEBASE_GUIDE_VI.md` cập nhật mục 6.4 và các mục liên quan.
- Gỡ 15 file trong `docs/` (người học đã chủ động xóa). Các file đó là snapshot theo sprint, đã lỗi thời.

**Dạy:** khi người học hỏi "tài liệu X ở đâu", trả lời theo bảng §3. File cũ vẫn xem được bằng `git log -- docs/<tên file>`.

### K-04 · 11/11/2026 · PR #41 · Sửa heading nhiễu và dọn dữ liệu RAG

**Thay đổi trong phần suy luận mục lục** (`ai-service/rag_pipeline.py`):
- Nhãn biểu đồ, dòng bìa sách và câu văn bắt đầu bằng số La Mã **không còn bị coi là tiêu đề**.
- Tiêu đề trong trang MỤC LỤC được khớp với tiêu đề trong thân sách mà bỏ qua khoảng trắng (`_title_key`).
- Tiêu đề chung lặp lại như "BÀI TẬP" chỉ tạo mục mới khi nằm ở **chương khác**. Trước đây "INPUT OUT PUT" bị tách thành 13 mục.
- Khi cắt đoạn, hệ thống **phát lại thứ tự gặp heading** (`inferred_heading_events`) thay vì đoán theo số trang.
- Bỏ phần trước chương 1 (bìa, lời nói đầu) và các dòng mục lục có dấu chấm dẫn ("……… 12").
- `label_bookmark_chapters` khôi phục nhãn "CHƯƠNG I" cho bookmark bị mất chữ "Chương".

**Dọn dữ liệu (bước 7 của H1):**
- Đã xóa 13 học liệu, 3 giáo trình (doc 12, 15, 16), 656 vector và 143 dòng cache.
- Giữ nguyên 5 tài khoản, 4 khóa học, 5 enrollment và lịch sử học tập.
- Có backup trước khi xóa.

**Câu hỏi kiểm tra:**
1. Vì sao "BÀI TẬP" xuất hiện ở mỗi chương lại gây rắc rối cho việc dựng mục lục?
2. Vì sao phải xóa dữ liệu cũ thay vì giữ song song?

### K-03 · 10–11/11/2026 · PR #40 · Hierarchical chunking (Session H1), trọng tâm cần dạy kỹ

**Ý tưởng bằng ẩn dụ thư viện:**
- **Đoạn con** giống từng trang ghi chú nhỏ. Đủ ngắn để tìm chính xác, nhưng mỗi trang luôn biết mình thuộc mục nào.
- **Mục cha** giống một chương sách. Tìm thấy trang ghi chú khớp nhất thì lấy luôn các trang liền kề trong cùng chương, để Gemini có đủ ngữ cảnh.
- **Tóm tắt mục** giống lời giới thiệu đầu chương. Dùng để tìm theo ý lớn và để dựng dàn ý cho cả cuốn sách.

**Ba tầng và nơi lưu:**

```
Tầng 3  TÓM TẮT MỤC   MySQL: document_sections.summary, summary_key_points
                      Chroma: 1 vector, node_type = section_summary
          │
Tầng 2  MỤC CHA       MySQL: document_sections (tiêu đề, cấp, parent_id, số từ)
          │             KHÔNG có cột chứa văn bản của mục
Tầng 1  ĐOẠN CON      MySQL: document_chunks.content (văn bản gốc thật, ~180 từ)
                      Chroma: 1 vector/đoạn, node_type = child
```

**Những điểm người học hay hiểu nhầm (đã từng hỏi):**
- *"MySQL lưu toàn văn tài liệu ở đâu?"* Không có cột nào lưu toàn văn. File PDF gốc nằm trong Docker volume `flts_document_storage`, đường dẫn ở `teaching_documents.stored_path`. Toàn văn sau khi cắt chính là tất cả dòng `document_chunks` của run mới nhất, xếp theo `chunk_index`. Giữa hai đoạn liền nhau có khoảng 30 từ lặp lại.
- *"`content` có phải nội dung bị băm không?"* Không. `content` là văn bản **cắt** nguyên từ PDF, đọc được bình thường, mở đầu bằng nhãn `Section: Chương > Mục` do hệ thống thêm. Cột `content_hash` mới là mã băm SHA-256, dùng để nhận ra đoạn trùng.
- *"Văn bản của mục cha nằm ở đâu?"* Không lưu riêng. Văn bản mục cha là tất cả đoạn con có `document_section_id` trỏ tới mục đó. Khung ngữ cảnh gửi Gemini được ghép **lúc tạo học liệu**, vì nó phụ thuộc vào đoạn nào khớp chủ đề.
- *"Sao có mục không có đoạn con nào?"* Có hai trường hợp:
  - Mục chỉ là tiêu đề chương, có 0 từ riêng.
  - Mục quá ngắn (dưới 80 từ) nên được gộp vào mục cha để tránh đoạn vụn. Ví dụ "1.1.2. Mệnh đề" có 72 từ nên được gộp vào "1.1. LOGIC MỆNH ĐỀ".
- Mỗi lần xử lý lại sinh một **run** mới. Muốn xem dữ liệu mới nhất thì lọc theo `teaching_documents.latest_processing_run_id`.

**Chấm chất lượng bookmark PDF:**
- Bỏ các bookmark rác: liên kết trích dẫn, bookmark giống câu văn, bookmark sai thứ tự trang.
- Bỏ **toàn bộ** cây bookmark khi gặp một trong các trường hợp:
  - Quá thưa: trung bình hơn 12 trang mới có một mục.
  - Hơn 50% tiêu đề giống câu văn.
  - Phủ dưới 60% tài liệu.
  - Hơn 20% bookmark trỏ hỏng.
- Bỏ toàn bộ thì hệ thống chuyển sang suy luận heading từ văn bản. Kết quả chấm ghi ở `document_processing_runs.pipeline_config.document_structure.bookmark_quality`.

**Luồng ingestion mới:**
1. Rút văn bản.
2. Dựng mục lục: bookmark đã chấm chất lượng, hoặc suy luận heading.
3. Cắt đoạn con theo mục.
4. Embed đoạn con.
5. Tóm tắt mục **từ dưới lên**: mục lá tóm tắt từ văn bản; mục cha tóm tắt từ tóm tắt của mục con cộng phần mở đầu riêng. Kết quả lưu cache trong `ai_cache`.
6. Embed các tóm tắt.
7. Ghi vào collection staging, đủ 100% mới chuyển sang active (cơ chế checkpoint cũ vẫn giữ).
8. Laravel lưu vào MySQL.

Thống kê mỗi lần chạy (số mục, số tóm tắt, lượt gọi và token Gemini) nằm ở `pipeline_config.hierarchical_chunking`.

**Trên giao diện:** "Kiểm tra nguồn" hiện thêm dòng "Mục: …" cho mỗi trích đoạn (`frontend/src/views/LearningObjectsView.vue`). Phần còn lại chạy ở backend.

**Số đo thật khi dựng mục lục:**
- Triết học: 61 bookmark còn lại 42 mục, 977 đoạn con.
- Kinh tế vi mô: 42 mục, 265 đoạn con.
- Toán rời rạc: 115 mục, khoảng 258 đoạn con.

**File chính:**

| File | Vai trò |
|---|---|
| `ai-service/rag_pipeline.py` | `hierarchical_chunk_text`, `clean_pdf_bookmarks`, `infer_document_outline` |
| `ai-service/app/services/summaries.py` | Tóm tắt mục (file mới) |
| `ai-service/app/schemas/summary.py` | Schema JSON tóm tắt |
| `ai-service/app/services/ingestion.py` | Điều phối ingestion |
| `ai-service/app/services/retrieval.py` | `section_window`, `hierarchical_search_result` |
| `ai-service/app/generators/document_outline.py` | `summary_tree_outline` |
| `ai-service/app/config.py` | `CHILD_*`, `SECTION_MIN_WORDS`, `PARENT_CONTEXT_*`, `SUMMARY_CONCURRENCY` |
| `backend/database/migrations/2026_11_11_000032_add_hierarchical_chunking_columns.php` | Migration thêm cột |
| `backend/app/Jobs/ProcessTeachingDocument.php` | Lưu dữ liệu vào MySQL |

**Truy vấn mẫu cho Navicat** (MySQL `127.0.0.1:3306`, database `flts`):

```sql
-- Đoạn con kèm mục sở hữu (đổi d.id)
SELECT c.chunk_index, c.page_start, s.title AS muc, c.content
FROM document_chunks c
JOIN teaching_documents d ON d.latest_processing_run_id = c.document_processing_run_id
LEFT JOIN document_sections s ON s.id = c.document_section_id
WHERE d.id = 17 ORDER BY c.chunk_index;

-- Cây mục kèm tóm tắt
SELECT s.order_index, s.level, s.title, s.content_word_count, s.summary, s.summary_key_points
FROM document_sections s
JOIN teaching_documents d ON d.latest_processing_run_id = s.document_processing_run_id
WHERE d.id = 17 ORDER BY s.order_index;
```

**Vì sao làm H1 (ý trả lời hội đồng):**
- Chunk 420 từ vừa quá to để tìm chính xác, vừa quá nhỏ để có đủ ngữ cảnh.
- Tách thành "nhỏ để tìm, lớn để đọc" giải quyết cả hai.
- Tóm tắt mục giúp tạo học liệu toàn tài liệu rẻ hơn map-reduce, vì tóm tắt được tạo một lần lúc ingest và cache lại, thay vì tạo lại mỗi lần sinh học liệu.

**Câu hỏi kiểm tra:**
1. Vẽ 3 tầng và nói mỗi tầng lưu ở MySQL hay Chroma.
2. Vì sao không lưu sẵn văn bản của mục cha?
3. Đoạn con có được nằm vắt qua 2 mục không? Vì sao?
4. Khi nào bookmark PDF bị bỏ toàn bộ?
5. Dàn ý toàn tài liệu lấy từ đâu, và khi nào quay về map-reduce?

### K-02 · 10/11/2026 · PR #36, #37, #39 · Gemini trả phí, sửa lỗi lưu tiêu đề và nhận diện heading

**Thay đổi:**
- Gemini lên **Tier 1 trả phí**, nên không còn giới hạn 100 lượt embed/phút của gói miễn phí.
- Tiêu đề quá dài từng làm MySQL báo `Data too long`. Laravel nay cắt bớt tiêu đề trước khi lưu (`ProcessTeachingDocument`).
- Bộ nhận diện heading không còn coi các dòng sau là tiêu đề:
  - câu văn, công thức;
  - dòng bảng chân trị;
  - chân trang lặp lại;
  - các chữ "phần trăm", "chương trình".

**Ví dụ số đo:** số mục suy luận của Toán rời rạc giảm từ 525 xuống 127 (4 chương thật). Mindmap toàn tài liệu không còn bị từ chối vì nhánh gốc rác.

### K-01 · 09/11/2026 · PR #38 · TopicGuard: chặn chủ đề không có trong tài liệu (Session S1)

**Vấn đề cũ:** giảng viên gõ chủ đề "Công thức nấu ăn" cho giáo trình Triết học vẫn tạo được Quiz. Gemini bịa nội dung cho đủ số câu.

**Ba lớp chặn:**
1. **Ngưỡng cosine** (`TOPIC_MIN_SIMILARITY = 0.48`, "phù hợp cao" từ 0.60) cộng **Gemini phán xét** `none | partial | full` kèm lý do tiếng Việt.
2. **Schema học liệu** có trường `topic_supported`, để Gemini được phép từ chối.
3. **Laravel** kiểm tra lại khi Tạo, Regenerate và Thử lại. Chủ đề lạc đề bị trả 422 `TOPIC_NOT_IN_SOURCE`.

**Kết quả hiệu chỉnh 09/11:** chặn 21/21 chủ đề lạc đề và không chặn nhầm chủ đề đúng nào. Lưu ý: đo trên **dữ liệu chunking cũ**. Xem §5 về việc hiệu chỉnh lại.

**File:**
- `ai-service/app/services/topic_guard.py`
- `backend/app/Services/TopicGuard.php`
- `ai-service/evaluation/calibrate_topic_guard.py`
- `ai-service/evaluation/topic_guard_set.json`

**Câu hỏi kiểm tra:**
1. Vì sao ngưỡng cosine thôi chưa đủ, mà phải thêm Gemini phán xét?
2. Chủ đề được đánh "một phần" thì có tạo học liệu được không?

---

## 5. Việc đang dở hoặc chưa quyết (không dạy như đã xong)

| Việc | Trạng thái |
|---|---|
| Kế hoạch còn lại | 📋 S3a (phần còn lại ở dòng dưới) → ablation → S3b (token và chi phí) → S6 (tài liệu). **S4 (xếp hạng lại) dời sang Capstone 2** |
| S3a: phần còn lại | 📋 Bài 2 (chấm học liệu) **đã xong** (K-39). Còn: KT-15 và 10 câu lạc đề Kinh tế vi mô; quyết định lọc dòng "Downloaded by…" trong Kinh tế vi mô |
| Ablation (so sánh bật/tắt từng thành phần) | 📋 Proposal hứa ít nhất 2 baseline và một ablation. Mới có 1 baseline (chunking phẳng, 04/12). Chưa làm ablation |
| B1: mô tả mức Bloom trong prompt sinh học liệu | 📋 Chưa làm |
| Lỗi Quiz 102 câu Q10 (2 đáp án đúng) | ❓ Phát hiện khi chấm S3a (K-39). Chưa sửa học liệu, chưa thêm kiểm tra tự động cho lỗi kiểu này |
| Tài khoản cũ `lecturer@flts.test`, `student@flts.test` trên máy dev | ❓ Chưa quyết giữ, khóa hay xóa. Khóa 5, 8, 9 của `lecturer@flts.test` chứa 3 giáo trình mà bộ đo tìm kiếm dùng (K-37) |
| Hiệu chỉnh lại TopicGuard trên dữ liệu phân cấp (bước 5 của H1) | 📋 Đã đủ 3 giáo trình nhưng chưa làm. Ngưỡng 0.48 / 0.60 vẫn là số đo trên dữ liệu cũ |
| Lỗi mục lục còn lại | ❓ Là nguyên nhân chính khiến Mindmap chỉ đạt 1,5/5 độ phủ (K-39). Toán rời rạc: dòng liệt kê "7. Mệnh đề phức hợp" vẫn bị nhận làm tiêu đề mục; bảng chân trị bị dàn thành chuỗi số. Kinh tế vi mô (không có bookmark) chỉ nhận ra 1–2 mục ở chương 2–5 |
| Xử lý lần đầu tài liệu lớn vượt 600 giây | ⏳ Triết học (243 trang, 62 mục) bị ngắt ở lần đầu, thử lại thì xong nhờ cache. UX2 đã nâng lên 1200 giây (PR #56); chia job theo cụm trang vẫn chưa làm |
| OCR: CER/WER chính thức và thử file scan thật | 📋 Cần khoảng 10 trang scan kèm bản gõ tay; script `evaluation/ocr_accuracy.py` đã có. Chưa thử một file scan thật qua giao diện |
| Giới hạn chữ trong slide | ❓ Chữ hoa trộn hai font ("BOÁN"), chữ dính lẫn tiếng Anh/số, tiêu đề mindmap mất dấu. Xem K-23 |

---

## 6. Quy tắc cho Claude Code khi cập nhật file này

Sau mỗi PR được merge, hoặc khi người học xác nhận đã merge:
1. Thêm một mục `K-xx` ở **đầu** §4. Mục có: ngày, số PR, chuyện gì xảy ra (ngôn ngữ đời thường), khái niệm cần dạy, file chính, điều cũ bị lỗi thời, câu hỏi kiểm tra. Chỉ ghi số liệu đã chạy thật.
2. Sửa §3 nếu có con số hoặc mô tả mới thay thế cái cũ.
3. Dời §2 sang commit merge mới nhất.
4. Cập nhật §5: chuyển việc đã xong ra khỏi bảng, thêm việc mới.
5. Khi người học hỏi Claude Code một câu cho thấy họ hiểu nhầm, thêm câu đó vào phần "Những điểm người học hay hiểu nhầm" của mục liên quan.
6. Không ghi API key, mật khẩu thật hay token vào file này.
