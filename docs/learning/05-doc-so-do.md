# 05 — Cách đọc các loại sơ đồ (và bài tập với sơ đồ FLTS)

> **Bạn sẽ học được gì:** đọc nhanh 5 loại sơ đồ gặp trong tài liệu FLTS — **kiến trúc, tuần tự (sequence), cây component, trạng thái (state), lưu đồ (flowchart)**; biết sơ đồ nào dùng để trả lời loại câu hỏi nào; tự đọc/tự vẽ được một sơ đồ nhỏ bằng Mermaid.
> **Cần đọc trước:** nên đọc sau `03-kien-truc-frontend.md` và `04-luong-he-thong.md` (để có sơ đồ thật mà luyện). Nếu chưa đọc, vẫn làm được vì file này đưa sẵn sơ đồ nhỏ.
> **Quy ước đường dẫn:** `file:dòng` tính từ `frontend/src/`.

---

## 1. Ba bước đọc **mọi** sơ đồ

Trước khi đi vào từng loại, nhớ khuôn chung:

1. **Tìm "AI"** — các hộp/cột/ô là **thành phần** hay **trạng thái**? Đọc hết nhãn một lượt trước.
2. **Tìm "HƯỚNG"** — mũi tên đi từ đâu tới đâu? Nó nghĩa là *"gọi"*, *"chứa"*, *"chuyển sang"* hay *"theo thời gian"*? (Mỗi loại sơ đồ mũi tên mang nghĩa khác nhau — xem bảng dưới.)
3. **Tìm "RẼ NHÁNH"** — chỗ nào có điều kiện (`?`, `alt`, `opt`, `loop`)? Đó thường là nơi chứa **logic quan trọng nhất** và cũng là chỗ hội đồng hay hỏi "nếu … thì sao?".

**Chọn sơ đồ theo loại câu hỏi:**

| Câu hỏi hội đồng kiểu… | Loại sơ đồ nên mở | Ví dụ trong tài liệu |
|---|---|---|
| "Hệ thống gồm những phần nào? Frontend nằm ở đâu?" | Kiến trúc | `03` mục 1 |
| "Điều gì xảy ra khi người dùng bấm X?" / "Khi lỗi thì sao?" | Tuần tự (sequence) | `04` mục 1, 2, 3 |
| "Giao diện trang này được ghép từ những gì?" | Cây component | `03` mục 8 |
| "Một tác vụ có những trạng thái nào?" | Trạng thái (state) | `04` mục 4.4 |
| "Quy tắc quyết định thế nào?" (phân quyền, kiểm tra tệp) | Lưu đồ (flowchart) | `04` mục 1.3 |

---

## 2. Sơ đồ kiến trúc — "bản đồ các khu phố"

**Dùng để làm gì:** cho thấy **có những thành phần nào** và **ai nói chuyện với ai**. Không có thứ tự thời gian.

**Ký hiệu:**
- Hộp = một dịch vụ/khối (Vue, Laravel, MySQL…). Hình trụ `[( )]` = **cơ sở dữ liệu**.
- Mũi tên = "**gọi / gửi dữ liệu tới**". Nhãn trên mũi tên cho biết **gửi bằng gì** (HTTP, token…).
- Mũi tên hai chiều `<-->` = đọc **và** ghi.

**Mẫu FLTS (bản rút gọn của `03` mục 1):**

```mermaid
flowchart LR
    B["Trình duyệt<br/>Vue SPA"] --> N["nginx"]
    N -- "/api" --> L["Laravel API"]
    L <--> M[("MySQL")]
    L -- "đẩy job" --> M
    W["Worker nền"] -- "lấy job" --> M
    W -- "HTTP nội bộ" --> A["FastAPI AI"]
    A --> G["Gemini"]
```

**Cách đọc sơ đồ này:** bước 1 — có 8 thành phần. Bước 2 — hướng đi từ trái sang phải: trình duyệt → `nginx` → `Laravel`. Chú ý **không có mũi tên nào từ trình duyệt tới `FastAPI AI` hay `Gemini`** — đó chính là điểm bảo mật cần nêu (trình duyệt chỉ gặp Laravel). Bước 3 — không có điều kiện, nhưng có một điểm **thú vị**: Laravel và Worker **không gọi trực tiếp nhau**; họ trao đổi qua `MySQL` (hộp thư việc cần làm).

**Lỗi hay gặp khi đọc:** nhầm mũi tên kiến trúc là "thứ tự thời gian". Nó chỉ là "ai phụ thuộc/gọi ai".

---

## 3. Sơ đồ tuần tự (sequence) — "kịch bản có lượt lời"

**Dùng để làm gì:** thể hiện **trình tự theo thời gian** của một tình huống, qua nhiều thành phần. Đây là loại **hay được hỏi nhất** ("khi bấm đăng nhập thì chuyện gì xảy ra?").

**Ký hiệu:**

| Ký hiệu | Nghĩa |
|---|---|
| Cột dọc (có tên trên đầu) | Một "nhân vật" (người, view, store, server…) |
| Thứ tự **trên → dưới** | Thời gian trôi |
| `->>` mũi tên liền | **Gọi / gửi** |
| `-->>` mũi tên nét đứt | **Trả lời** |
| Mũi tên quay về chính cột đó (`B->>B`) | Tự xử lý nội bộ |
| `autonumber` | Đánh số bước |
| `alt … else … end` | **Một trong nhiều trường hợp** (như `if/else`) |
| `opt … end` | **Có thể có** (như `if` không có `else`) |
| `loop … end` | **Lặp lại** |
| `Note over A,B` | Ghi chú |
| `actor` | Người dùng thật (hình người) |

**Mẫu FLTS — đăng xuất (`components/AppTopbar.vue:16-20`, `stores/auth.js:58-68`):**

```mermaid
sequenceDiagram
    autonumber
    actor U as Người dùng
    participant T as AppTopbar
    participant S as authStore
    participant B as Laravel API
    participant R as router

    U->>T: bấm nút Đăng xuất
    T->>S: logout()
    alt có token
        S->>B: POST /auth/logout
        B-->>S: 200 hoặc lỗi bất kỳ
    end
    S->>S: finally: clear, xoá token và user
    S-->>T: xong
    T->>T: toast Bạn đã đăng xuất
    T->>R: router.push tới login
```

**Cách đọc sơ đồ này:** bước 1 — có 5 "nhân vật"; `U` là người thật. Bước 2 — đọc từ trên xuống: bấm nút → `logout()` → (nếu có token) gọi server → dọn sạch dữ liệu cục bộ → báo → chuyển về trang đăng nhập. Bước 3 — chỗ rẽ nhánh duy nhất là khối `alt có token`: chỉ gọi server **khi có token**. Để ý rằng **bước số 5 trên sơ đồ** (`clear`) **nằm ngoài** khối `alt`, nghĩa là **luôn chạy**, kể cả khi server trả lỗi (`finally` trong code: `stores/auth.js:64-67`).

**Lỗi hay gặp khi đọc:** đọc cột như "thứ tự quan trọng" — thật ra **thứ tự quan trọng là chiều dọc**; vị trí ngang chỉ để tránh chồng chéo.

---

## 4. Cây component — "sơ đồ gia phả của giao diện"

**Dùng để làm gì:** cho thấy **component nào chứa component nào**. Hữu ích để biết **sửa một component sẽ ảnh hưởng những nơi nào**.

**Ký hiệu:** hộp = component (hoặc nhóm thẻ HTML); mũi tên **từ cha tới con** = "cha dùng con trong template". Không có thời gian, không có điều kiện (dù trong code có thể có `v-if`).

**Mẫu FLTS — `views/LoginView.vue`:**

```mermaid
flowchart TD
    LV["LoginView<br/>views/LoginView.vue"]
    BL["BrandLogo :50"]
    FORM["form @submit.prevent :71"]
    BI1["BaseInput email :72"]
    BI2["BaseInput mật khẩu :79"]
    BB["BaseButton type submit :89"]
    RL1["RouterLink Đăng ký :103"]
    RL2["RouterLink Quên mật khẩu :104"]

    LV --> BL
    LV --> FORM
    FORM --> BI1
    FORM --> BI2
    FORM --> BB
    LV --> RL1
    LV --> RL2
```

**Cách đọc sơ đồ này:** bước 1 — gốc là `LoginView`, các lá là component nền hoặc liên kết. Bước 2 — mũi tên đi **xuống**: `LoginView` dùng `BrandLogo`, `form`, hai `RouterLink`; `form` lại chứa hai `BaseInput` và một `BaseButton`. Số sau dấu `:` là dòng trong file. Bước 3 — không có rẽ nhánh, nhưng khi đọc code hãy nhớ: một số nhánh **ẩn/hiện** bằng `v-if` (ví dụ `<p v-if="error">` ở `:87`, đoạn thông báo hết phiên ở `:68`) — sơ đồ **không** vẽ chúng. Hệ quả cho redesign: sửa `BaseInput` đổi cả hai ô email và mật khẩu (và mọi form khác trong app).

**Lỗi hay gặp khi đọc:** tưởng "cha–con" trong cây là "cha–con" trong HTML. Có thể một component con hiển thị **ở chỗ khác** trên màn hình nhờ `Teleport` (như `AppModal`).

---

## 5. Sơ đồ trạng thái (state) — "các phòng và cửa giữa các phòng"

**Dùng để làm gì:** mô tả **một đối tượng có thể ở trạng thái nào** và **sự kiện nào** chuyển nó sang trạng thái khác. Trả lời "tác vụ có thể ở những trạng thái nào, từ trạng thái này sang trạng thái nào là hợp lệ?".

**Ký hiệu:** ô góc tròn = trạng thái; mũi tên có nhãn = **sự kiện/điều kiện chuyển**; `[*]` = điểm bắt đầu hoặc kết thúc.

**Mẫu FLTS — trạng thái của màn đăng nhập (`views/LoginView.vue:12-43`):**

```mermaid
stateDiagram-v2
    [*] --> Nhap: mở trang
    Nhap: Nhập liệu
    Nhap --> BaoLoi: bấm Đăng nhập khi thiếu email hoặc mật khẩu
    Nhap --> DangGui: bấm Đăng nhập khi đủ thông tin
    DangGui: Đang gửi, nút có spinner
    DangGui --> ChuyenTrang: server chấp nhận
    DangGui --> BaoLoi: server từ chối hoặc lỗi mạng
    BaoLoi: Hiện thông báo lỗi
    BaoLoi --> DangGui: sửa rồi bấm lại
    ChuyenTrang: Chuyển tới trang đích
    ChuyenTrang --> [*]
```

**Cách đọc sơ đồ này:** bước 1 — có 4 trạng thái. Bước 2 — bắt đầu ở `Nhập liệu`; có **hai lối ra** tuỳ dữ liệu: thiếu thông tin → `Hiện thông báo lỗi` ngay (không gọi server, `LoginView.vue:24-27`); đủ → `Đang gửi` (`loading = true`, `:28`). Bước 3 — từ `Đang gửi` rẽ hai nhánh: thành công → chuyển trang (`:37`); thất bại → báo lỗi (`:38-39`). Dù nhánh nào, `finally` luôn tắt `loading` (`:40-42`). Vì thế khi redesign, nút "Đăng nhập" **phải có đủ 3 diện mạo**: bình thường, đang gửi (`:loading="loading"`), và có lỗi hiển thị ở trên (`role="alert"`).

**Lỗi hay gặp khi đọc:** nhầm state diagram với flowchart. State diagram nói về **trạng thái tồn tại lâu** (đang chờ, đã xong); flowchart nói về **các bước quyết định** của một lần chạy.

---

## 6. Lưu đồ (flowchart) — "cây quyết định"

**Dùng để làm gì:** mô tả **thuật toán / quy tắc** — các bước và điều kiện rẽ nhánh. Không có cột nhân vật như sequence.

**Ký hiệu:**

| Hình | Nghĩa |
|---|---|
| Chữ nhật | Một bước xử lý |
| **Thoi** `{ }` | **Câu hỏi Có/Không** — luôn có ≥ 2 mũi tên ra, nhãn là đáp án |
| Bầu dục `([ ])` | Điểm bắt đầu/kết thúc |
| Mũi tên | Bước tiếp theo |

**Mẫu FLTS — kiểm tra tệp tải lên (`components/FileDropzone.vue:13-21`):**

```mermaid
flowchart TD
    S([Người dùng chọn hoặc thả tệp]) --> E{"Đuôi tệp là pdf, doc hoặc docx?"}
    E -- không --> R1["Từ chối: Vui lòng chọn tệp PDF, DOC hoặc DOCX"]
    E -- có --> Z{"Dung lượng vượt quá maxMb?"}
    Z -- có --> R2["Từ chối: Dung lượng vượt quá giới hạn tối đa"]
    Z -- không --> OK["Chấp nhận, emit selected"]
    R1 --> END([Kết thúc])
    R2 --> END
    OK --> END
```

**Cách đọc sơ đồ này:** bước 1 — hai hình thoi (hai câu hỏi), ba kết cục. Bước 2 — đi từ trên xuống, ở mỗi hình thoi chọn mũi tên theo đáp án. Bước 3 — thứ tự **quan trọng**: kiểm tra **đuôi tệp trước, dung lượng sau** (`FileDropzone.vue:14-20`); tệp sai đuôi sẽ không bao giờ được kiểm tra dung lượng. `maxMb` không cố định mà **lấy từ server** (`useDocumentSettings`, `composables/useDocumentSettings.js:6,11`) để giao diện, nginx và Laravel cùng một giới hạn. Lưu ý: đây chỉ là kiểm tra **phía trình duyệt** (cho người dùng đỡ chờ); server vẫn **kiểm tra lại** (nên không thể coi đây là bảo mật).

**Lỗi hay gặp khi đọc:** quên đọc nhãn trên mũi tên (`có`/`không`) và đi sai nhánh.

---

## 7. Bài tập đọc sơ đồ của chính FLTS

Mở file tương ứng, nhìn sơ đồ, trả lời, rồi mở đáp án.

### Bài 1 — Kiến trúc (xem sơ đồ `03` mục 1)
a) Kể tên **hai** nơi duy nhất có mũi tên đi vào `MySQL`.
b) Trình duyệt có đường nào tới `FastAPI` không? Nêu bằng chứng trong code.
c) Vì sao có hai worker (`queue-worker`, `generation-worker`)?

<details><summary>Đáp án</summary>

a) `Laravel API` (đọc/ghi dữ liệu và ghi job) và các **worker** (lấy job). Cả hai là "khách" của MySQL.
b) Không. Trình duyệt chỉ chạm tới `nginx` → `Laravel`. Chứng cứ: `services/ragService.js:3` ("Browser code only calls Laravel…").
c) Tách hàng đợi: `documents` (xử lý tài liệu, rất lâu, timeout 1260s) và `generation` (sinh học liệu, tương tác với giảng viên, timeout 1800s) để việc này không phải xếp sau việc kia. (`docker-compose.yml` hai service; `ProcessTeachingDocument.php:32`, `GenerateQuizLearningObject.php:29`.)
</details>

### Bài 2 — Sequence (xem `04` mục 2, đoạn nhánh 401)
a) Những **thành phần nào** (cột) tham gia khi gặp 401 nhưng **không** tham gia khi thành công?
b) Nhánh 401 có quay lại trang đang xem không? Bằng chứng?
c) Giả sử request 401 là chính request **đăng nhập** (sai mật khẩu). Có chuyển sang trang "hết phiên" không?

<details><summary>Đáp án</summary>

a) `window`, `App.vue`, `authStore`, `router` — chỉ vào cuộc khi có 401.
b) Có **thông tin để quay lại**: `App.vue:20-21` đặt `redirect = route.fullPath` (nếu trang yêu cầu đăng nhập); sau khi đăng nhập lại, `LoginView.vue:37` dùng `route.query.redirect`.
c) **Không.** `reportSessionExpired` (`api.js:19-21`) bỏ qua khi `path` bắt đầu bằng `/auth/login`; và khi chưa có token thì 401 mang thông điệp thường (`api.js:38`). Lỗi sai mật khẩu hiện ở `LoginView` qua `catch` (`LoginView.vue:38-39`).
</details>

### Bài 3 — Cây component (xem `03` mục 8)
a) `StatusBadge` nằm dưới tab nào của trang chi tiết khoá học?
b) Nếu bạn đổi giao diện của `BaseButton` thì những nhánh nào của cây bị ảnh hưởng?
c) Có bao nhiêu `AppModal` và chúng nằm ở đâu trong file?

<details><summary>Đáp án</summary>

a) Tab **Tài liệu** (trong bảng tài liệu, `CourseDetailView.vue:722`).
b) **Tất cả** nơi dùng `BaseButton` — trong cây: `CourseDetailView` (rải khắp trang), `AppModal` (nút Hủy/Xác nhận), `AppState` (nút hành động), `LoginView`… Vì là component nền.
c) **8** (`CourseDetailView.vue:982` → `:1169`), đều ở cuối template; hiển thị ra ngoài cùng nhờ `Teleport`.
</details>

### Bài 4 — State (sơ đồ `04` mục 4.4)
a) Tác vụ ở trạng thái `failed` có thể đi tới đâu?
b) Khi nào `toast` được bắn?
c) Trong code có cả `processed` lẫn `completed` — hai trạng thái này khác nhau thế nào?

<details><summary>Đáp án</summary>

a) Về `queued` khi giảng viên bấm **Thử lại** (`backgroundTasks.js:111-132`).
b) Chỉ khi trình duyệt thấy tác vụ chuyển từ nhóm "đang chạy" (`pending`, `queued`, `processing`, `generating`) sang nhóm "kết thúc" (`completed`, `processed`, `failed`) — `taskTransitions.js:1-6`.
c) Thực ra tác vụ nền dùng `completed` (`BackgroundTaskController.php:40`); `processed` là trạng thái của **tài liệu** (`processing_status`, hiện ở `StatusBadge.vue:12`). Frontend chấp nhận cả hai để an toàn (`taskTransitions.js:2`; `backgroundTasks.js:48` kiểm tra `['completed', 'processed']`).
</details>

### Bài 5 — Flowchart (sơ đồ guard, `04` mục 1.3)
Một **sinh viên đã đăng nhập** gõ `/login`. Đi theo sơ đồ: kết quả là gì?

<details><summary>Đáp án</summary>

Câu hỏi đầu: trang `guestOnly` **và** đã đăng nhập → "có" → chuyển về trang chủ theo vai trò = `/student/dashboard` (`router/index.js:80`).
</details>

---

## 8. Bài tập vẽ ngược: tự vẽ sơ đồ cho **đăng ký tài khoản**

Đọc `views/RegisterView.vue:15-39` rồi vẽ **sơ đồ tuần tự** (hoặc phác bằng giấy) cho luồng: người dùng điền form → bấm đăng ký.

**Gợi ý — trả lời trước 4 câu:**
1. Cột (nhân vật) nào tham gia? (người dùng, `RegisterView`, `authService`/`apiRequest`, server, `router`)
2. Kiểm tra gì **trước khi** gọi server? (`validate()`, `RegisterView.vue:15-21`: tên, email có `@`, mật khẩu ≥ 8 ký tự, xác nhận khớp)
3. Khi **thành công** thì làm gì? (hiện thông báo; **chờ 700 ms** rồi `router.push` tới login kèm `?email=` — `:29-30`)
4. Khi **lỗi** thì làm gì? (gán lỗi từng trường từ `requestError.errors`; nếu không có lỗi theo trường thì hiện thông điệp ở ô email — `:31-35`)

<details><summary>Bản vẽ mẫu</summary>

```mermaid
sequenceDiagram
    autonumber
    actor U as Người dùng
    participant V as RegisterView
    participant A as authService và apiRequest
    participant B as Laravel API
    participant R as router

    U->>V: điền form, bấm Đăng ký
    V->>V: validate: tên, email, mật khẩu, xác nhận
    alt dữ liệu không hợp lệ
        V-->>U: hiện lỗi dưới từng ô, không gọi server
    else hợp lệ
        V->>A: register với tên và email đã trim
        A->>B: POST /auth/register
        alt thành công
            B-->>A: 201 user
            A-->>V: xong
            V-->>U: thông báo đã tạo tài khoản
            V->>R: sau 700 ms, push tới login kèm email
        else server báo lỗi
            B-->>A: 422 errors theo trường
            A-->>V: throw ApiError
            V-->>U: hiện lỗi theo từng trường
        end
    end
```

**Cách đọc sơ đồ này:** đọc từ trên xuống. Có **hai tầng rẽ nhánh lồng nhau**: tầng ngoài tách "dữ liệu không hợp lệ" (dừng ngay ở trình duyệt, **không** gọi server) với "hợp lệ"; tầng trong (chỉ xảy ra khi hợp lệ) tách "thành công" với "server báo lỗi". Chỉ đường thành công mới có bước chờ 700 ms rồi chuyển sang trang đăng nhập kèm email (`RegisterView.vue:29-30`).
</details>

---

## 9. Cách cầm bút trình bày sơ đồ trước hội đồng

1. **Nói loại sơ đồ trước**: "Đây là sơ đồ tuần tự thể hiện luồng đăng nhập" — người nghe biết cách đọc.
2. **Chỉ vào đầu và cuối**: "Bắt đầu từ người dùng bấm nút, kết thúc khi vào trang đích."
3. **Đi theo "đường vui" trước** (thành công), rồi mới nói các nhánh lỗi (`alt/else`).
4. **Nhấn một điều đặc trưng**: ở kiến trúc → "trình duyệt chỉ gọi Laravel"; ở đăng nhập → "chỉ lưu bản băm của token"; ở tác vụ nền → "trả 202 rồi hỏi thăm định kỳ".
5. Nếu bị hỏi vặn "nếu X lỗi thì sao" mà sơ đồ không vẽ, hãy mở **bảng tham chiếu file:dòng** đi kèm (có ở `04`) và nói theo code.

**Viết nhanh Mermaid (để tự vẽ/sửa trong `.md`):**
- Bọc trong ba dấu huyền: ```` ```mermaid ````.
- Dòng đầu chọn loại: `flowchart TD` (trên→dưới) hoặc `flowchart LR` (trái→phải); `sequenceDiagram`; `stateDiagram-v2`.
- Nhãn có ký tự đặc biệt (`( ) : / "`) thì **bọc nháy kép**: `A["Gọi POST /auth/login"]`.
- Xuống dòng trong hộp: `<br/>`.
- Trong sequence: tránh dấu `;` và `#` trong nội dung thông điệp.
- Xem thử: VS Code (xem trước Markdown có hỗ trợ Mermaid, hoặc cài tiện ích Mermaid Preview) hoặc đẩy lên GitHub — GitHub tự vẽ sơ đồ.

---

## Tự kiểm tra

**Câu 1.** Bạn được hỏi "Khi người dùng bấm *Nộp bài* trong quiz thì chuyện gì xảy ra?" — nên mở loại sơ đồ nào? Vì sao không phải sơ đồ kiến trúc?

**Câu 2.** Trong sơ đồ tuần tự, khối `alt … else … end` khác `opt … end` ở điểm nào? Cho một ví dụ có trong `04`.

**Câu 3.** Hai sơ đồ: (A) cây component của `LoginView`, (B) lưu đồ kiểm tra tệp. Mũi tên trong mỗi sơ đồ có nghĩa gì khác nhau?

**Câu 4.** Sơ đồ trạng thái khác lưu đồ ở điểm cốt lõi nào? Cho ví dụ của FLTS cho mỗi loại.

**Câu 5.** Sơ đồ kiến trúc của FLTS **không có** mũi tên từ trình duyệt tới FastAPI. Điều đó thể hiện chủ trương thiết kế gì và bằng chứng trong code ở đâu?

<details>
<summary>Đáp án</summary>

1. **Sơ đồ tuần tự** (`04` mục 3.3): vì câu hỏi về *chuỗi bước theo thời gian* qua nhiều thành phần. Sơ đồ kiến trúc chỉ cho biết ai gọi ai, không có thứ tự nên không trả lời được "chuyện gì xảy ra trước, sau".
2. `alt … else` là **chọn một trong các trường hợp** (ví dụ ở `04` mục 2: thành công / 422 / 401). `opt` là **chỉ chạy nếu điều kiện đúng, không có nhánh còn lại** (ví dụ `04` mục 4.3: chỉ bắn toast khi tác vụ vừa chuyển sang xong/lỗi).
3. (A) Mũi tên = "**chứa/dùng**" (cha → con trong template), không có thời gian. (B) Mũi tên = "**bước tiếp theo**" của một thuật toán, có điều kiện rẽ nhánh ở hình thoi.
4. State diagram mô tả **trạng thái tồn tại lâu** của một đối tượng và **sự kiện chuyển trạng thái** (ví dụ vòng đời tác vụ `queued → processing → completed/failed`). Flowchart mô tả **các bước quyết định của một lần chạy** (ví dụ kiểm tra tệp tải lên: đuôi tệp → dung lượng → chấp nhận/từ chối).
5. Chủ trương **bảo mật theo lớp**: trình duyệt chỉ gặp Laravel (nơi kiểm tra quyền); khoá AI và token nội bộ chỉ nằm ở server. Bằng chứng: `services/ragService.js:3` và cấu hình `docker-compose.yml` (`AI_SERVICE_URL: http://ai:8001` chỉ đặt cho `api` và các worker).
</details>
