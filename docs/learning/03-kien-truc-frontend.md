# 03 — Kiến trúc frontend FLTS

> **Bạn sẽ học được gì:** frontend nằm ở đâu trong hệ thống; mỗi thư mục trong `frontend/src` làm gì; frontend chia thành các **lớp** nào; store tự viết bằng `reactive()` hoạt động ra sao; CSS + design tokens + dark mode.
> **Cần đọc trước:** `01-javascript-can-biet.md`, `02-vue-co-ban.md`.
> **Quy ước đường dẫn:** `file:dòng` tính từ `frontend/src/` trừ khi ghi rõ thư mục khác (`docker-compose.yml`, `backend/…`, `ai-service/…` tính từ gốc repo).
> **Câu trả lời cho hội đồng nằm ở các mục 1, 3, 4** (kiến trúc, lớp, store).

---

## 1. Frontend nằm ở đâu trong hệ thống?

FLTS (Flipped Learning Teaching System) gồm nhiều dịch vụ chạy bằng Docker (`docker-compose.yml`). **Frontend chỉ là một phần**:

| Dịch vụ | Công nghệ | Cổng (máy bạn) | Vai trò |
|---|---|---|---|
| `web` | Vue build sẵn + **nginx** 1.27 (`frontend/Dockerfile:8`) | 8080 | Phục vụ trang web; chuyển tiếp đường dẫn `/api/` sang `api` |
| `api` | **Laravel 12**, PHP | 8000 | Đăng nhập, phân quyền, nghiệp vụ, đọc/ghi MySQL, đẩy việc vào hàng đợi |
| `queue-worker` | Cùng code Laravel | — | Xử lý nền: **tài liệu** (hàng đợi `documents`) |
| `generation-worker` | Cùng code Laravel | — | Xử lý nền: **sinh học liệu** bằng AI (hàng đợi `generation`) |
| `ai` | **FastAPI** (Python) | 8001 | Đọc tài liệu, tìm đoạn liên quan (RAG), gọi Gemini sinh quiz/flashcard/mindmap/slide |
| `chroma` | ChromaDB | 8002 | Cơ sở dữ liệu vector cho RAG |
| `mysql` | MySQL 8.4 | 3306 | Dữ liệu quan hệ (người dùng, khoá học, học liệu…) |
| `mailpit` | Mailpit | 8025 | Hộp thư giả (xem email đặt lại mật khẩu khi chạy local) |

(RAG — *Retrieval-Augmented Generation*: tìm đoạn tài liệu liên quan rồi đưa cho AI viết câu hỏi dựa trên đúng các đoạn đó, để AI không "bịa".)

**Điều quan trọng nhất cho hội đồng:** trình duyệt **chỉ nói chuyện với Laravel**. Frontend **không bao giờ** gọi trực tiếp AI service hay Gemini — token và khoá API chỉ nằm ở server. Chính code ghi rõ điều này:

```js
// services/ragService.js:3
// Browser code only calls Laravel. The internal FastAPI token and Gemini key never reach Vue.
```

**Hai cách "tới được" `/api`:**
- **Chạy dev** (`npm run dev`, cổng 5173): Vite làm proxy — `frontend/vite.config.js:7-16` chuyển `/api` tới `http://localhost:8000`.
- **Chạy Docker** (cổng 8080): nginx làm proxy — `frontend/nginx.conf` có `location /api/ { proxy_pass http://api:8000; … }` và `location / { try_files $uri $uri/ /index.html; }` (cho SPA: đường dẫn nào không phải file thì trả về `index.html`, để router phía trình duyệt xử lý).
- Cả hai cho phép **cùng một địa chỉ gốc** → trình duyệt gọi `'/api'` (`services/api.js:1`), không phát sinh vấn đề CORS.

```mermaid
flowchart LR
    Browser["Trình duyệt<br/>Vue SPA"]
    Nginx["nginx (web)<br/>cổng 8080"]
    Api["Laravel (api)<br/>cổng 8000"]
    Db[("MySQL<br/>dữ liệu và hàng đợi")]
    Q["queue-worker và<br/>generation-worker"]
    Ai["FastAPI (ai)<br/>cổng 8001"]
    Chroma[("ChromaDB<br/>vector")]
    Gemini["Gemini API<br/>bên ngoài"]
    Mail["Mailpit"]

    Browser -- "HTML, JS, CSS" --> Nginx
    Browser -- "/api qua nginx<br/>Bearer token" --> Nginx
    Nginx -- "proxy /api/" --> Api
    Api <--> Db
    Api -- "ghi job vào bảng queue" --> Db
    Db -- "worker lấy job" --> Q
    Q -- "HTTP nội bộ + token" --> Ai
    Ai <--> Chroma
    Ai --> Gemini
    Api -- "gửi email" --> Mail
```

**Cách đọc sơ đồ này:** mỗi hộp là một dịch vụ; mũi tên có nhãn cho biết **ai gọi ai và gọi bằng gì**. Đi theo đường của trình duyệt: nó chỉ chạm tới `nginx`, rồi `nginx` chuyển yêu cầu `/api` tới `Laravel`. Laravel **không** gọi AI trực tiếp trong lúc người dùng chờ — nó **ghi việc vào MySQL** (bảng hàng đợi), worker lấy việc ra rồi mới gọi FastAPI (nhánh dưới). Vì AI mất lâu (có khi hàng phút) nên frontend phải **hỏi lại định kỳ** để biết xong chưa — đó là lý do có `BackgroundTaskCenter` (file 04, mục 4). Hộp `Gemini` nằm ngoài hệ thống, chỉ `FastAPI` chạm tới.

---

## 2. Vai trò từng thư mục trong `frontend/src`

```text
frontend/src/
├─ main.js          khởi động app (12 dòng)
├─ App.vue          gốc: RouterView + AppToast + nghe sự kiện hết phiên
├─ assets/main.css  CSS chung + design tokens (2.416 dòng)
├─ layouts/         AppShell.vue — khung Sidebar + Topbar + nội dung
├─ views/           29 màn hình (mỗi route một view)
├─ components/      28 component dùng chung (phẳng, không chia thư mục con)
├─ router/          index.js — danh sách route + người gác cổng (guard)
├─ stores/          4 store tự viết: auth, toast, backgroundTasks, taskTransitions
├─ services/        14 file: api.js + 13 service gọi API theo nhóm
├─ composables/     3 hàm dùng lại logic: useClassSections, useDocumentSettings, useUnsavedChanges
└─ utils/           formatters.js (định dạng), theme.js (giao diện sáng/tối), uuid.js
```

| Thư mục | Nó làm gì (so sánh đời thường) | Ví dụ thật | Redesign có được sửa? |
|---|---|---|---|
| `views/` | **Phòng** — mỗi route một phòng | `LoginView.vue`, `CourseDetailView.vue` | Template + style |
| `components/` | **Đồ nội thất** — dùng lại ở nhiều phòng | `BaseButton`, `AppModal`, `AppState` | Template + style |
| `layouts/` | **Khung nhà** — tường, cửa, bao quanh phòng | `AppShell.vue` | Template + style |
| `router/` | **Biển chỉ đường + bảo vệ** | `router/index.js:33-85` | Không |
| `stores/` | **Sổ ghi chép chung** cả toà nhà cùng xem | `stores/auth.js` | Không |
| `services/` | **Bộ phận giao dịch** nói chuyện với bên ngoài (API) | `services/courseService.js` | Không |
| `composables/` | **Hộp dụng cụ** mượn dùng | `useClassSections.js` | Không |
| `utils/` | **Dụng cụ nhỏ** | `formatters.js`, `theme.js` | Không (trừ ngoại lệ NL-02 đã duyệt) |
| `assets/main.css` | **Bảng màu + quy chuẩn trang trí** | `main.css:7-121` | Có (token, CSS) |

**Lưu ý về số liệu:** `CLAUDE.md` ghi "27 views, 23 components" — thực tế hiện nay là **29 views, 28 components** (đã có thêm Lịch, Xếp hạng, Hồ sơ…). Khi trả lời hội đồng hãy dùng số hiện tại.

**4 component mới tạo ở giai đoạn 3 redesign nhưng chưa view nào dùng** (sẽ áp dụng ở giai đoạn 4): `PageHeader`, `StatusChip`, `BaseSelect`, `BaseTextarea`. Đừng nhầm là code "chết".

---

## 3. Các lớp (layer) của frontend

Code frontend được chia thành lớp, mỗi lớp chỉ **biết lớp ngay dưới nó**. Giống **nhà hàng**: khách (view) gọi món với phục vụ (store/composable), phục vụ chuyển yêu cầu xuống bếp (service), bếp lấy nguyên liệu từ kho (`api.js` → server). Khách không chạy xuống kho tự lấy.

```mermaid
flowchart TD
    V["Lớp giao diện<br/>views và components<br/>template + style"]
    S["Lớp trạng thái và logic dùng lại<br/>stores và composables"]
    SV["Lớp dịch vụ<br/>services: courseService, authService..."]
    A["Lớp truyền thông<br/>services/api.js: apiRequest, apiDownload"]
    N[("Laravel API<br/>qua fetch")]
    R["router<br/>chọn view và chặn truy cập"]
    U["utils<br/>formatters, theme, uuid"]

    R --> V
    V --> S
    V --> SV
    S --> SV
    SV --> A
    A --> N
    V -.-> U
```

**Cách đọc sơ đồ này:** đi từ trên xuống — mũi tên liền nghĩa là "**gọi/dùng**". Quy tắc đáng nhớ: **`views` không gọi `fetch` trực tiếp**, mà đi qua `services` → `api.js`; **chỉ `api.js` chứa `fetch`** (`services/api.js:33,57`). Hệ quả tốt: muốn đổi cách gắn token hay xử lý lỗi, sửa **một chỗ**. Mũi tên nét đứt tới `utils` nghĩa là "dùng khi cần" (định dạng ngày, đổi giao diện). Ghi chú: view **có** gọi service trực tiếp (như `LecturerDashboardView.vue:25` gọi `courseService.list()`), còn store (như `auth.js:50`) cũng gọi service — cho nên có hai mũi tên từ view và từ store tới service.

**Vì sao điều này quan trọng với redesign:** toàn bộ lớp từ `stores` trở xuống là **logic** — bất khả xâm phạm. Redesign chỉ đụng lớp trên cùng (`views`, `components`, `layouts`) và CSS.

---

## 4. Store tự viết bằng `reactive()` — không dùng Pinia

### 4.1. Store là gì? Vì sao cần?
Có những dữ liệu **nhiều component cùng cần**: "ai đang đăng nhập?", "đang có thông báo nào?", "có tác vụ nền nào đang chạy?". Nếu truyền bằng props qua nhiều tầng thì rất rối. **Store** là một "tờ giấy dán ở sảnh" — ai cũng nhìn được, ai có quyền thì sửa được.

Pinia/Vuex là thư viện store phổ biến. **FLTS không dùng**; thay vào đó tận dụng chính `reactive()`/`computed()` của Vue — và đủ dùng vì dữ liệu dùng chung ít.

### 4.2. Cách hoạt động — `stores/auth.js` làm mẫu

```js
// stores/auth.js:15-19  — "tờ giấy dán ở sảnh"
const state = reactive({
  token: localStorage.getItem(TOKEN_KEY) || '',
  user: storedUser(),
  initialized: false,
})
```
```js
// stores/auth.js:82-86  — chỉ "để lộ" những gì cho phép dùng
export const authStore = {
  user: computed(() => state.user),
  token: computed(() => state.token),
  isAuthenticated: computed(() => Boolean(state.token && state.user)),
  role: computed(() => state.user?.role || null),
  initialize, login, logout, expire, setUser,   // dòng 87-91
}
```

Bốn điểm mấu chốt:
1. **`state` nằm ở cấp module** (ngoài mọi hàm). File JS chỉ được chạy **một lần** khi import lần đầu, nên mọi nơi `import { authStore }` đều nhận **cùng một `state`** → đây chính là kiểu "singleton" (chỉ một bản).
2. **`state` không được export**; chỉ export `authStore` với các `computed` **chỉ đọc** (`computed(() => state.user)`). Bên ngoài **không thể** gán `authStore.user = ...`; muốn đổi phải gọi hàm (`login`, `logout`, `expire`, `setUser`). Giống như bạn xem được tờ giấy nhưng muốn sửa phải nhờ lễ tân.
3. **Tự đồng bộ `localStorage`**: `persist()` (`auth.js:21-24`) ghi token + user; `clear()` (`:26-31`) xoá. Nhờ đó F5 tải lại trang vẫn còn đăng nhập.
4. **Token đã lưu chưa được tin ngay**: `initialize()` (`auth.js:33-47`) gọi `authService.me()` để máy chủ xác nhận; sai thì `clear()`.

Ba store còn lại cùng khuôn:

| Store | Giữ gì | Ai dùng | Điểm đáng nhớ |
|---|---|---|---|
| `stores/toast.js` | Hàng đợi thông báo nổi | `AppToast.vue`; mọi view gọi `toast.show(...)` | Tối đa 5 (`:7`), thành công 4,2s / lỗi 7s (`:5-6`), bỏ qua thông báo trùng (`:24`) |
| `stores/backgroundTasks.js` | Danh sách tác vụ nền, số đang chạy, trạng thái ngăn kéo | `BackgroundTaskCenter.vue`, `CourseDetailView.vue` | Tự hỏi server định kỳ (polling) — chi tiết ở file 04 |
| `stores/taskTransitions.js` | Một hàm thuần: tác vụ vừa đi từ "đang chạy" sang "xong/lỗi"? | `backgroundTasks.js:47` | 6 dòng, dùng `Set` |

### 4.3. Ưu / nhược (để trả lời "vì sao không Pinia?")
- **Ưu:** không thêm thư viện; ít code; dễ hiểu; đủ cho 4 store nhỏ; vẫn phản ứng (reactive) đầy đủ.
- **Nhược:** không có công cụ gỡ lỗi chuyên dụng (Vue DevTools hỗ trợ Pinia tốt hơn); phải **tự giữ kỷ luật** (không export `state`); không có plugin sẵn (persist, hydrate…). Nếu dữ liệu dùng chung tăng nhiều, nên chuyển sang Pinia.

---

## 5. CSS và design tokens

### 5.1. Cách tổ chức CSS
- **CSS tự viết**, không Tailwind/Bootstrap (luật dự án: không thêm thư viện CSS).
- **`assets/main.css`** (nạp ở `main.js:9`): CSS chung toàn app + khối **token** (biến CSS).
- **Mỗi view/component** có thể có `<style scoped>` riêng — `scoped` nghĩa là CSS chỉ áp lên **chính component đó** (Vue tự thêm một thuộc tính ẩn vào phần tử để giới hạn phạm vi). Ví dụ `components/AppToast.vue:27-29`.
- Một số component **không có `<style>` riêng** (`BaseInput`, `BaseButton`, `AppModal`, `AppSidebar`…): CSS của chúng nằm ở `main.css`.

### 5.2. Design token là gì?
**Token** là các **biến CSS có tên** lưu giá trị thiết kế (màu, khoảng cách, bo góc…), khai báo một lần ở `:root` rồi dùng lại khắp nơi bằng `var(--tên)`. Giống **bảng màu của hoạ sĩ**: không pha màu mới mỗi lần vẽ, mà luôn lấy từ bảng.

Ích lợi: đổi `--color-accent` một chỗ → toàn bộ nút/liên kết chính đổi theo; và **dark mode chỉ cần thay giá trị token**, không viết lại từng component.

```css
/* assets/main.css:34-36 (bên trong :root bắt đầu ở dòng 7) */
--color-accent: #0f766e;
--color-accent-hover: #115e59;
--color-accent-active: #134e4a;
```

| Nhóm token | Ví dụ | Dòng trong `main.css` |
|---|---|---|
| Nền / bề mặt | `--color-bg`, `--color-surface`, `--color-surface-2/3`, `--color-overlay` | 9-13 |
| Chữ | `--color-text`, `--color-text-2`, `--color-text-3` | 16-19 |
| Viền | `--color-border`, `--color-border-subtle`, `--color-input-border` | 27-30 |
| Nhấn (accent teal) | `--color-accent`, `-hover`, `-soft` | 34-41 |
| Trạng thái | `--color-success/-warning/-danger` (+ `-bg`, `-border`) | 44-53 |
| Bo góc, bóng, viền focus | `--radius-sm/md/lg/pill`, `--shadow-sm/md/overlay`, `--focus-ring` | 64-72 |
| Cỡ chữ | `--font-size-xs` … `--font-size-3xl` | 75-85 |
| Chuyển động, vùng chạm | `--duration-fast`, `--touch-target: 44px` | 88-93 |
| Khoảng cách | `--space-1` (4px) … `--space-7` (48px) | 101-107 |
| Bố cục | `--sidebar-width: 248px`, `--topbar-height: 60px` | 108-109 |
| Font | `--font-sans` (Be Vietnam Pro), `--font-mono` | 112-113 |

**Cách dùng trong component** (ví dụ `components/AppToast.vue:28`): `color: var(--color-text-3); font-size: 0.75rem;`.
**Luật dự án:** không viết thẳng mã màu/px mới; nếu thiếu token thì **thêm token mới** vào `:root` **kèm giá trị dark mode** (luật 2 trong `CLAUDE.md`).

> Ghi chú: Knowledge base `06-frontend-architecture.md` ghi tiền tố `--cds-*` — **đã cũ**. Code hiện dùng `--color-*`, `--space-*`… (nguồn chuẩn: `main.css`).

---

## 6. Dark mode (giao diện tối)

**Ý tưởng:** không viết CSS riêng cho chế độ tối; chỉ **thay giá trị của cùng bộ token** khi trang có `data-theme="dark"`.

**Phần CSS** (`assets/main.css`):
```css
/* :124 */ :root[data-theme='dark'] {
  --color-bg: #0f1216;
  --color-surface: #161a20;
  --color-text: #e7eaee;
  /* ... cùng tên token, giá trị tối ... */
  color-scheme: dark;
}
/* :166 */ @media (prefers-color-scheme: dark) { :root:not([data-theme]) { /* bản sao cho trường hợp chưa có JS */ } }
```

**Phần JS** (`utils/theme.js`):
1. `initTheme()` (`theme.js:26`, gọi ở `main.js:11`) → `applyTheme()`.
2. `applyTheme()` (`theme.js:19-24`) chọn `'light'` hay `'dark'` (theo lựa chọn đã lưu, hoặc theo hệ điều hành nếu chưa chọn), rồi gán `document.documentElement.dataset.theme = theme` (dòng 22) — tức đặt `<html data-theme="dark">`.
3. `toggleTheme()` (`theme.js:33-41`) đảo sáng ↔ tối và **lưu vào `localStorage`** với khoá `flts_theme` (dòng 4), bọc `try/catch` phòng trình duyệt chặn lưu.
4. Nút đổi giao diện ở `AppTopbar.vue:59` (`@click="toggleTheme"`), icon đổi theo `activeTheme` (`:60-61`).
5. **Chống nháy trắng khi tải trang:** `frontend/index.html:13-20` có một đoạn script nhỏ chạy **trước khi vẽ lần đầu**, đọc `flts_theme` và đặt sẵn `data-theme` — nên người dùng chọn tối không bị chớp nền trắng rồi mới chuyển tối.

```mermaid
sequenceDiagram
    participant U as Người dùng
    participant T as AppTopbar
    participant TH as utils/theme.js
    participant H as thẻ html
    participant CSS as main.css
    participant LS as localStorage

    U->>T: bấm nút đổi giao diện
    T->>TH: toggleTheme()
    TH->>TH: đảo light và dark
    TH->>LS: lưu flts_theme
    TH->>H: gán data-theme
    H->>CSS: selector root data-theme dark khớp
    CSS-->>U: bộ token tối được áp dụng, màn hình đổi màu
```

**Cách đọc sơ đồ này:** mỗi cột dọc là một "nhân vật"; mũi tên đi từ trên xuống theo **thời gian**. Mũi tên liền là "gọi"; mũi tên nét đứt (`-->>`) là "kết quả trả lại". Điểm mấu chốt nằm ở bước giữa: JS chỉ làm **một việc** là đặt thuộc tính `data-theme`; việc đổi màu là của CSS (bộ token tối đè lên bộ token sáng). Vì vậy khi redesign, mọi màu **phải dùng token** thì dark mode mới tự đúng.

---

## 7. Responsive và accessibility nền

**Responsive (thích ứng nhiều cỡ màn hình):**
- Mốc chính **640px, 900px, 1200px** (ghi chú ở `main.css:98`). Ngoài ra có vài mốc lẻ ở từng component (768, 760, 720… nên đây là điểm không nhất quán đã biết).
- **Ở màn ≤ 900px** (`main.css:2153-2176`): sidebar chuyển thành **ngăn kéo** (drawer) trượt từ trái (`transform: translateX(-105%)`), có lớp nền mờ khi mở.
- Logic bật/tắt ngăn kéo: `layouts/AppShell.vue:8-10,14-18` — biến `navOpen`, tự đóng khi đổi trang, phím Esc đóng, bấm nền mờ đóng.
- `--touch-target: 44px` (`main.css:90`) cho vùng chạm trên điện thoại.

**Accessibility (khả năng tiếp cận):**
- `:focus-visible` toàn cục (`main.css:248-251`) — viền khi điều hướng bằng bàn phím.
- `AppModal.vue`: `role="dialog" aria-modal="true"` (dòng 79), **bẫy focus** + Esc (dòng 35-56), trả focus về chỗ cũ khi đóng (dòng 65-67).
- `AppToast.vue:7`: `aria-live="polite"` để trình đọc màn hình đọc thông báo.
- `prefers-reduced-motion` (`main.css:2325-2333`): tắt hiệu ứng cho người nhạy chuyển động.
- Điểm chưa có: **không có "skip link"** (liên kết nhảy tới nội dung chính). Hãy nói thẳng nếu hội đồng hỏi (file 06).

---

## 8. Cây component của trang chi tiết khoá học

Trang `/lecturer/courses/:id` là màn phức tạp nhất (`views/CourseDetailView.vue`, 1.625 dòng). Đây là cách các component lồng nhau — dựa trên các `import` ở `CourseDetailView.vue:4-12` và vị trí dùng trong template:

```mermaid
flowchart TD
    App["App.vue"]
    RV["RouterView v-slot"]
    Toast["AppToast<br/>App.vue:38"]
    Shell["AppShell<br/>layouts/AppShell.vue"]
    Side["AppSidebar"]
    Top["AppTopbar"]
    BTC["BackgroundTaskCenter<br/>AppTopbar.vue:57"]
    Logo["BrandLogo"]
    CD["CourseDetailView<br/>slot của AppShell"]
    BC["AppBreadcrumb<br/>CourseDetailView.vue:494"]
    State["AppState<br/>loading, lỗi, rỗng"]
    Pick["ClassSectionPicker<br/>CourseDetailView.vue:541"]
    TabOv["Tab Tổng quan<br/>HTML thuần, :589"]
    TabCs["Tab Lớp học phần<br/>:634"]
    TabDoc["Tab Tài liệu<br/>:645"]
    TabLo["Tab Thư viện học liệu<br/>:747"]
    TabSt["Tab Sinh viên<br/>:874"]
    CSM["ClassSectionManager"]
    Drop["FileDropzone"]
    Badge["StatusBadge<br/>trong bảng tài liệu :722"]
    Modal["AppModal x8<br/>:982 đến :1169"]
    BI["BaseInput<br/>trong modal sửa :1071"]
    BB["BaseButton<br/>rải khắp trang"]

    App --> RV
    App --> Toast
    RV --> Shell
    Shell --> Side
    Shell --> Top
    Top --> BTC
    Top --> Logo
    Side --> Logo
    Shell --> CD
    CD --> BC
    CD --> State
    CD --> Pick
    CD --> TabOv
    CD --> TabCs
    CD --> TabDoc
    CD --> TabLo
    CD --> TabSt
    TabCs --> CSM
    TabDoc --> Drop
    TabDoc --> Badge
    CD --> Modal
    Modal --> BI
    CD --> BB
```

**Cách đọc sơ đồ này:** đây là **cây** — mũi tên đi từ **cha tới con** ("cha dùng con trong template của mình"). Gốc là `App.vue`; hai nhánh đầu là `RouterView` (trang hiện tại) và `AppToast` (thông báo nổi luôn có mặt). `AppShell` dựng khung (Sidebar, Topbar) và **chứa** `CourseDetailView` qua `<slot />` (`AppShell.vue:19`). Bên trong `CourseDetailView`, năm "tab" **không phải component riêng**: chúng là năm khối `<section v-if="activeTab === '…'">` trong **cùng một file** (chọn bằng biến `activeTab` — `CourseDetailView.vue:44-54, 589-874`); chỉ hai tab dùng component con riêng (`ClassSectionManager`, `FileDropzone`). Cuối cùng, **8 hộp thoại** `AppModal` (xoá, xử lý, sửa khoá học, ghi danh…) đều nằm cuối file nhưng nhờ `Teleport` được hiển thị ra ngoài cùng của trang (file 02, mục 9). Đọc cây này giúp bạn biết: sửa `BaseButton` thì **ảnh hưởng mọi nơi**; sửa `StatusBadge` chỉ ảnh hưởng bảng tài liệu (và các view khác dùng nó).

Ghi chú: sơ đồ chỉ vẽ các component điển hình; `CourseDetailView` dùng thêm nhiều thẻ HTML thường (bảng tài liệu, danh sách sinh viên).

---

## Tự kiểm tra

**Câu 1.** Trình duyệt có gọi trực tiếp AI service (FastAPI) không? Chứng cứ trong code ở đâu? Vì sao thiết kế như vậy?

**Câu 2.** Vì sao `stores/auth.js` không export biến `state` mà chỉ export `authStore` gồm các `computed`? Điều gì xảy ra nếu một component cố viết `authStore.user.value = {...}`?

**Câu 3.** "Design token" là gì? Nếu bạn cần màu nền mới cho một thẻ trong redesign, luật dự án bảo bạn làm gì (kể cả dark mode)?

**Câu 4.** Mô tả chuỗi sự kiện khi người dùng bấm nút đổi giao diện sáng/tối: JS làm gì, CSS làm gì, giá trị lưu ở đâu?

**Câu 5.** Trong cây component trang chi tiết khoá học, "tab" có phải là component riêng không? `AppModal` được dùng bao nhiêu lần và vì sao nó vẫn hiện ra trên cùng dù nằm cuối file?

<details>
<summary>Đáp án</summary>

1. **Không.** `services/ragService.js:3` ghi chú trình duyệt chỉ gọi Laravel; token nội bộ và khoá Gemini không bao giờ tới Vue. Lý do: bảo mật (không lộ khoá), Laravel là nơi duy nhất kiểm tra quyền, và việc AI chạy lâu được đẩy cho worker xử lý nền.
2. Để **bên ngoài không tự ý sửa** state: chỉ được đọc qua `computed` (chỉ đọc) và đổi qua các hàm `login/logout/expire/setUser` (cùng đồng bộ `localStorage`). Gán `authStore.user.value = ...` sẽ bị Vue cảnh báo vì `computed` chỉ đọc không cho ghi, và giá trị không đổi.
3. Token là biến CSS có tên (`--color-…`, `--space-…`) khai báo ở `:root` rồi dùng bằng `var()`. Nếu cần màu mới: **thêm token mới vào `:root` của `main.css` và thêm luôn giá trị tương ứng trong khối dark** (`:root[data-theme='dark']`, và bản `@media (prefers-color-scheme: dark)` nếu cần); **không** viết thẳng mã hex vào CSS của component.
4. JS (`toggleTheme`, `utils/theme.js:33-41`) đảo giá trị, lưu `localStorage` khoá `flts_theme`, rồi `applyTheme()` đặt `data-theme` trên thẻ `<html>`. CSS (`main.css:124`) có khối `:root[data-theme='dark']` ghi đè các token → toàn bộ giao diện đổi màu.
5. **Không** — mỗi tab là một khối `v-if/v-else-if` trong cùng `CourseDetailView.vue` (`:589`, `:634`, `:645`, `:747`, `:874`). `AppModal` dùng **8 lần** (`:982` … `:1169`). Nó nằm cuối file nhưng dùng `<Teleport to="body">` (`AppModal.vue:77`) để vẽ ra thẳng `<body>`, nên luôn nằm trên cùng.
</details>
