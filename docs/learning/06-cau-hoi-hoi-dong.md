# 06 — 20 câu hỏi hội đồng hay hỏi về frontend (kèm gợi ý trả lời)

> **Bạn sẽ học được gì:** chuẩn bị trả lời 20 câu hỏi điển hình về frontend FLTS, mỗi câu có: **trả lời ngắn (20–30 giây)**, **ý chi tiết**, **dẫn chứng trong code**, **"đừng nói"** (bẫy hay mắc), **câu hội đồng có thể vặn tiếp**.
> **Cần đọc trước:** nên đọc `01`–`05` (nhất là `03` và `04`). File này dùng lại sơ đồ và dẫn chứng của chúng.
> **Quy ước đường dẫn:** `file:dòng` tính từ `frontend/src/`; phần backend ghi tiền tố `backend/…`; tệp cấu hình ở gốc `frontend/` ghi rõ (`frontend/nginx.conf`, `frontend/package.json`…).
> **Nguyên tắc trả lời:** trả lời **thật**. Hội đồng đánh giá cao việc bạn biết **ưu điểm lẫn hạn chế** của hệ thống. Các điểm yếu thừa nhận được tổng hợp ở mục cuối.
> **Lưu ý về nguồn gốc quyết định:** repo **không ghi lại lý do lịch sử** của một số lựa chọn (vd. vì sao chọn Vue). Với những câu đó phần "ý chi tiết" nêu *lý do hợp lý* dựa trên đặc điểm công nghệ; hãy **thay bằng lý do thật của nhóm** nếu khác.

## Danh sách câu hỏi

| # | Chủ đề | # | Chủ đề |
|---|---|---|---|
| 1 | Vì sao chọn Vue | 11 | Chống XSS |
| 2 | SPA là gì | 12 | Kiểm tra dữ liệu phía client |
| 3 | Cấu trúc và phân lớp | 13 | Responsive |
| 4 | Luồng dữ liệu giữa component | 14 | Accessibility |
| 5 | Quản lý state không dùng Pinia | 15 | Dark mode |
| 6 | Gọi API | 16 | CSS tự viết + design tokens |
| 7 | Xử lý lỗi | 17 | Tác vụ AI chạy lâu |
| 8 | Hết phiên (401) | 18 | Hiệu năng |
| 9 | Phân quyền | 19 | Kiểm thử và chất lượng |
| 10 | Token trong localStorage | 20 | Hạn chế và hướng phát triển |

---

## Câu 1. Vì sao nhóm chọn Vue mà không phải React hay Angular?

**Trả lời ngắn:** Vue dễ học, cú pháp gần HTML/CSS/JS quen thuộc, có sẵn router và hệ thống phản ứng (reactivity) nên với dự án vừa và nhóm nhỏ ta không cần ghép nhiều thư viện. Vue 3 với `<script setup>` cho code ngắn và dễ đọc.

**Ý chi tiết (lý do hợp lý):**
- **File một chỗ (SFC):** mỗi component gói `template`, `script`, `style` vào một file `.vue` → dễ tìm, dễ review (`02` mục 2).
- **Phản ứng có sẵn:** `ref/reactive/computed/watch` đủ làm cả "store" dùng chung (câu 5), không cần thêm thư viện.
- **Hệ sinh thái chính thức:** Vue Router chính thức; Vite làm công cụ build, chạy dev rất nhanh.
- **Đường cong học thấp:** thuận lợi cho sinh viên/nhóm mới.
- Phiên bản đang dùng: Vue `^3.5.0`, Vue Router `^4.5.0`, Vite `^5.4.0` (`frontend/package.json:21,22,26`). Ngôn ngữ **JavaScript** (không TypeScript).

**Dẫn chứng:** `main.js:12` (`createApp(App).use(router).mount('#app')`); mọi file `.vue` dùng `<script setup>` (`02` mục 2).

**Đừng nói:** "React/Angular tệ hơn" — chỉ nói Vue **phù hợp với bài toán và nhóm**. Đừng khẳng định lý do lịch sử nếu không chắc.

**Có thể bị vặn:** "Không dùng TypeScript có rủi ro không?" → Có: lỗi kiểu dữ liệu chỉ lộ khi chạy. Bù lại bằng: khai báo `defineProps` có kiểu và `required` (`components/BaseInput.vue:4-12`), và hướng phát triển có thể chuyển sang TypeScript (câu 20).

---

## Câu 2. SPA là gì? Ưu và nhược điểm khi áp dụng cho FLTS?

**Trả lời ngắn:** SPA (Single Page Application) tải trang HTML **một lần**, sau đó JavaScript đổi nội dung theo đường dẫn mà **không tải lại trang**; dữ liệu lấy qua API. FLTS là SPA Vue: frontend và backend tách biệt, giao tiếp bằng JSON.

**Ý chi tiết:**
- **Cách hoạt động ở FLTS:** `main.js:12` gắn app vào `#app`; router dùng "history mode" (`createWebHistory`, `router/index.js:67`) nên địa chỉ đẹp (`/lecturer/courses/1`). Máy chủ nginx phải trả `index.html` cho mọi đường dẫn không phải tệp (`frontend/nginx.conf`: `location / { try_files $uri $uri/ /index.html; }`) để F5 vẫn mở được trang con.
- **Ưu:** chuyển trang mượt, giữ được trạng thái (thông báo, polling tác vụ nền chạy xuyên suốt các trang); tách frontend/backend rõ ràng (có thể thay frontend mà không đụng backend).
- **Nhược:** lần tải đầu phải tải JS; SEO yếu (không quan trọng vì sau đăng nhập, không cần công cụ tìm kiếm); phải tự lo xử lý quyền ở router (câu 9).

**Dẫn chứng:** `main.js:12`, `router/index.js:67`, `frontend/nginx.conf`, `App.vue:31-39` (`RouterView` đổi trang).

**Đừng nói:** "SPA nhanh hơn mọi thứ" — nó nhanh **sau** lần tải đầu.

**Có thể bị vặn:** "Lần tải đầu có nặng không?" → xem câu 18 (chưa lazy-load route, là hạn chế đã biết).

---

## Câu 3. Frontend được tổ chức như thế nào? Có phân lớp không?

**Trả lời ngắn:** Chia theo vai trò: `views` (màn hình), `components` (đồ dùng chung), `stores` (trạng thái dùng chung), `services` (gọi API), `router`, `composables`, `utils`. Các lớp phụ thuộc **một chiều**: view → store/service → `api.js` → server; **chỉ `api.js` chứa `fetch`**.

**Ý chi tiết:**
- Bảng vai trò thư mục + sơ đồ các lớp ở `03` mục 2–3.
- Số liệu hiện tại: **29 views, 28 components, 4 stores, 14 file service** (13 service + `api.js`), 3 composables.
- Lợi ích: đổi cách gắn token hay xử lý lỗi chỉ sửa **một chỗ** (`services/api.js`).

**Dẫn chứng:** `services/api.js:23-51` (`apiRequest`), `services/courseService.js:3-22` (mỗi service chỉ là bảng hàm gọi `apiRequest`).

**Đừng nói:** "27 views" theo `CLAUDE.md` — số thực tế đã là 29.

**Có thể bị vặn:** "Vì sao components để phẳng, không chia thư mục con?" → Quy mô còn vừa (28 file), chia sớm gây phức tạp; có thể tách theo nhóm khi lớn hơn. (Luật redesign: không tái cấu trúc thư mục khi chưa được duyệt.)

---

## Câu 4. Dữ liệu chảy giữa các component thế nào?

**Trả lời ngắn:** Theo **một chiều**: cha truyền dữ liệu xuống con bằng **props**, con báo lên cha bằng **emit** (sự kiện). Dữ liệu dùng chung nhiều nơi đặt trong **store**.

**Ý chi tiết:**
- Ví dụ ba tầng: `AppShell` giữ `navOpen`; `AppTopbar` nhận prop `nav-open` và emit `toggle-nav`; `AppSidebar` emit `close` (`layouts/AppShell.vue:8,15,18`; `02` mục 6).
- `v-model` chỉ là đường tắt của "prop + emit" (`components/BaseInput.vue:21`).
- Lợi ích một chiều: luôn biết **ai sở hữu** dữ liệu, dễ gỡ lỗi.

**Dẫn chứng:** `components/AppState.vue:5-11`, `layouts/AppShell.vue:14-18`.

**Đừng nói:** "Con tự sửa dữ liệu của cha" — sai nguyên tắc; con chỉ xin cha sửa bằng emit.

**Có thể bị vặn:** "Dữ liệu cần ở nhiều tầng xa nhau thì sao?" → dùng store (câu 5) thay vì truyền props qua nhiều tầng.

---

## Câu 5. Vì sao không dùng Pinia/Vuex mà tự viết store?

**Trả lời ngắn:** Dữ liệu dùng chung ít (4 store nhỏ: đăng nhập, thông báo, tác vụ nền, chuyển trạng thái). `reactive()` + `computed()` của Vue đã đủ làm store, nên không cần thêm thư viện.

**Ý chi tiết:**
- **Cách làm:** `state` nằm ở **cấp module** (ngoài hàm) nên mọi nơi import đều dùng chung một bản (singleton); chỉ export các `computed` **chỉ đọc** và các hàm sửa (`stores/auth.js:15-19, 82-92`).
- **Giữ kỷ luật:** `state` không được export → bên ngoài không gán trực tiếp được; phải gọi `login/logout/expire`.
- **Ưu:** ít code, không phụ thuộc thêm, dễ hiểu; vẫn phản ứng đầy đủ.
- **Nhược (nên thừa nhận):** không có công cụ gỡ lỗi chuyên dụng như Pinia; không có plugin sẵn (lưu trữ bền, v.v.) — `auth.js` phải tự đồng bộ `localStorage` (`:21-31`); nếu dữ liệu dùng chung tăng nhiều thì nên chuyển sang Pinia.

**Dẫn chứng:** `stores/auth.js`, `stores/toast.js:9-41`, `stores/backgroundTasks.js:7-13,142-151`; chi tiết `03` mục 4.

**Đừng nói:** "Pinia vô dụng". Chỉ nói **chưa cần** ở quy mô này.

**Có thể bị vặn:** "Store của bạn có chống được việc component sửa bừa không?" → có, nhờ chỉ export `computed` và hàm (câu 5, ý "Giữ kỷ luật"); nhưng đây là kỷ luật của code chứ không có cơ chế ép buộc như TypeScript/Pinia strict.

---

## Câu 6. Frontend gọi API như thế nào?

**Trả lời ngắn:** Mọi lời gọi đi qua **một hàm duy nhất** `apiRequest` trong `services/api.js`: tự gắn token `Bearer`, tự chọn kiểu nội dung, tự đọc JSON và biến lỗi thành `ApiError`. Các `service` (`courseService`, `authService`…) chỉ là danh sách hàm gọi hàm này.

**Ý chi tiết:**
- Gắn token: `api.js:24,27`. JSON hay `FormData` (tải tệp): `api.js:29-31`.
- Tải tệp xuống: `apiDownload` đọc `blob` và tạo liên kết tạm (`api.js:53-81`).
- Địa chỉ gốc `'/api'` (`api.js:1`): dev dùng proxy Vite (`frontend/vite.config.js:7-16`), chạy Docker dùng nginx (`frontend/nginx.conf`) → **cùng nguồn gốc** nên không vướng CORS.
- Trình duyệt **chỉ** gọi Laravel, không gọi AI/Gemini (`services/ragService.js:3`).

**Dẫn chứng:** `04` mục 2 (sơ đồ tuần tự một request).

**Đừng nói:** "mỗi view tự `fetch`" — sai; chỉ `api.js` có `fetch` (`api.js:33,57`).

**Có thể bị vặn:** "Request chạy lâu có bị ngắt không?" → AI sinh nội dung chạy ở **worker nền**, request chỉ nhận `202` rồi trả ngay (câu 17); proxy được nới timeout 620 giây cho trường hợp backend phải chờ (`frontend/nginx.conf`, `vite.config.js:13-14`).

---

## Câu 7. Xử lý lỗi ở frontend thế nào?

**Trả lời ngắn:** Nhiều tầng: `apiRequest` ném `ApiError` (có `message`, `status`, `errors` theo trường); view `catch` rồi hiện lỗi ở nơi phù hợp — dưới ô nhập, khung báo lỗi, `AppState`, hoặc thông báo nổi (`toast`).

**Ý chi tiết:**
- **Tầng truyền thông:** thông điệp tiếng Việt riêng cho 401 (hết phiên), 413 (tệp quá lớn), 429 (thao tác quá nhanh) (`api.js:36-48`).
- **Tầng view:** khuôn mẫu `try / catch / finally` bật/tắt `loading` và gán `error` (`views/LoginView.vue:22-43`).
- **Lỗi theo trường:** `requestError.errors.name?.[0]` hiện dưới ô nhập (`views/CourseManagementView.vue:63-66`).
- **Tầng hiển thị chung:** `AppState` có 3 kiểu `loading/error/empty`, lỗi dùng `role="alert"` (`components/AppState.vue:15`); `AppToast` xếp hàng tối đa 5 thông báo, lỗi hiển thị lâu hơn (7 giây so với 4,2 giây) (`stores/toast.js:5-7`).
- **Lỗi polling nền:** cố ý chỉ `console.warn`, không làm phiền người dùng (`stores/backgroundTasks.js:60-62`).

**Dẫn chứng:** `04` mục 2.

**Đừng nói:** "Mọi lỗi đều thân thiện" — còn một hạn chế: khi **mất mạng**, `fetch` ném lỗi tiếng Anh của trình duyệt ("Failed to fetch") và `api.js` chưa chuyển sang tiếng Việt. Việc này đã được duyệt làm ở ngoại lệ **NL-01** nhưng **chưa thực hiện** (`docs/redesign/00-workflow.md`, mục NL-01).

**Có thể bị vặn:** "Khi server trả HTML lỗi thay vì JSON?" → `response.json().catch(() => ({}))` (`api.js:34`) tránh sập, rồi dùng thông điệp mặc định `Yêu cầu thất bại (mã)` (`api.js:46`).

---

## Câu 8. Khi phiên đăng nhập hết hạn thì sao?

**Trả lời ngắn:** Server trả **401**. `api.js` phát sự kiện toàn cục "hết phiên"; `App.vue` nghe, xoá token trong store rồi chuyển về trang đăng nhập kèm lý do và địa chỉ cần quay lại.

**Ý chi tiết:**
- Chuỗi: `api.js:36-39` → `reportSessionExpired` (`:19-21`) → `App.vue:14-25` → `authStore.expire()` (`stores/auth.js:77-80`) → `/login?reason=session-expired&redirect=…` → `LoginView.vue:68-70` hiện giải thích. Sơ đồ ở `04` mục 2.
- **Vì sao hết phiên có thể xảy ra "đột ngột":** mỗi tài khoản chỉ có **một token**; đăng nhập ở nơi khác thì token cũ mất hiệu lực (`api.js:14`, `backend/app/Http/Middleware/AuthenticateToken.php:27`). Tài khoản bị khoá cũng bị xoá token ngay (`AuthenticateToken.php:22-24`).
- **Chi tiết tinh tế:** không coi 401 của chính request đăng nhập là "hết phiên" (`api.js:20`); cờ `redirecting` chống chuyển trang nhiều lần khi nhiều request lỗi cùng lúc (`App.vue:13-16`).

**Đừng nói:** "Token tự gia hạn" — **không có** cơ chế refresh token; hết hạn là phải đăng nhập lại.

**Có thể bị vặn:** "Sao không dùng refresh token?" → Đánh đổi giữa đơn giản và tiện lợi: hiện chọn mô hình một token/tài khoản, dễ thu hồi (đăng nhập mới/đổi mật khẩu/khoá tài khoản là mất hiệu lực); refresh token là hướng mở rộng.

---

## Câu 9. Phân quyền được thực hiện thế nào? Chỉ ở frontend có đủ không?

**Trả lời ngắn:** Có hai tầng. **Frontend** dùng `router.beforeEach` + `meta.roles` để điều hướng đúng người đúng trang (tiện dụng). **Backend** mới là bảo mật thật: middleware `auth.token` và `role:...` trên từng API, sai quyền trả **403**. Chỉ frontend thì **không đủ**.

**Ý chi tiết:**
- 3 vai trò: `lecturer`, `student`, `admin`. Mỗi route khai báo `meta: { requiresAuth, roles }` (`router/index.js:35-63`).
- Guard: chưa đăng nhập → `/login?redirect=…`; sai vai trò → về trang chủ của vai trò (`router/index.js:76-85`, `homeForRole` `:69-74`). Lưu đồ ở `04` mục 1.3.
- Backend: `Route::middleware('auth.token')->group(…)` (`backend/routes/api.php:39`) và từng route có `->middleware('role:lecturer')`… (ví dụ `:72`, `:79`, `:124`, `:128`); `EnsureRole` trả 403 (`backend/app/Http/Middleware/EnsureRole.php:15`).
- Comment trong code nói rõ ý đồ: *"backend middleware remains the security authority"* (`router/index.js:77`).

**Đừng nói:** "Ẩn nút/trang là đủ an toàn" — người dùng có thể gọi API trực tiếp; vì vậy backend phải kiểm tra.

**Có thể bị vặn:** "Nếu người dùng sửa `flts_user` trong localStorage thành `admin`?" → `initialize()` luôn hỏi lại server `GET /auth/me` để lấy người dùng thật (`stores/auth.js:33-47`); và dù giao diện hiện trang admin, mọi API admin vẫn trả 403 (`api.php:65-69`).

---

## Câu 10. Lưu token trong localStorage có an toàn không?

**Trả lời ngắn:** Đây là **đánh đổi có ý thức**. `localStorage` đơn giản nhưng đọc được bởi JavaScript nên rủi ro nếu có lỗ hổng XSS. Hệ thống giảm thiểu bằng: chống XSS ở đầu ra (câu 11), token chỉ lưu **băm SHA-256** ở server, một token/tài khoản, thu hồi dễ.

**Ý chi tiết:**
- Nơi lưu: `flts_token`, `flts_user` (`stores/auth.js:4-5, 21-24`).
- **Token không được tin ngay:** mở lại trang thì hỏi `GET /auth/me` xác thực (`auth.js:33-47`, comment `:39`).
- **Phía server:** token ngẫu nhiên 64 ký tự, DB chỉ lưu `hash('sha256', $token)` nên lộ DB cũng không dùng lại được (`backend/app/Http/Controllers/AuthController.php:60-62`); giới hạn tốc độ đăng nhập `throttle:auth-login` (`backend/routes/api.php:28`); thông báo đăng nhập sai **không tiết lộ** email hay mật khẩu sai (`AuthController.php:54`).
- **Về CSRF:** vì token gửi bằng header `Authorization` (không phải cookie tự gửi), kiểu tấn công CSRF thông thường **không áp dụng**.
- **Phương án thay thế:** cookie `HttpOnly` + chống CSRF — an toàn hơn với XSS nhưng phức tạp hơn khi frontend/backend tách riêng.

**Đừng nói:** "localStorage hoàn toàn an toàn" hoặc "đã chống được mọi tấn công".

**Có thể bị vặn:** "Có chính sách bảo mật nội dung (CSP) không?" → **Chưa**: `frontend/nginx.conf` và `frontend/index.html` không đặt header CSP; đây là hướng bổ sung (câu 20).

---

## Câu 11. Frontend chống XSS thế nào?

**Trả lời ngắn:** Vue tự **escape** mọi nội dung chèn bằng `{{ }}`; toàn bộ `frontend/src` chỉ có **một** chỗ dùng `v-html` — hiển thị công thức toán — và chỗ đó tự escape phần chữ thường, giao phần công thức cho KaTeX.

**Ý chi tiết:**
- `{{ }}` luôn escape (`02` mục 3.1).
- Chỗ duy nhất: `components/MathText.vue:95` (`<span class="math-text" v-html="renderedHtml">`). Trong `renderedHtml` (`MathText.vue:14-82`): phần **không** nằm trong `$…$` đi qua `escapeHtml()` (`:84-91`: thay `& < > " '`); phần công thức đi qua `katex.renderToString(…, { throwOnError: false })`; nếu KaTeX lỗi thì cũng quay về `escapeHtml`.
- Không dùng `innerHTML` ở đâu khác trong `frontend/src`.
- Liên kết ngoài do người dùng nhập (trang Hồ sơ) có `rel="noopener noreferrer nofollow"` (`views/ProfileView.vue:64`).

**Đừng nói:** "mọi thứ đã được escape". Chính xác hơn: phần **bên trong** công thức `$…$` không escape trước mà được **KaTeX biên dịch** (KaTeX mặc định không cho phép lệnh nguy hiểm). An toàn ở đây dựa vào KaTeX, và là điểm cần theo dõi khi nâng cấp thư viện.

**Có thể bị vặn:** "Còn phía server?" → backend kiểm tra dữ liệu đầu vào bằng `validate(...)` của Laravel (ví dụ `AuthController.php:47-50`); lớp phòng vệ nhiều tầng.

---

## Câu 12. Kiểm tra dữ liệu (validation) ở client và server khác nhau thế nào?

**Trả lời ngắn:** Client kiểm tra để **người dùng biết lỗi sớm** (đỡ chờ), server kiểm tra lại để **bảo đảm đúng đắn/an toàn**. Không bao giờ chỉ tin client.

**Ý chi tiết:**
- Client tự viết, không dùng thư viện: `views/CourseManagementView.vue:47-51` (tên và mã bắt buộc), `views/RegisterView.vue:15-21` (tên, email có `@`, mật khẩu ≥ 8 ký tự, xác nhận khớp), `LoginView.vue:24-27`.
- Tệp tải lên: `components/FileDropzone.vue:13-21` kiểm tra đuôi (`pdf/doc/docx`) và dung lượng; **giới hạn lấy từ server** (`composables/useDocumentSettings.js:6,11`) để giao diện, nginx và Laravel cùng một số.
- Lỗi từ server theo trường (`422` + `errors`) được hiện ngay dưới ô nhập (`CourseManagementView.vue:63-66`, `RegisterView.vue:31-35`).

**Dẫn chứng:** lưu đồ kiểm tra tệp ở `05` mục 6.

**Đừng nói:** "đã kiểm tra ở client nên an toàn".

**Có thể bị vặn:** "Vì sao không dùng thư viện validate (VeeValidate/Zod)?" → Biểu mẫu còn ít/đơn giản; tự viết cho gọn. Khi form phức tạp hơn nên cân nhắc thư viện.

---

## Câu 13. Giao diện có responsive (thích ứng điện thoại) không?

**Trả lời ngắn:** Có. Dùng mốc **640px, 900px, 1200px**; ở ≤ 900px thanh bên chuyển thành **ngăn kéo** trượt từ trái, có lớp nền mờ; vùng chạm tối thiểu 44px.

**Ý chi tiết:**
- `index.html:5` khai báo `viewport`. Mốc ghi ở `assets/main.css:98`; khối ≤ 900px ở `:2153-2176` (sidebar `position: fixed`, `width: min(84vw, var(--sidebar-width))`, `transform: translateX(-105%)`); khối ≤ 640px ở `:2215`.
- Logic mở/đóng ngăn kéo chỉ là giao diện: `layouts/AppShell.vue:8-18` (biến `navOpen`, tự đóng khi đổi trang, Esc đóng, bấm nền mờ đóng).
- `--touch-target: 44px` cho thiết bị cảm ứng (nhóm token ở `main.css:88-93`).

**Đừng nói:** "mọi trang đã hoàn hảo trên điện thoại". Thực tế một số component có mốc riêng lẻ (768, 760, 720, 700…) nên **chưa nhất quán** — đợt redesign đang chuẩn hoá; việc nghiệm thu kiểm tra ở 1440px và 375px.

**Có thể bị vặn:** "Làm sao biết không vỡ giao diện?" → kiểm tra thủ công + tự động bằng trình duyệt thật (Playwright) ở 1440 và 375 (câu 19).

---

## Câu 14. Accessibility (khả năng tiếp cận) được xử lý đến đâu?

**Trả lời ngắn:** Có các nền tảng cơ bản: nhãn cho ô nhập, `:focus-visible`, hộp thoại có bẫy focus/Esc, thông báo `aria-live`, giảm chuyển động. **Chưa hoàn hảo**: chưa có liên kết "nhảy tới nội dung chính" (skip link) và còn vài chỗ không dùng được bằng bàn phím.

**Ý chi tiết (đã có):**
- `<html lang="vi">` (`frontend/index.html:2`).
- Ô nhập: `<label for>` + `aria-invalid` + `aria-describedby` nối với dòng lỗi (`components/BaseInput.vue:20-22`).
- `AppModal`: `role="dialog" aria-modal="true"` (`:79`), bẫy focus Tab/Shift+Tab và Esc (`:35-56`), tự focus và trả focus về chỗ cũ (`:58-69`).
- `AppToast`: `aria-live="polite"` (`:7`), lỗi `role="alert"` (`:15`); `AppState` lỗi `role="alert"` (`:15`).
- Nút chỉ có icon có `aria-label` (hơn 60 chỗ trong `frontend/src`), ví dụ `AppTopbar.vue:48,59,73`; nút menu có `aria-expanded` (`:47`).
- Viền focus toàn cục `main.css:248-251`; tôn trọng `prefers-reduced-motion` (`main.css:2325-2333`).

**Hạn chế đã biết (nên nói trước khi bị hỏi):**
- **Không có skip link.**
- Thẻ thống kê ở tab Tổng quan dùng `<article @click>` (`views/CourseDetailView.vue:591,596,601`) — bấm chuột được nhưng **không** bằng bàn phím.
- Ngăn kéo `BackgroundTaskCenter` chưa có Esc/bẫy focus; đã ghi nhận ở audit và được xếp vào task 3.8 của redesign (`docs/redesign/00-workflow.md`).

**Đừng nói:** "đạt chuẩn WCAG" — chưa kiểm chứng bằng công cụ.

**Có thể bị vặn:** "Có kiểm tra tự động không?" → Chưa; kế hoạch Giai đoạn 5 có `@axe-core/playwright` (chưa cài, `docs/redesign/00-workflow.md`, mục "Để Giai đoạn 5").

---

## Câu 15. Dark mode được làm thế nào?

**Trả lời ngắn:** Mọi màu là **design token** (biến CSS). Chế độ tối chỉ **thay giá trị token** khi thẻ `<html>` có `data-theme="dark"`; JS chỉ đặt thuộc tính này và nhớ lựa chọn trong `localStorage`.

**Ý chi tiết:**
- CSS: `:root[data-theme='dark']` ghi đè bộ token (`assets/main.css:124-164`) + bản `@media (prefers-color-scheme: dark)` cho trường hợp chưa có JS (`:166-208`).
- JS: `utils/theme.js:19-24` (`applyTheme` đặt `dataset.theme`), `:33-41` (`toggleTheme` lưu khoá `flts_theme`), nút ở `AppTopbar.vue:59`.
- **Chống nháy trắng:** `index.html:13-20` có đoạn script chạy **trước khi vẽ lần đầu**, đọc `flts_theme` và đặt `data-theme` ngay.
- Nếu người dùng chưa chọn → theo cài đặt hệ điều hành (`theme.js:20`).

**Dẫn chứng:** sơ đồ tuần tự ở `03` mục 6.

**Đừng nói:** "chỉ cần đảo màu" — cần đủ **cặp token** sáng/tối và kiểm tra độ tương phản.

**Có thể bị vặn:** "Thêm màu mới thì sao?" → thêm token vào `:root` **kèm giá trị dark** (luật 2 của dự án).

---

## Câu 16. Vì sao tự viết CSS + design tokens, không dùng Tailwind/Bootstrap?

**Trả lời ngắn:** Để toàn quyền kiểm soát phong cách riêng của FLTS và không phụ thuộc thư viện CSS; tính nhất quán đến từ **design tokens** (`--color-*`, `--space-*`, `--radius-*`…) và một số component nền (`BaseButton`, `BaseInput`, `AppModal`…).

**Ý chi tiết:**
- Quy tắc dự án: không thêm framework CSS (`CLAUDE.md`).
- Token trong `assets/main.css:7-121`; dùng bằng `var(--tên)` (ví dụ `components/AppToast.vue:28`). Đổi một token → cả app đổi, và dark mode là "bộ giá trị khác" của cùng token (câu 15).
- `<style scoped>` giới hạn CSS trong từng component (`AppToast.vue:27`).
- **Nhược điểm thừa nhận:** `main.css` đã dài (2.416 dòng); từng có chỗ hard-code giá trị/mốc breakpoint lẻ → đợt redesign đang rà và token hoá.

**Đừng nói:** "CSS tự viết luôn tốt hơn framework". Nói rõ **đánh đổi**: tự do nhưng phải tự giữ nhất quán.

**Có thể bị vặn:** "Làm sao bảo đảm mọi người dùng token?" → quy tắc dự án + kiểm tra (reviewer) rà mã màu/px hard-code sau mỗi thay đổi.

---

## Câu 17. Tác vụ AI chạy lâu (vài chục giây đến vài phút) được xử lý thế nào ở giao diện?

**Trả lời ngắn:** Server nhận yêu cầu rồi trả `202` ngay, giao cho **worker chạy nền**. Frontend **hỏi thăm định kỳ** (polling) để cập nhật tiến độ, và thông báo khi xong/lỗi bằng `toast`; có "Trung tâm tác vụ" ở thanh trên cùng.

**Ý chi tiết:**
- Hai hàng đợi riêng: `documents` (xử lý tài liệu) và `generation` (sinh học liệu) với worker riêng (`docker-compose.yml`; `backend/app/Jobs/ProcessTeachingDocument.php:32`, `GenerateQuizLearningObject.php:29`).
- Polling thông minh: 3,5 giây khi có tác vụ đang chạy, 15 giây khi rảnh, **dừng khi tab ẩn** và làm mới ngay khi tab hiện lại (`stores/backgroundTasks.js:66-91`); dùng `setTimeout` đệ quy nên không bao giờ chồng hai lần hỏi.
- Chỉ báo khi chính trình duyệt **thấy** tác vụ chuyển từ đang chạy sang xong/lỗi (`stores/taskTransitions.js:4-6`) → không bắn thông báo cũ.
- Có nút **Thử lại** khi lỗi (`backgroundTasks.js:111-132`). Chi tiết ở `04` mục 4.

**Đừng nói:** "realtime" — đây là **polling**, không phải đẩy tức thời.

**Có thể bị vặn:** "Sao không dùng WebSocket?" → Polling đơn giản, ít hạ tầng (không cần máy chủ WebSocket), đủ với tần suất 3,5–15 giây; WebSocket/Server-Sent Events là hướng nâng cấp để giảm tải và có thông báo tức thì (câu 20).

---

## Câu 18. Hiệu năng frontend: đã tối ưu gì, còn gì chưa?

**Trả lời ngắn:** Đã gọi nhiều API **song song** bằng `Promise.all` và tiết kiệm polling khi tab ẩn. **Chưa** lazy-load route: tất cả 29 view được import tĩnh nên nằm chung gói JS ban đầu.

**Ý chi tiết:**
- Song song: `views/LecturerDashboardView.vue:26-29`, `views/CourseDetailView.vue:157-163`, `views/QuizAttemptView.vue:39`.
- Tiết kiệm: polling dừng khi tab ẩn (`backgroundTasks.js:68-70`); lưu lựa chọn lớp học phần để khỏi hỏi lại (`composables/useClassSections.js:6-24`); giới hạn tải tệp chỉ lấy một lần mỗi lần tải trang (`composables/useDocumentSettings.js:10`).
- **Chưa làm (nói thẳng):** `router/index.js:3-31` import tĩnh cả 29 view; không có `import()` động. Các thư viện nặng (FullCalendar, KaTeX — `frontend/package.json:13-18,20`) cũng nằm trong gói chung.
- **Cách cải thiện:** đổi sang `component: () => import('../views/CalendarView.vue')` để tách gói theo trang (Vite tự chia).

**Đừng nói:** "đã tối ưu hiệu năng" chung chung. Nêu cụ thể cái đã làm và cái sẽ làm.

**Có thể bị vặn:** "Có đo hiệu năng không?" → Chưa có đo đạc hệ thống (chưa có Lighthouse/benchmark trong repo) — nên nói là hướng tiếp theo, đừng đưa số liệu không có.

---

## Câu 19. Kiểm thử và đảm bảo chất lượng frontend thế nào?

**Trả lời ngắn:** Hiện **chưa có test tự động** cho frontend (`package.json` chỉ có `dev`, `build`, `preview`). Chất lượng được bảo đảm bằng quy trình **plan → xây → kiểm tra (reviewer) → người dùng xem trên trình duyệt**, và một bộ luật giữ nguyên logic khi redesign.

**Ý chi tiết:**
- `frontend/package.json:6-10`: chỉ 3 script (không có `test`, không có Vitest/Jest).
- **Quy trình redesign** (`docs/redesign/00-workflow.md`): mọi thay đổi có plan được duyệt; subagent `ui-builder` sửa, `ui-reviewer` kiểm tra bằng trình duyệt thật (Playwright) ở 1440px và 375px, sáng/tối; **chỉ đổi giao diện** — không sửa `<script>`, props/emits, `services/`, `stores/`, `router/` (luật 1, `CLAUDE.md`).
- **Ngoại lệ có kiểm soát:** NL-01…NL-04 (ví dụ NL-03: tô mục sidebar ở trang lồng — đã làm và đã kiểm tra).
- Kế hoạch Giai đoạn 5: `@axe-core/playwright` (a11y) và `@playwright/test` (kiểm thử giao diện) — **chưa cài**.

**Đừng nói:** "đã kiểm thử đầy đủ". Hãy nói: kiểm thử **thủ công có quy trình** + kế hoạch tự động hoá.

**Có thể bị vặn:** "Làm sao biết redesign không làm hỏng chức năng?" → Luật cấm đụng logic; reviewer rà diff để chắc **mọi binding** (`v-if`, `v-for`, `v-model`, `@event`, `:prop`, `ref`) còn nguyên (`02` mục 13.2); người dùng xem lại từng màn trước khi commit.

---

## Câu 20. Hạn chế hiện tại và hướng phát triển của frontend?

**Trả lời ngắn:** Hạn chế chính: chưa lazy-load route, chưa có test tự động, chưa có skip link và CSP, thông báo mất mạng còn tiếng Anh, polling thay vì đẩy tức thời, token trong `localStorage`. Mỗi điểm có hướng cải thiện rõ ràng.

**Bảng "điểm yếu → cách trình bày trung thực":**

| Điểm yếu | Bằng chứng | Cách nói / hướng cải thiện |
|---|---|---|
| Chưa lazy-load route | `router/index.js:3-31` | "Đã nhận biết; đổi sang `() => import(...)` để tách gói theo trang" |
| Chưa test tự động | `frontend/package.json:6-10` | "Kiểm thử thủ công có quy trình; kế hoạch thêm Vitest + Playwright + axe" |
| Chưa có skip link; vài chỗ không dùng được bằng bàn phím | `CourseDetailView.vue:591,596,601` | "Đang trong danh sách sửa của redesign; sẽ thêm skip link và đổi sang `<button>`" |
| Thông báo mất mạng còn tiếng Anh | NL-01 chưa làm | "Đã được duyệt, xếp ở Giai đoạn 4" |
| Chưa có CSP | `frontend/nginx.conf`, `index.html` | "Thêm header CSP ở nginx" |
| Token ở `localStorage` | `stores/auth.js:21-24` | "Đánh đổi đơn giản vs an toàn; hướng: cookie HttpOnly + chống CSRF" |
| Polling thay vì đẩy | `stores/backgroundTasks.js:76-81` | "Nâng cấp SSE/WebSocket nếu quy mô lớn" |
| Breakpoint không nhất quán | `main.css:98` vs các `@media` lẻ ở từng component | "Redesign chuẩn hoá về 640/900/1200" |
| JavaScript, chưa TypeScript | `frontend/package.json` | "Có thể chuyển dần sang TypeScript để bắt lỗi kiểu dữ liệu sớm" |

**Đừng nói:** "không có hạn chế nào". Hội đồng thường đánh giá cao sự trung thực có kế hoạch.

**Có thể bị vặn:** "Ưu tiên làm gì trước?" → (1) lỗi ảnh hưởng người dùng/bảo mật (skip link, bàn phím, thông báo lỗi, CSP), (2) kiểm thử tự động, (3) hiệu năng (lazy-load), (4) nâng cấp kiến trúc (đẩy tức thời, TypeScript).

---

## Tự kiểm tra

**Câu 1.** Hội đồng hỏi: "Em chỉ cần ẩn trang giảng viên khỏi sinh viên ở router là đủ an toàn, đúng không?" Hãy trả lời trong 30 giây, có dẫn chứng.

**Câu 2.** Hội đồng hỏi: "Giao diện của em có accessible không?" Nêu **3 điểm đã làm** và **2 hạn chế** bạn thừa nhận.

**Câu 3.** "Token lưu ở localStorage thì bị đánh cắp bằng XSS. Em xử lý thế nào?" Nêu ít nhất **3 lớp** giảm thiểu.

**Câu 4.** "Em có dùng realtime để báo tiến độ AI không?" Trả lời trung thực và mô tả cơ chế.

**Câu 5.** "Hệ thống có test tự động frontend chưa? Vậy em chắc chắn redesign không làm hỏng chức năng bằng cách nào?"

<details>
<summary>Đáp án</summary>

1. **Không đủ.** Guard ở router (`router/index.js:76-85`) chỉ điều hướng cho tiện; bảo mật thật nằm ở backend: `auth.token` + `role:lecturer` trên từng API (`backend/routes/api.php:39,72…`), `EnsureRole` trả 403 (`EnsureRole.php:15`). Dù ai sửa `localStorage` thành `admin` thì `initialize()` vẫn hỏi lại server (`stores/auth.js:33-47`) và API vẫn từ chối.
2. Đã làm (chọn 3): nhãn + `aria-describedby` ở ô nhập (`BaseInput.vue:20-22`); hộp thoại có bẫy focus và Esc (`AppModal.vue:35-56`); thông báo `aria-live` (`AppToast.vue:7`); `:focus-visible` (`main.css:248-251`); `prefers-reduced-motion`; `lang="vi"`. Hạn chế: chưa có skip link; một số thẻ `<article @click>` không dùng được bằng bàn phím (`CourseDetailView.vue:591`); ngăn kéo tác vụ nền chưa có Esc/bẫy focus.
3. (a) Giảm nguy cơ XSS: Vue escape `{{ }}`, chỉ một `v-html` (`MathText.vue:95`) có `escapeHtml` + KaTeX; (b) token ngẫu nhiên 64 ký tự, server chỉ lưu băm SHA-256 (`AuthController.php:60-62`); (c) một token/tài khoản, đăng nhập mới/khoá tài khoản làm token cũ vô hiệu (`AuthenticateToken.php:22-27`); (d) giới hạn tốc độ đăng nhập (`api.php:28`); (e) token không được tin ngay, hỏi lại `GET /auth/me`. Thừa nhận chưa có CSP; hướng cải thiện: cookie HttpOnly.
4. Không phải realtime thực sự mà là **polling**: server trả `202`, worker nền xử lý; frontend hỏi `GET /background-tasks` mỗi 3,5 giây khi có việc, 15 giây khi rảnh, dừng khi tab ẩn (`backgroundTasks.js:66-91`) rồi báo bằng toast khi thấy chuyển trạng thái (`taskTransitions.js:4-6`).
5. Chưa có test tự động (`package.json:6-10`). Bảo đảm bằng quy trình: luật chỉ đổi giao diện, không sửa logic; reviewer kiểm tra diff (đủ binding) và chạy kiểm tra trên trình duyệt thật ở 1440/375, sáng/tối; người dùng xem trước khi commit; kế hoạch thêm Playwright/axe ở Giai đoạn 5.
</details>
