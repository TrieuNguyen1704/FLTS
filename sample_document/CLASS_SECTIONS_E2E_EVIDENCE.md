# Bằng chứng kiểm thử Epic Lớp học phần (C4)

> **Bản nháp chờ anh Triều Nguyên duyệt.** Khi duyệt xong, chuyển sang `docs/CLASS_SECTIONS_E2E_EVIDENCE.md`.
> Ngày chạy: 11/11/2026. Nhánh `test/class-isolation-e2e`, tạo từ `main` tại `ffcfd89` (đã gồm C1–C3, PR #47–#49).
> Mọi số liệu dưới đây là kết quả chạy thật.

## 1. Tóm tắt

| Hạng mục | Kết quả |
|---|---|
| Ma trận cách ly PHPUnit (5 vai trò × 12 thao tác) | **60/60 ô đúng mã kỳ vọng** |
| Test ràng buộc ở tầng database | **7/7 pass trên SQLite**, nhưng tìm ra **1 lỗi thật trên MySQL** (mục 3.3) |
| Toàn bộ PHPUnit | **178 tests / 1099 assertions OK** |
| E2E trên stack thật qua `http://localhost:8080/api` | **26/26 điểm kiểm tra đạt**, 38 request |
| Dữ liệu E2E | Đã dọn; số bản ghi sau bằng đúng trước ở 7 bảng |
| Lỗi cách ly (sinh viên thấy hoặc làm được học liệu lớp khác) | **Không phát hiện** |

## 2. Ma trận cách ly (`backend/tests/Feature/ClassIsolationMatrixTest.php`)

Mọi học liệu trong fixture thuộc **lớp A**. Mỗi ô là một test riêng (data provider). Có 61 test: 60 ô cộng 1 test xác nhận ma trận đủ 60 ô.

Quy ước mã:
- **403**: vai trò không được dùng route đó (sai role, không phải chủ khóa, chưa vào khóa).
- **404**: sinh viên đã vào khóa nhưng chạm vào học liệu của lớp khác. Trả 404 để không tiết lộ học liệu đó có tồn tại.

| Thao tác | Chủ khóa | Giảng viên khác | SV lớp A | SV lớp B | SV chưa vào khóa |
|---|---|---|---|---|---|
| Bắt đầu quiz | 403 | 403 | **201** | 404 | 403 |
| Flashcard study | 403 | 403 | **200** | 404 | 403 |
| Flashcard test | 403 | 403 | **201** | 404 | 403 |
| Xem mindmap | **200** | 403 | **200** | 404 | 403 |
| Xem slide | **200** | 403 | **200** | 404 | 403 |
| Source preview | **200** | 403 | 403 | 403 | 403 |
| Analytics (lọc lớp A) | **200** | 403 | 403 | 403 | 403 |
| Ghi learning event | 403 | 403 | **201** | 404 | 403 |
| Danh sách sinh viên lớp A | **200** | 403 | 403 | 403 | 403 |
| Tạo quiz cho lớp A | **202** | 403 | 403 | 403 | 403 |
| Regenerate quiz | **202** | 403 | 403 | 403 | 403 |
| Retry generation lỗi | **202** | 403 | 403 | 403 | 403 |

Lệnh chạy:

```
MSYS_NO_PATHCONV=1 docker run --rm --network none --entrypoint php -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= -v "D:/CMU/Capstone1/FLTS/backend:/var/www/html" -w /var/www/html flts-api vendor/bin/phpunit tests/Feature/ClassIsolationMatrixTest.php
→ OK (61 tests, 183 assertions)
```

## 3. Ràng buộc (`backend/tests/Feature/ClassSectionConstraintsTest.php`)

### 3.1 Test mới ở tầng database (bỏ qua controller)

| Test | Kết quả |
|---|---|
| Chèn thẳng enrollment thứ hai cho cùng sinh viên và khóa, ở lớp khác | DB từ chối (unique `course_id`, `student_id`) |
| Xóa thẳng lớp còn sinh viên | DB từ chối (FK restrict) |
| Xóa thẳng lớp còn học liệu | DB từ chối (FK restrict) |
| Enrollment hoặc học liệu không có `class_section_id` | DB từ chối cả hai (NOT NULL) |
| Mã của lớp đã đóng | API trả 422 "Lớp học phần này hiện đã đóng nhận sinh viên mới."; sinh viên cũ vẫn ở lớp |
| Xóa khóa học kéo theo xóa lớp | Pass |
| **Tái hiện:** xóa khóa còn sinh viên và học liệu qua API | Pass trên SQLite, **lỗi trên MySQL** (3.3) |

### 3.2 Ràng buộc đã có test từ C1–C2

- Một sinh viên một lớp mỗi khóa (API): `ClassSectionApiTest::test_a_student_cannot_belong_to_two_sections_of_the_same_course`.
- Không xóa được lớp còn dữ liệu hoặc lớp cuối cùng (API): `ClassSectionApiTest::test_sections_with_students_or_learning_objects_and_the_last_section_cannot_be_deleted`.
- Backfill khóa cũ: `ClassSectionFoundationTest::test_backfill_moves_existing_courses_into_a_default_section_without_losing_data`. Ngoài ra đã chạy thử trên bản dump DB thật ở Phiên 14.

### 3.3 Lỗi tìm thấy: không xóa được khóa học còn sinh viên hoặc học liệu trên MySQL

- **Trạng thái (11/11/2026, Phiên 18):** **đã sửa** trên nhánh `fix/course-delete-with-sections` (chờ merge). `destroy` xóa học liệu và enrollment trước, dọn vector trong cùng transaction, xóa file sau commit. Test tái hiện fail trên MySQL khi chưa sửa và pass sau khi sửa; xác nhận lại trên stack thật.
- **Mức độ:** cao. **Giao cho:** người phụ trách C1 (migration) và `CourseController@destroy`.
- **Tái hiện** trên MySQL 8.4 tạm, đã chạy toàn bộ migration:

  ```sql
  insert into courses(...) values(1, ...);
  insert into class_sections(id, course_id, ...) values(1, 1, ...);
  insert into course_enrollments(course_id, class_section_id, student_id, ...) values(1, 1, 2, ...);
  insert into learning_objects(course_id, class_section_id, ...) values(1, 1, ...);
  delete from courses where id = 1;
  → ERROR 1451 (23000): Cannot delete or update a parent row: a foreign key constraint fails
    (`flts`.`course_enrollments`, CONSTRAINT `course_enrollments_class_section_id_foreign`
    FOREIGN KEY (`class_section_id`) REFERENCES `class_sections` (`id`) ON DELETE RESTRICT)
  ```

- **Nguyên nhân:** xóa khóa sẽ cascade xóa `class_sections`. Nhưng `course_enrollments.class_section_id` và `learning_objects.class_section_id` là `ON DELETE RESTRICT`. MySQL kiểm tra restrict trước khi các dòng con bị cascade theo `course_id`, nên từ chối cả lệnh. SQLite xử lý theo thứ tự khác, nên test PHPUnit (luôn chạy SQLite theo `phpunit.xml`) **không bắt được**.
- **Hậu quả thêm:** `CourseController@destroy` xóa vector Chroma và file tài liệu **trước** khi xóa trong DB. Khi DB từ chối, khóa học vẫn còn nhưng vector và file đã mất.
- **Hướng sửa gợi ý** (chưa làm, vì C4 không sửa code ứng dụng):
  - Trong transaction của `destroy`, xóa `course_enrollments` và `learning_objects` của khóa trước rồi mới xóa khóa; **hoặc**
  - Đổi hai khóa ngoại sang `cascadeOnDelete` và để controller tiếp tục chặn xóa lớp còn dữ liệu (đã có kiểm tra 422).
  - Kèm theo: kiểm tra DB xóa được trước khi xóa vector và file.
- **Test tái hiện:** `test_deleting_a_course_with_students_and_learning_objects_through_the_api`. Test này chỉ báo đỏ khi chạy với MySQL; nên thêm một job CI chạy PHPUnit trên MySQL.

## 4. E2E trên stack thật

- **Môi trường:** stack Docker local, code `main` tại `ffcfd89`; gọi `http://localhost:8080/api` (web proxy, giống giao diện).
- **Khóa học:** course 9 (Kinh Tế Vi Mô), tài liệu 18. Gemini thật.
- **Dữ liệu tạo**, tiền tố `E2E-C4`: lớp `E2E-C4 Lớp A` (id 6, mã `E2E-C4-A`) và `E2E-C4 Lớp B` (id 7, mã `E2E-C4-B`); sinh viên `e2e-c4-a@flts.test`, `e2e-c4-b@flts.test`; quiz 60 ("Cung và cầu trên thị trường", lớp A) và 61 ("Độ co giãn của cầu theo giá", lớp B).

| Bước | Request chính | Kết quả |
|---|---|---|
| Tạo 2 lớp | `POST /api/courses/9/class-sections` ×2 | 201, 201 |
| 2 sinh viên tham gia bằng 2 mã | `POST /api/courses/join` | 200, 200; mỗi sinh viên vào đúng lớp của mã (`class_section.id` 6 và 7) |
| Tạo quiz cho từng lớp | `POST /api/courses/9/learning-objects/quizzes` với `class_section_id` | 202, 202; generation `completed` |
| Publish | `POST …/learning-objects/{60,61}/publish` | 200, 200 |
| Danh sách của sinh viên | `GET /api/courses/9/learning-objects` | SV A thấy `[60]`, SV B thấy `[61]` |
| Mở hoặc bắt đầu quiz lớp kia | `GET …/{61}`, `POST …/{61}/quiz-attempts` (SV A) và ngược lại | 404 cả 4 lần |
| Làm bài | mở (event) → start → submit | SV A 33,33 điểm; SV B 33,33 điểm |
| Analytics lọc lớp A | `GET …/learning-analytics?class_section_id=6` | 1 SV, 1 SV hoạt động, 1 học liệu, 1 lượt mở, 1 lượt làm, TB 33,33 |
| Analytics lọc lớp B | `GET …/learning-analytics?class_section_id=7` | 1 SV, 1 SV hoạt động, 1 học liệu, 1 lượt mở, 1 lượt làm, TB 33,33 |
| So sánh lớp | `GET …/learning-analytics/class-sections` | hàng lớp 6 và 7 khớp với hai lần lọc ở trên |
| Kết quả quiz | `GET …/learning-objects/{60,61}/quiz-results` | mỗi quiz: 1 SV trong lớp, 1 lượt làm |
| Dọn dữ liệu | bớt SV khỏi lớp, `DELETE` quiz, `DELETE` lớp (200, 200); xóa 2 tài khoản `e2e-c4-*` trong MySQL | xong |

**Số bản ghi trong MySQL:**

| Bảng | Trước | Trong lúc chạy | Sau khi dọn |
|---|---|---|---|
| users | 10 | 12 | 10 |
| class_sections | 5 | 7 | 5 |
| course_enrollments | 11 | 13 | 11 |
| learning_objects | 10 | 12 | 10 |
| learning_object_generation_runs | 10 | 12 | 10 |
| quiz_attempts | 3 | 5 | 3 |
| learning_events | 37 | 41 | 37 |

Ghi chú về dữ liệu:
- Hai tài khoản E2E được xóa trực tiếp trong MySQL vì API không có chức năng xóa tài khoản. Lệnh xóa cascade luôn event và lượt làm bài của hai tài khoản này.
- Dữ liệu kiểm thử của C2/C3 (lớp `KT02`, quiz 58 và 59, tài khoản `c2test-*` và `c3test-*`) **không bị đụng tới**.

Script chạy E2E nằm trong scratchpad của phiên (`c4_e2e.py`) và được tóm tắt đầy đủ ở bảng trên.
