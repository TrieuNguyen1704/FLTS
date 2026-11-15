# 02. Yêu cầu nghiệp vụ

> Repo **không có SRS**. FR dưới đây tổng hợp từ User Story v1.1 (đối chiếu qua `PROJECT_CONTEXT.md` §12–13). NFR tổng hợp từ Proposal §8, §12. Trạng thái dựa trên đọc code, không phải nghiệm thu.

## 1. Yêu cầu chức năng

| PB / US | Chức năng | Nhãn | Bằng chứng chính | Ghi chú đối chiếu AC |
|---|---|---|---|---|
| PB01–03 / US-01–03 | Repo, môi trường, quy chuẩn | `IMPLEMENTED` | Compose, `DEVELOPMENT.md` | Quyền truy cập và review thực tế: `UNKNOWN` |
| PB04 / US-04 | CI, test | `IMPLEMENTED` | `ci.yml`, `tests/` | CI không chạy Pytest |
| PB05 / US-05 | Đăng ký | `IMPLEMENTED` | `AuthController@register` | Actor ghi cả Administrator; code chỉ cho lecturer, student |
| PB06 / US-06 | Đăng nhập, đăng xuất | `IMPLEMENTED` | `@login`, `@logout` | |
| PB07 / US-07 | Khôi phục mật khẩu | `IMPLEMENTED` | `@requestPasswordReset`, `@resetPassword` | Đủ 4 AC theo code |
| PB08 / US-08 | RBAC | `IMPLEMENTED` | `EnsureRole`, `ensureOwner` | |
| PB09 / US-09 | Quản lý tài khoản | `IMPLEMENTED` | `AdminUserController` | Có thêm audit log |
| PB10–11 / US-10–11 | Khóa học, quyền truy cập | `IMPLEMENTED` | `CourseController` | |
| PB12–14 / US-12–14 | Tải lên, trạng thái, quản lý tài liệu | `IMPLEMENTED` | `DocumentController`, `DocumentProcessingController` | |
| PB15 / US-30 | Trích xuất PDF | `IMPLEMENTED` | `_extract_pdf` | PDF scan báo lỗi |
| PB16 / US-31 | Trích xuất DOC, DOCX | `IMPLEMENTED` | `_extract_docx`, `_extract_doc` | DOC thật: `UNKNOWN`, tài liệu ghi chưa có fixture |
| PB17 / US-32 | Làm sạch | `IMPLEMENTED` | `clean_text` | **Có lỗi với tiếng Việt viết hoa (R29)**, ảnh hưởng AC "Meaningful content is retained" |
| PB18 / US-33 | Chunking | `IMPLEMENTED` | `chunk_text` | AC "Chunk configuration is stored" chưa đạt đầy đủ (R9) |
| PB19–20 / US-34–35 | Embedding, lưu vector | `IMPLEMENTED` | `gemini.embed`, `ingestion` | |
| PB21 / US-36 | Truy xuất tương đồng | `IMPLEMENTED` | `search_collection` | |
| PB22 / US-37 | Re-ranking, tối ưu context | **Một phần** | Đa dạng section, mở rộng lân cận | Không có re-ranker; không có so sánh với truy xuất cơ bản |
| PB23 / US-38 | Pipeline RAG | `IMPLEMENTED` | `grounding.py`, `evidence.py` | |
| PB24–27 / US-15–18 | Sinh 4 loại học liệu | `IMPLEMENTED` | `generators/*`, `Generate*LearningObject` | |
| PB28 / US-19 | Kiểm định đầu ra | `IMPLEMENTED` | Pydantic, kiểm tra ở `@publish` | |
| PB29 / US-20 | Tham số sinh | `IMPLEMENTED` | Validation trong controller | |
| PB30–31 / US-21–22 | Xem trước, sửa | `IMPLEMENTED` | 4 editor, `@update` | |
| PB32 / US-23 | Tạo lại | `IMPLEMENTED` | `@regenerate` | Có R7, R30 |
| PB33 / US-24 | Duyệt, xuất bản | `IMPLEMENTED` | `@publish` | Không có bước approve riêng, publish gộp cả hai |
| PB34 / US-25 | Version, trạng thái | **Một phần** | `learning_object_versions` | Enum không có `approved` |
| PB35 / US-27 | Không gian sinh viên | `IMPLEMENTED` | `StudentCourseView` | AC "chỉ bản published": nội dung đạt, metadata có R6 |
| PB36 / US-28 | Làm Quiz | `IMPLEMENTED` | `QuizAttemptController` | |
| PB37 / US-29 | Flashcard, Mindmap, Slide | `IMPLEMENTED` | Các view Student | |
| PB38 / US-39 | Sự kiện học tập | `IMPLEMENTED` | `LearningEventRecorder` | Thiếu event với bài tự chốt (R32) |
| PB39 / US-26 | Analytics cơ bản | `IMPLEMENTED` | `LearningAnalyticsController` | |
| PB40 / US-40 | Dataset, ground truth | `DOCUMENTED_ONLY` | | |
| PB41 / US-41 | Đánh giá baseline | `DOCUMENTED_ONLY` | | |
| PB42 / US-42 | Ablation, tái lập | `DOCUMENTED_ONLY` | | |

### Chức năng ngoài backlog (`CODE_ONLY` so với User Story)

Background Task Center; mã tham gia khóa học; FSRS và Flashcard Test; Quiz có giới hạn thời gian, tự lưu; kiểm tra nguồn trước khi sinh; chế độ toàn tài liệu; ingestion có checkpoint; audit log; tiến độ sinh viên; báo cáo kết quả Quiz.

## 2. Yêu cầu phi chức năng

**Quan trọng:** tài liệu **không có chỉ số định lượng** cho hầu hết NFR. Cột "Cách hiện thực" chỉ mô tả code, không phải mục tiêu đã thống nhất.

| Mã đề xuất | Thuộc tính | Yêu cầu trong tài liệu | Cách hiện thực (đọc code) | Số đo mục tiêu |
|---|---|---|---|---|
| NFR-01 | Performance | Tách tác vụ AI dài khỏi web đồng bộ (Proposal §8.1) | Queue, 202, polling | `UNKNOWN` |
| NFR-02 | Security & Privacy | Truy cập theo role; không gửi dữ liệu nhạy cảm khi không cần | Token, RBAC, che email | `UNKNOWN` |
| NFR-03 | Scalability | Các lớp tách rời để phát triển độc lập | 8 container; có hạn chế R12, R13 | `UNKNOWN` |
| NFR-04 | Cost | Ưu tiên free tier, theo dõi token | Checkpoint, cache. **Không thấy code đo token** | `UNKNOWN` |
| NFR-05 | Maintainability | Module, API contract, phiên bản cố định | Service tách rời, pin một phần | `UNKNOWN` |
| NFR-06 | AI Quality | Giảng viên duyệt; đánh giá thực nghiệm | Citation, quality gate, publish thủ công | Chưa có |
| NFR-07 | Reliability | Từ reliability docs (technical backlog) | Retry, checkpoint, lưu lỗi | `UNKNOWN` |
| NFR-08 | Traceability | Nguồn trích dẫn truy vết được | `authoritative_citations` | |
| NFR-09 | Usability, ngôn ngữ | Giao diện dễ đọc; **giữ ngôn ngữ tài liệu** (Proposal §8.2) | UI tiếng Việt; prompt **luôn yêu cầu tiếng Việt (R43)** | |
| NFR-10 | Compatibility | Chrome, Edge, CocCoc, Firefox (Proposal §4.3) | Chưa có kiểm chứng trong repo | `UNKNOWN` |
| NFR-11 | Ethics, IP | Quyền với tài liệu, không phán xét tuyệt đối từ analytics (Proposal §8.3) | Không có kiểm soát kỹ thuật cho quyền tài liệu | |

## 3. Quy tắc nghiệp vụ (đọc code)

| Mã | Quy tắc | Bằng chứng |
|---|---|---|
| BR-01 | Tự đăng ký chỉ lecturer hoặc student | `AuthController@register` |
| BR-02 | Mỗi tài khoản một token; đăng nhập mới thay token cũ | `AuthController@login` |
| BR-03 | Tạm khóa hoặc đổi role thu hồi token | `AuthenticateToken`, `AdminUserController@update` |
| BR-04 | Admin không tự đổi quyền; luôn còn ít nhất 1 admin active | `AdminUserController@update` |
| BR-05 | Token đặt lại mật khẩu hết hạn sau 1 giờ, dùng một lần | `AuthController` |
| BR-06 | Chỉ Lecturer chủ khóa thao tác trên khóa và tài liệu | `ensureOwner` |
| BR-07 | Xóa khóa phải nhập đúng mã; không xóa khi có tác vụ đang chạy | `CourseController@destroy` |
| BR-08 | Tài liệu: PDF, DOC, DOCX, tối đa 10 MB | `DocumentController@store`, `nginx.conf` |
| BR-09 | Tải lên chỉ lưu file; giảng viên chủ động xử lý | `DocumentController@store` |
| BR-10 | Không xóa tài liệu đang xử lý | `DocumentController@destroy` |
| BR-11 | Chỉ retry được tài liệu `failed` | `DocumentProcessingController@retry` |
| BR-12 | Sinh học liệu chỉ từ tài liệu đã `processed` của khóa | `LearningObjectController` |
| BR-13 | Toàn tài liệu phải chọn ít nhất 1 tài liệu | `LearningObjectController` |
| BR-14 | Mọi lần sửa, sinh lại, khôi phục tạo version mới; không ghi đè | `@update`, `Generate*`, `@restoreVersion` |
| BR-15 | Publish luôn lấy version mới nhất | `@publish` |
| BR-16 | Student chỉ thấy học liệu `published`, nội dung của `published_version_id` | `@show`, `@index`, `cardsForStudent` |
| BR-17 | Điều kiện publish theo loại (xem 12) | `@publish` |
| BR-18 | Sửa Mindmap chỉ đổi nhãn; Slide giữ citation | `mergeMindmapLabels`, `updateSlides` |
| BR-19 | Không có giới hạn số lần làm Quiz; hiển thị điểm mới nhất và cao nhất | `QuizAttemptController` |
| BR-20 | Hết hạn thì chỉ chấm bản nháp đã lưu trước hạn | `QuizAttemptController@submit` |
| BR-21 | Đáp án, giải thích, citation chỉ trả sau khi nộp | `studentQuiz`, `detail` |
| BR-22 | Speaker notes không trả cho Student | `slidePayload` |
| BR-23 | Flashcard Test không đổi lịch FSRS | `FlashcardStudyController` |
| BR-24 | Bộ thẻ dưới 3 thẻ không tạo được test | `startTest` |
| BR-25 | Mindmap, Slide chỉ hoàn thành khi Student bấm hoàn thành | `LearningEventController` |
| BR-26 | Hủy ghi danh giữ lịch sử làm bài | `CourseController@unenroll` |
| BR-27 | Mã tham gia dạng `FLTS-XXXXXX`, có thể đổi hoặc đóng | `Course::booted`, `CourseController` |
| BR-28 | Citation do server ánh xạ từ chỉ số, model không được cung cấp ID | `services/citations.py` |

## 4. Phụ thuộc giữa các chức năng

```text
Đăng nhập → mọi chức năng
Khóa học → Tài liệu → Xử lý tài liệu → (Chroma có vector) → Kiểm tra nguồn → Sinh học liệu
Sinh học liệu → Xem trước, Sửa, Tạo lại, Khôi phục → Xuất bản
Ghi danh + Xuất bản → Không gian sinh viên → Làm Quiz, Học Flashcard, Xem Mindmap, Slide
Hoạt động học → Sự kiện, bài làm → Analytics giảng viên, Tiến độ sinh viên
Ôn Flashcard → AI service (FSRS)
Xóa khóa học → Chroma phải khả dụng
```

## 5. Luồng người dùng

Chi tiết tại `12-business-flows.md`.
