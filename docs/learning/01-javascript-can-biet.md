# 01 — JavaScript cần biết để đọc code FLTS

> **Bạn sẽ học được gì:** đọc hiểu các cú pháp JavaScript (JS) xuất hiện khắp frontend FLTS: `import/export`, arrow function, destructuring, template literal, spread, `?.`/`??`, Promise, `async/await`, `fetch`, các hàm mảng.
> **Cần đọc trước:** không. Đây là file đầu tiên (sau `00-lo-trinh.md`).
> **Quy ước đường dẫn:** mọi `file:dòng` tính từ `frontend/src/` (ví dụ `services/api.js:23` là `frontend/src/services/api.js`, dòng 23).

Bạn đã biết JS cơ bản (biến, hàm, `if`, vòng lặp). File này chỉ giải thích các "kiểu viết hiện đại" (ES6+) mà dự án dùng nhiều, mỗi mục theo thứ tự: **ý tưởng → ví dụ FLTS → bẫy thường gặp**.

---

## 1. `import` / `export` — chia code thành nhiều file

**Ý tưởng (so sánh đời thường):** mỗi file JS giống một *ngăn kéo* riêng. `export` là "dán nhãn đồ muốn cho người khác mượn"; `import` là "mở ngăn kéo khác lấy đúng món đã dán nhãn".

Có hai kiểu:

| Kiểu | Cách export | Cách import | Ghi nhớ |
|---|---|---|---|
| **Named** (có tên) | `export const authStore = {...}` | `import { authStore } from '../stores/auth'` | Dấu `{ }` khi import; tên phải khớp |
| **Default** (mặc định) | `export default router` | `import router from './router'` | Mỗi file tối đa 1 default; không có `{ }`, tự đặt tên |

**Ví dụ FLTS — `main.js` dùng cả hai kiểu:**

```js
// main.js:6-8
import App from './App.vue'                       // default import
import router from './router'                     // default import
import { initTheme } from './utils/theme'         // named import
```

- Nơi export tương ứng: `router/index.js:87` → `export default router`; `utils/theme.js:26` → `export function initTheme() {...}`; `stores/auth.js:82` → `export const authStore = {...}`.
- Đường dẫn `./` = cùng thư mục, `../` = lên một cấp. `'./router'` không ghi `index.js` vì thư mục `router/` có file `index.js` (Vite tự hiểu).

**Bẫy thường gặp:** quên `{ }` khi import named (`import authStore from ...` → `undefined`), hoặc ngược lại.

---

## 2. Arrow function `=>` và tham số mặc định

**Ý tưởng:** cách viết hàm gọn. `(a, b) => a + b` tương đương `function (a, b) { return a + b }`. Nếu thân hàm chỉ có **một biểu thức** thì không cần `{ }` và `return`.

**Ví dụ FLTS — `services/courseService.js` toàn bộ là arrow function:**

```js
// services/courseService.js:3-6
export const courseService = {
  list: () => apiRequest('/courses'),
  get: (courseId) => apiRequest(`/courses/${courseId}`),
  create: (payload) => apiRequest('/courses', { method: 'POST', body: JSON.stringify(payload) }),
```

Đọc: `courseService.get(5)` gọi hàm `apiRequest` với đường dẫn `/courses/5` và **trả về luôn** kết quả (Promise — xem mục 7).

**Tham số mặc định:** `(courseId, search = '')` nghĩa là nếu không truyền `search` thì dùng `''`:

```js
// services/courseService.js:10-11
getAvailableStudents: (courseId, search = '') =>
  apiRequest(`/courses/${courseId}/students/available${search ? `?q=${encodeURIComponent(search)}` : ''}`),
```

**Bẫy thường gặp:** khi trả về object literal bằng arrow function phải bọc `( )`: `() => ({ a: 1 })`. Ví dụ `scrollBehavior: () => ({ top: 0 })` ở `router/index.js:67`.

---

## 3. Template literal — chuỗi có chèn biến

**Ý tưởng:** dùng dấu **backtick** `` ` `` thay vì nháy đơn; chèn biến/biểu thức bằng `${...}`. Giống "điền vào chỗ trống" trong một mẫu thư.

```js
// services/api.js:27
if (token) headers.set('Authorization', `Bearer ${token}`)
```

Nếu `token = 'abc123'` thì chuỗi là `Bearer abc123`. Ví dụ khác: tạo URL `` `${API_BASE_URL}${path}` `` ở `services/api.js:33`, hoặc thông báo cho người dùng ở `stores/backgroundTasks.js:49`:

```js
toast.show(`Tác vụ "${t.title}" đã hoàn tất thành công.`, 'success')
```

**Bẫy thường gặp:** dùng nháy đơn `'...${x}...'` → `${x}` bị in nguyên văn, không thay giá trị.

---

## 4. Destructuring — "bóc" giá trị ra khỏi object/mảng

**Ý tưởng:** thay vì `const course = result.course`, viết `const { course } = result`. Như mở hộp quà và lấy đúng món mình cần ra bàn.

**4a. Bóc object:**

```js
// views/CourseManagementView.vue:57
const { course } = await courseService.create({
  name: form.name.trim(), code: form.code.trim(), description: form.description.trim() || null,
})
```

Server trả về `{ course: {...} }`; ta chỉ lấy `course`.

**4b. Bóc mảng (theo thứ tự):**

```js
// views/LecturerDashboardView.vue:26-29
const [documents, learningObjectsResults] = await Promise.all([
  Promise.all(courses.value.map((course) => documentService.list(course.id))),
  Promise.all(courses.value.map((course) => learningObjectService.list(course.id))),
])
```

Mảng kết quả có 2 phần tử → gán lần lượt cho `documents` và `learningObjectsResults`.

**4c. Bóc ngay ở tham số kèm giá trị mặc định:**

```js
// utils/formatters.js:31
export function formatNumber(value, { maxDigits = 2, minDigits = 0 } = {}) {
```

Gọi `formatNumber(6.25)` → không truyền option nên dùng `= {}` rồi lấy mặc định `maxDigits = 2`.

**4d. Bóc và đổi tên** (dùng nhiều ở composable): `views/CourseDetailView.vue:27-33`

```js
const {
  sections: classSections,      // lấy "sections" nhưng đặt tên là classSections
  selectedId: selectedSectionId,
  load: loadSections,
} = useClassSections(route.params.id)
```

**Bẫy thường gặp:** `const { a } = null` hoặc `undefined` → lỗi. Vì thế code hay dùng `result.x || []` (xem mục 6).

---

## 5. Spread `...` — "rải" nội dung object/mảng ra

**Ý tưởng:** `...obj` đổ toàn bộ thuộc tính của `obj` vào object mới; ghi sau thì **đè** ghi trước. Như photocopy một bản rồi sửa vài chỗ.

```js
// services/api.js:33
const response = await fetch(`${API_BASE_URL}${path}`, { ...options, headers })
```

Đọc: lấy mọi thứ trong `options` (method, body…) rồi thêm/đè `headers`.

```js
// views/RegisterView.vue:28
await authService.register({ ...form, name: form.name.trim(), email: form.email.trim() })
```

Đọc: copy `form`, nhưng `name` và `email` thay bằng bản đã `trim()` (cắt khoảng trắng đầu/cuối).

**Spread cho mảng:** `components/AppModal.vue:31`

```js
return dialog.value ? [...dialog.value.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null) : []
```

`querySelectorAll` trả về `NodeList` (không có `.filter`); `[...]` biến nó thành mảng thật.

**Bẫy thường gặp:** spread chỉ copy **nông** (một tầng). Object lồng bên trong vẫn dùng chung tham chiếu.

---

## 6. Optional chaining `?.` và nullish `??` — đọc an toàn khi có thể thiếu dữ liệu

**Ý tưởng:**
- `a?.b` = "nếu `a` có thì lấy `b`, nếu `a` là `null/undefined` thì trả `undefined` (không báo lỗi)".
- `x ?? y` = "nếu `x` là `null/undefined` thì dùng `y`". Khác với `||`: `0 ?? 5` ra `0`, còn `0 || 5` ra `5`. Rất quan trọng khi điểm = 0!

```js
// stores/auth.js:86
role: computed(() => state.user?.role || null),   // chưa đăng nhập → user = null → role = null
```

```js
// composables/useClassSections.js:41
else selectedId.value = sections.value[0]?.id ?? null   // danh sách rỗng → null
```

```vue
<!-- views/QuizResultsView.vue:61 (trong template) -->
<strong>{{ report.summary.average_score ?? '—' }}</strong>   <!-- điểm 0 vẫn hiện 0, chỉ thiếu mới hiện — -->
```

Dạng `?.[0]` (mảng): `views/CourseManagementView.vue:65` → `errors.name?.[0] || ''`.

**Bẫy thường gặp:** dùng `||` cho số có thể bằng 0 → mất giá trị 0. Dùng `??`.

---

## 7. Promise, `.then/.catch`, `Promise.all`

**Ý tưởng (đời thường):** Promise là **phiếu hẹn lấy đồ** ở tiệm photocopy. Bạn nhận phiếu ngay (Promise), đồ chưa xong (*pending*). Sau đó hoặc nhận được đồ (*fulfilled*, `.then`) hoặc tiệm báo hỏng máy (*rejected*, `.catch`).

**Chuỗi `.then/.catch`** (kiểu cũ hơn, vẫn gặp):

```js
// composables/useDocumentSettings.js:9-17
if (!request) {
  request = apiRequest('/settings/documents')
    .then((result) => Object.assign(settings, result, { loaded: true }))
    .catch(() => {
      // Keep the defaults; the server still enforces its own limit.
      request = null
    })
}
```

**`Promise.all([...])`:** gửi nhiều yêu cầu **cùng lúc** và đợi tất cả xong (nhanh hơn gửi lần lượt). Ví dụ ở `views/LecturerDashboardView.vue:26-29` (đã trích ở mục 4b) và `views/CourseDetailView.vue:157-163`:

```js
const [courseResult, documentResult, quizResult, studentResult] = await Promise.all([
  courseService.get(courseId),
  documentService.list(courseId, searchQuery.value.trim()),
  learningObjectService.list(courseId),
  courseService.getStudents(courseId),
  loadSections(),
])
```

(Mảng kết quả theo đúng thứ tự khai báo; phần tử thứ 5 `loadSections()` không được bóc vì không cần giá trị.)

**Bẫy thường gặp:** nếu **một** Promise trong `Promise.all` lỗi thì cả khối lỗi (nhảy vào `catch`).

---

## 8. `async` / `await` + `try / catch / finally`

**Ý tưởng:** cách viết Promise dễ đọc như code tuần tự. `await` = "đợi phiếu hẹn có kết quả rồi mới chạy dòng tiếp". Chỉ dùng được trong hàm khai báo `async`.

**Ví dụ ngắn nhất — `stores/auth.js:49-56`:**

```js
async function login(credentials) {
  const data = await authService.login(credentials)   // đợi server trả lời
  state.token = data.token
  state.user = data.user
  state.initialized = true
  persist()
  return data.user
}
```

**Khuôn mẫu "tải dữ liệu" gặp ở gần như mọi view — `views/LoginView.vue:22-43`:**

```js
async function submit() {
  error.value = ''
  // ... kiểm tra form ...
  loading.value = true            // 1. bật trạng thái "đang xử lý"
  try {
    const user = await authStore.login(form)     // 2. gọi API
    toast.show(`Chào mừng trở lại, ${user.name}.`)
    router.push(route.query.redirect || fallback)
  } catch (requestError) {        // 3. lỗi → hiện thông báo
    error.value = requestError.message || 'Đăng nhập không thành công...'
  } finally {
    loading.value = false         // 4. LUÔN tắt "đang xử lý", dù thành công hay lỗi
  }
}
```

Nhớ 4 bước **bật loading → try gọi API → catch hiện lỗi → finally tắt loading**. Khi duyệt redesign, nếu thấy spinner/nút "đang xử lý" là chúng gắn với `loading`.

**`catch` không cần biến lỗi:** `stores/auth.js:43` viết `catch { clear(); return false }` khi không dùng đến lỗi.

**Bẫy thường gặp:** quên `await` → nhận về Promise thay vì dữ liệu (in ra thấy `Promise {<pending>}`).

---

## 9. `fetch` — gọi API, đọc từng dòng `services/api.js:23-51`

**Ý tưởng:** `fetch(url, options)` gửi một yêu cầu HTTP, trả về Promise của `Response`. Có **hai bước đợi**: đợi phản hồi đến, rồi đợi đọc phần thân (`.json()`).

```js
// services/api.js:23-34
export async function apiRequest(path, options = {}) {
  const token = localStorage.getItem(TOKEN_KEY)              // lấy token đã lưu
  const headers = new Headers(options.headers || {})

  if (token) headers.set('Authorization', `Bearer ${token}`)  // gắn token
  if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json')           // body là JSON
  }

  const response = await fetch(`${API_BASE_URL}${path}`, { ...options, headers })
  const data = await response.json().catch(() => ({}))        // lỗi đọc JSON → {}
```

Rồi phân nhánh kết quả (`api.js:36-50`):

```js
if (response.status === 401) { /* hết phiên, xem file 04 */ }
if (!response.ok) {
  // ... chọn thông báo theo mã 413 / 429 / còn lại ...
  throw new ApiError(data.message || fallbackMessage, response.status, data.errors || {})
}
return data
```

**Bẫy quan trọng (người mới hay sai):** `fetch` **không tự báo lỗi** khi server trả 404/500 — chỉ lỗi mạng mới `reject`. Vì vậy code phải tự kiểm tra `response.ok` và tự `throw`.

**Sơ đồ — đường đi của một lần gọi `apiRequest`:**

```mermaid
flowchart TD
    A[apiRequest path, options] --> B[Lấy token từ localStorage]
    B --> C[Gắn header Authorization và Content-Type]
    C --> D[fetch tới API_BASE_URL + path]
    D --> E[Đọc JSON, lỗi đọc thì dùng object rỗng]
    E --> F{status là 401?}
    F -- có --> G[Phát sự kiện hết phiên, throw ApiError 401]
    F -- không --> H{response.ok?}
    H -- không --> I[throw ApiError với message và errors]
    H -- có --> J[return data]
```

**Cách đọc sơ đồ này:** đi từ trên xuống. Hộp chữ nhật là một bước xử lý; hình thoi (có dấu `?`) là **điểm rẽ nhánh** — đọc nhãn trên mũi tên để biết điều kiện. Chỉ có đúng **một đường "vui"** (xuống cuối, `return data`); hai nhánh còn lại đều kết thúc bằng `throw` (ném lỗi) để nơi gọi bắt ở `catch`. Chi tiết nhánh 401 nằm ở file `04-luong-he-thong.md`.

---

## 10. Hàm mảng: `map`, `filter`, `reduce`, `flatMap`

**Ý tưởng:** xử lý danh sách mà không cần vòng `for`.

| Hàm | Làm gì | Ví dụ đời thường |
|---|---|---|
| `map(f)` | biến **mỗi** phần tử → phần tử mới (cùng độ dài) | đổi tên từng học sinh thành viết hoa |
| `filter(f)` | giữ phần tử thoả điều kiện | lọc học sinh có điểm ≥ 5 |
| `reduce(f, đầu)` | gộp cả mảng thành **một** giá trị | cộng tổng điểm cả lớp |
| `flatMap(f)` | `map` rồi "làm phẳng" mảng lồng nhau một tầng | gộp danh sách bài của nhiều lớp thành một |

```js
// views/LecturerDashboardView.vue:30-33
documentCount.value = documents.reduce((total, result) => total + result.documents.length, 0)
const allLearningObjects = learningObjectsResults.flatMap((result) => result.learning_objects || [])
quizCount.value = allLearningObjects.filter((item) => item.type === 'quiz').length
flashcardCount.value = allLearningObjects.filter((item) => item.type === 'flashcard').length
```

Đọc: *tổng số tài liệu* (cộng từng khoá) → *gộp học liệu của mọi khoá* → *đếm quiz* → *đếm flashcard*.

Ví dụ `map` (dòng 27 cùng file): `courses.value.map((course) => documentService.list(course.id))` — với mỗi khoá học, tạo một Promise gọi API; kết quả là **mảng Promise** đưa vào `Promise.all`.

---

## 11. Vài thứ "ngoài danh sách" nhưng gặp ngay khi đọc code

| Khái niệm | Ý nghĩa | Ví dụ FLTS |
|---|---|---|
| `class ... extends Error` | Tự tạo loại lỗi riêng, mang thêm `status`, `errors` | `services/api.js:4-11` (`ApiError`) |
| `localStorage` | Kho nhỏ trong trình duyệt, còn lại sau khi tắt tab (chỉ lưu chuỗi) | `stores/auth.js:16,22-23` (token), `utils/theme.js:9` (giao diện) |
| `CustomEvent` + `addEventListener` | "Loa phát thanh" để hai nơi xa nhau trong app báo tin cho nhau | `services/api.js:20` phát; `App.vue:27` nghe |
| `Intl.DateTimeFormat` / `Intl.NumberFormat` | Định dạng ngày, số theo ngôn ngữ (`'vi-VN'`) | `utils/formatters.js:15-22`, `:31-39` |
| `Set` / `Map` | Tập hợp không trùng / bảng tra cứu khoá → giá trị | `stores/taskTransitions.js:1-2`, `stores/backgroundTasks.js:20` |
| `try { } catch { }` bọc `JSON.parse` | Dữ liệu hỏng không làm sập app | `stores/auth.js:7-13` |

**Ví dụ `CustomEvent`** (hai nửa của một cơ chế):

```js
// services/api.js:19-21  — nửa "phát"
function reportSessionExpired(hadToken, path) {
  if (hadToken && !path.startsWith('/auth/login')) window.dispatchEvent(new CustomEvent(SESSION_EXPIRED_EVENT))
}
// App.vue:27  — nửa "nghe"
onMounted(() => window.addEventListener(SESSION_EXPIRED_EVENT, onSessionExpired))
```

Vì sao dùng sự kiện? `api.js` là file thuần JS, **không** biết router hay giao diện; nó chỉ "hét" lên "hết phiên rồi!", ai quan tâm (`App.vue`) sẽ tự xử lý. Đây là cách giữ các lớp code độc lập (xem file 03).

---

## Tự kiểm tra

**Câu 1.** `import { initTheme } from './utils/theme'` và `import App from './App.vue'` khác nhau thế nào? Vì sao cái đầu có `{ }`?

**Câu 2.** Trong `stores/auth.js:86`, nếu chưa đăng nhập (`state.user = null`) thì `role` có bằng `undefined`/báo lỗi không? Vì sao?

**Câu 3.** Vì sao `report.summary.average_score ?? '—'` (QuizResultsView.vue:61) tốt hơn `|| '—'` khi điểm có thể bằng 0?

**Câu 4.** Gọi `fetch` tới một URL mà server trả 500. `fetch` có `reject` không? Code FLTS xử lý tình huống đó ở dòng nào của `services/api.js`?

**Câu 5.** Trong khuôn mẫu `try / catch / finally` ở `LoginView.vue:22-43`, vì sao `loading.value = false` đặt trong `finally` mà không đặt cuối `try`?

<details>
<summary>Đáp án</summary>

1. `initTheme` là **named export** (một file có thể export nhiều tên, phải ghi đúng tên trong `{ }`). `App` là **default export** (mỗi file một cái, import tự đặt tên, không có `{ }`).
2. Không lỗi. `?.` dừng lại khi `user` là `null` và trả `undefined`; kết hợp `|| null` nên `role` ra `null`.
3. `??` chỉ thay khi giá trị là `null/undefined`; điểm `0` là giá trị hợp lệ nên vẫn hiện `0`. `||` coi `0` là "falsy" → sẽ hiện nhầm `—`.
4. Không. `fetch` chỉ reject khi lỗi mạng. FLTS tự kiểm tra `if (!response.ok)` ở `services/api.js:41` rồi `throw new ApiError(...)` ở dòng 47.
5. `finally` chạy **dù thành công hay lỗi**. Nếu đặt cuối `try`, khi API lỗi (nhảy vào `catch`) dòng đó bị bỏ qua và nút "đang xử lý" quay mãi.
</details>
