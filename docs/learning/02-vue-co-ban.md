# 02 — Vue cơ bản qua code FLTS

> **Bạn sẽ học được gì:** đọc hiểu một file `.vue` hoàn chỉnh: cấu trúc SFC, template syntax (`v-if`, `v-for`, `:`, `@`, `v-model`), dữ liệu phản ứng (`ref`, `reactive`, `computed`, `watch`), vòng đời (`onMounted`…), props/emits, slot, composable; và biết **được sửa gì / không được sửa gì** khi duyệt code redesign.
> **Cần đọc trước:** `01-javascript-can-biet.md` (nhất là `async/await`, destructuring, `?.`).
> **Quy ước đường dẫn:** mọi `file:dòng` tính từ `frontend/src/`.
> **Ví dụ xuyên suốt:** `views/LoginView.vue` (màn đăng nhập) và `views/LecturerDashboardView.vue` (màn tổng quan giảng viên).

---

## 1. Vue là gì? (bằng ví dụ đời thường)

- **Vue** là thư viện JS dùng để dựng giao diện web. Bạn mô tả *"giao diện trông thế nào với dữ liệu này"*, Vue tự cập nhật màn hình khi dữ liệu đổi. Không cần tự gọi `document.getElementById(...).textContent = ...`.
- **Component (thành phần):** một mảnh giao diện tái sử dụng, như **khối Lego**. Nút bấm, ô nhập, hộp thoại, cả một trang — đều là component. Component lớn được ghép từ component nhỏ.
- **Phản ứng (reactivity):** giống **bảng tính Excel** — ô `C1 = A1 + B1`; đổi `A1` thì `C1` tự đổi. Trong Vue, "ô" là biến `ref`/`reactive`, "công thức" là template hoặc `computed`.
- **SPA (Single Page Application — ứng dụng một trang):** trình duyệt chỉ tải trang HTML **một lần**; sau đó chuyển "trang" bằng cách thay component ở giữa màn hình, không tải lại cả trang. FLTS đúng là SPA (`main.js:12` mount app vào `#app`; `router` đổi view).

---

## 2. Cấu trúc một file `.vue` — SFC (Single-File Component)

Một file `.vue` gói **3 phần** vào một chỗ:

| Phần | Việc | Ai được sửa trong đợt redesign? |
|---|---|---|
| `<script setup>` | Logic: dữ liệu, hàm, gọi API | **Không** (luật 1 trong `CLAUDE.md`) |
| `<template>` | Khung HTML + chỉ thị Vue | **Được** (giữ nguyên mọi binding) |
| `<style scoped>` | CSS chỉ áp cho component này | **Được** (dùng token) |

**Ví dụ nhỏ nhất — `components/BaseInput.vue` (24 dòng):**

```vue
<script setup>                                     <!-- dòng 1 -->
import { useId } from 'vue'
defineProps({ modelValue: { type: String, default: '' }, label: { type: String, required: true }, /*...*/ })
defineEmits(['update:modelValue'])
const id = useId()
</script>

<template>                                         <!-- dòng 18 -->
  <div class="field">
    <label class="field__label" :for="id">{{ label }} <em v-if="required" aria-hidden="true">*</em></label>
    <input :id="id" :value="modelValue" :type="type" @input="$emit('update:modelValue', $event.target.value)" />
    <p v-if="error" :id="`${id}-error`" class="field__error">{{ error }}</p>
  </div>
</template>
```

(Đã rút gọn bớt thuộc tính; bản đầy đủ ở `BaseInput.vue:1-24`. Component này **không có** `<style>` — CSS của nó nằm ở `assets/main.css`.)

Ghi nhớ: **`<script setup>`** là cú pháp gọn của Vue 3 — mọi biến/hàm/`import` khai báo ở cấp cao nhất **tự động dùng được trong `<template>`**, không cần `return`.

---

## 3. Cú pháp trong `<template>`

### 3.1. `{{ }}` — in giá trị ra màn hình
`{{ label }}` (`BaseInput.vue:20`), `{{ course.name }}`, `{{ displayStatus }}`. Vue tự **escape** (chống chèn HTML độc) — đây là lý do FLTS an toàn trước XSS (xem file 06).

### 3.2. `v-if` / `v-else-if` / `v-else` — hiện/ẩn có điều kiện
```vue
<!-- components/AppState.vue:17-19 -->
<PhCircleNotch v-if="type === 'loading'" :size="22" weight="bold" class="spinner" />
<PhWarningCircle v-else-if="type === 'error'" :size="22" />
<PhTray v-else :size="22" />
```
Đọc: loading → vòng quay; error → icon cảnh báo; còn lại (rỗng) → icon khay trống. `v-if` **thêm/gỡ hẳn** phần tử khỏi trang (khác `display:none`).

Mẫu gặp ở hầu hết view — ba trạng thái **loading / lỗi / dữ liệu** (`views/CourseDetailView.vue:496-511`): `<AppState v-if="loading" …/>` → `<AppState v-else-if="error" …/>` → `<template v-else>…</template>`.

### 3.3. `v-for` + `:key` — lặp danh sách
```vue
<!-- components/AppSidebar.vue:85 -->
<RouterLink v-for="item in navigation" :key="item.label" :to="item.to" class="sidebar__link">
```
`:key` phải là giá trị **duy nhất và ổn định** (id, label) để Vue biết phần tử nào là phần tử nào khi danh sách đổi. Nếu bỏ `:key` Vue cảnh báo và có thể cập nhật sai.

Ví dụ khác: `views/LecturerDashboardView.vue:63` — `v-for="index in 4"` vẽ 4 ô "skeleton" khi đang tải; `:138` — lặp `CourseCard` theo `recentCourses`.

### 3.4. `:` (`v-bind`) — gán giá trị JS vào thuộc tính
Dấu `:` ở đầu nghĩa là "giá trị là **biểu thức JS**, không phải chuỗi cố định".

| Viết | Nghĩa |
|---|---|
| `class="button"` | chuỗi cố định |
| `:class="\`button--${variant}\`"` | class tính từ biến (`components/BaseButton.vue:11`) |
| `:class="{ 'app-shell--nav-open': navOpen }"` | **dạng object**: có class khi điều kiện đúng (`layouts/AppShell.vue:14`) |
| `:class="[\`task-card--${task.status}\`, { 'task-card--active': task.is_active }]"` | **dạng mảng** trộn cả hai (`components/BackgroundTaskCenter.vue:108`) |
| `:disabled="loading \|\| disabled"` | bật/tắt thuộc tính (`BaseButton.vue:11`) |
| `:to="{ name: 'course-detail', params: { id: course.id } }"` | truyền object (`LecturerDashboardView.vue:139`) |

> **Với redesign:** `:class` động là chỗ **giữ nguyên**; bạn thêm class tĩnh mới bên cạnh, không xoá phần `:class`.

### 3.5. `@` (`v-on`) — bắt sự kiện
```vue
<!-- views/LoginView.vue:71 -->
<form @submit.prevent="submit">
```
`@submit` = khi form gửi; **`.prevent`** = gọi `event.preventDefault()` (chặn trình duyệt tải lại trang). Các "modifier" hay gặp:

| Viết | Nghĩa | Ví dụ |
|---|---|---|
| `@click="..."` | bấm chuột | `LoginView.vue:97` |
| `@submit.prevent` | gửi form, chặn tải lại | `LoginView.vue:71` |
| `@click.self` | chỉ khi bấm **chính phần tử này**, không phải con | `AppModal.vue:78` (bấm nền mờ để đóng) |
| `@click.stop` | không cho sự kiện "nổi" lên phần tử cha | `FileDropzone.vue:73` |
| `@keydown.esc` | phím Esc | `AppShell.vue:14` |

---

## 4. Dữ liệu phản ứng: `ref`, `reactive`, `computed`, `watch`

### 4.1. `ref` — hộp chứa **một giá trị**
```js
// views/LoginView.vue:13-14
const error = ref('')
const loading = ref(false)
```
- Trong `<script>`: đọc/ghi qua **`.value`** (`loading.value = true`, `error.value = ''` — `LoginView.vue:23,28`).
- Trong `<template>`: **không cần** `.value` (Vue tự mở hộp): `v-if="error"`, `:loading="loading"` (`LoginView.vue:87,89`).

### 4.2. `reactive` — hộp chứa **một object**
```js
// views/LoginView.vue:12
const form = reactive({ email: String(route.query.email || ''), password: '' })
```
Đọc/ghi trực tiếp `form.email = ...` (`LoginView.vue:17`), **không** có `.value`. Phù hợp cho form nhiều trường.

**Bẫy hay gặp (rất hay gây nhầm khi đọc store của FLTS):** `ref` nằm **ngay trên cùng** của `<script setup>` thì template tự mở hộp. Nhưng `authStore` là một **object thường** chứa các `computed` bên trong (`stores/auth.js:82-92`) nên template vẫn phải viết `.value`:

```vue
<!-- components/AppTopbar.vue:69 -->
<strong>{{ authStore.user.value?.name }}</strong>
```

### 4.3. `computed` — giá trị **tự tính lại** từ giá trị khác (như công thức Excel)
```js
// views/LecturerDashboardView.vue:19
const recentCourses = computed(() => courses.value.slice(0, 3))   // 3 khoá đầu tiên
```
Khi `courses` đổi, `recentCourses` **tự cập nhật**; nếu `courses` không đổi thì dùng lại kết quả cũ (không tính lại). Ví dụ khác: `components/AppModal.vue:20` (`open`), `components/StatusBadge.vue:6-19` (dịch mã trạng thái sang tiếng Việt), `views/CourseDetailView.vue:67-77` (lọc học liệu theo lớp).

`computed` có thể **ghi được** (get/set): `views/CourseDetailView.vue:124-127` — `processDialogOpen` đọc từ `processTargets.length > 0`, và khi modal đóng (`set(false)`) thì xoá `processTargets`. Nhờ đó dùng được `v-model="processDialogOpen"` (dòng 1012).

### 4.4. `watch` — "khi X đổi thì làm việc Y" (tác dụng phụ)
```js
// layouts/AppShell.vue:10
watch(() => route.fullPath, () => { navOpen.value = false })
```
Đọc: mỗi khi địa chỉ trang đổi → tự đóng menu mobile. Khác `computed`: `watch` không trả giá trị, nó **làm việc** (đóng menu, gọi API…).

Các biến thể có trong code:
- Theo dõi **getter** `() => route.params.id` + `{ immediate: true }` (chạy ngay lần đầu): `views/ProfileView.vue:39` → `watch(() => route.params.id, load, { immediate: true })`.
- Theo dõi **nhiều nguồn** bằng mảng: `views/RankingView.vue:79` → `watch([sectionId, period], loadBoard)`.
- Theo dõi **store**: `views/CourseDetailView.vue:276-284` — khi tác vụ nền của khoá này đổi trạng thái thì tải lại danh sách tài liệu.

---

## 5. Vòng đời (lifecycle) — Vue gọi code của bạn đúng lúc

Component có "đời người": **sinh ra → hiện lên → cập nhật → biến mất**. Bạn "móc" (hook) code vào các thời điểm đó:

| Hook | Khi nào | Ví dụ FLTS |
|---|---|---|
| `onMounted` | component vừa **hiện** trên trang | `views/LecturerDashboardView.vue:41` → `onMounted(loadDashboard)` (mở trang là tải dữ liệu) |
| `onBeforeUnmount` / `onUnmounted` | sắp/đã **biến mất** | `App.vue:28` gỡ listener; `components/BackgroundTaskCenter.vue:15-17` dừng polling |

**Quy tắc vàng "ai gắn thì phải gỡ":** `App.vue:27-28`

```js
onMounted(() => window.addEventListener(SESSION_EXPIRED_EVENT, onSessionExpired))
onBeforeUnmount(() => window.removeEventListener(SESSION_EXPIRED_EVENT, onSessionExpired))
```
Nếu không gỡ, listener còn sót lại sau khi component biến mất (gọi là *memory leak* — rò rỉ bộ nhớ).

```mermaid
flowchart TD
    A[Component được tạo: chạy script setup] --> B[Vue dựng template thành HTML]
    B --> C[Hiện lên trang: onMounted]
    C --> D{Dữ liệu ref hoặc reactive đổi?}
    D -- có --> E[Vue cập nhật phần HTML bị ảnh hưởng, chạy watch]
    E --> D
    D -- không, người dùng rời trang --> F[onBeforeUnmount: dọn dẹp]
    F --> G[Component bị gỡ khỏi trang]
```

**Cách đọc sơ đồ này:** đi từ trên xuống. Vòng lặp giữa `D` và `E` là phần "phản ứng": mỗi lần dữ liệu đổi, Vue chỉ vẽ lại **đúng phần cần đổi**. Hook `onMounted` nằm ở bước `C` (nơi hay gọi API tải dữ liệu lần đầu), `onBeforeUnmount` ở bước `F` (nơi gỡ listener, dừng timer).

---

## 6. Props và emits — cách component cha và con nói chuyện

**Quy tắc: dữ liệu đi XUỐNG bằng props, sự kiện đi LÊN bằng emit.**
So sánh: cha là **quản lý**, con là **nhân viên**. Quản lý *giao việc* (props) cho nhân viên; nhân viên không tự sửa giao việc đó, chỉ *báo cáo lên* (emit) khi xong, quản lý tự quyết.

### Props (cha → con)
```js
// components/AppState.vue:5-10
defineProps({
  type: { type: String, default: 'empty' },
  title: { type: String, required: true },
  message: { type: String, required: true },
  actionLabel: String,
})
```
Cha dùng (`views/LecturerDashboardView.vue:145-151`):
```vue
<AppState v-else title="Chưa có khóa học nào" message="Hãy tạo khóa học đầu tiên..." action-label="Tạo khóa học" @action="router.push({ name: 'course-management' })" />
```
Chú ý: khai báo `actionLabel` (camelCase) nhưng viết `action-label` (kebab-case) trong template — Vue tự đổi.

### Emits (con → cha)
```js
// components/AppState.vue:11 và :25
defineEmits(['action'])
// <BaseButton v-if="actionLabel" variant="secondary" @click="$emit('action')">
```
Con phát tín hiệu `action`; cha lắng nghe bằng `@action="..."`.

### Một ví dụ ba tầng — menu mobile của `AppShell`

```vue
<!-- layouts/AppShell.vue:14-18 -->
<div class="app-shell" :class="{ 'app-shell--nav-open': navOpen }" @keydown.esc="navOpen = false">
  <AppSidebar @close="navOpen = false" />
  ...
  <AppTopbar :nav-open="navOpen" @toggle-nav="navOpen = !navOpen" />
```

```mermaid
flowchart TD
    Shell["AppShell<br/>giữ biến navOpen"]
    Side["AppSidebar<br/>phát sự kiện close"]
    Top["AppTopbar<br/>nhận prop navOpen<br/>phát sự kiện toggle-nav"]
    Shell -- "không truyền prop" --> Side
    Side -- "emit close" --> Shell
    Shell -- "prop nav-open" --> Top
    Top -- "emit toggle-nav" --> Shell
```

**Cách đọc sơ đồ này:** mũi tên **đi xuống** (từ `AppShell` ra con) là **props** — dữ liệu. Mũi tên **đi lên** (con về `AppShell`) là **emit** — tín hiệu. `navOpen` chỉ **một chỗ sở hữu** (`AppShell`, `layouts/AppShell.vue:8`); hai con không tự sửa nó, chỉ xin cha sửa. Khi redesign sidebar/topbar, bạn đổi giao diện nhưng **không đổi** prop `navOpen` hay emit `close`/`toggle-nav` (luật: không sửa props/emits).

---

## 7. `v-model` — ràng buộc hai chiều

**Bản chất:** `v-model` chỉ là **đường tắt** cho "đưa giá trị xuống + nghe sự kiện đưa giá trị lên".

**Trên ô `<input>` thường:** `<input v-model="searchQuery">` (`views/CourseDetailView.vue:664`) = `:value="searchQuery"` + `@input="searchQuery = $event.target.value"`.

**Trên component tự viết — `BaseInput`** (kiểu truyền thống `modelValue` + `update:modelValue`):

```vue
<!-- components/BaseInput.vue:21 : bên trong component -->
<input :value="modelValue" @input="$emit('update:modelValue', $event.target.value)" />

<!-- views/LoginView.vue:72-78 : nơi dùng -->
<BaseInput v-model="form.email" label="Địa chỉ Email" type="email" required />
```
`v-model="form.email"` ở cha **tương đương** `:model-value="form.email" @update:model-value="form.email = $event"`. Gõ vào ô → `BaseInput` emit → `form.email` đổi → `BaseInput` nhận prop mới → ô hiển thị giá trị mới.

**Các kiểu `v-model` có trong dự án:**

| Kiểu | Ví dụ | Giá trị nhận được |
|---|---|---|
| Text | `CourseDetailView.vue:664` | chuỗi |
| Checkbox đơn | `AccountView.vue:183` | `true`/`false` |
| Checkbox gom vào **mảng** | `CourseDetailView.vue:710` (`v-model="selectedDocumentIds"` + `:value="doc.id"`) | mảng các id đã tick |
| Radio | `CourseDetailView.vue:1033` | giá trị `value` của nút được chọn |
| Trên **component** | `LoginView.vue:73`, `AppModal` ở `CourseDetailView.vue:1065` | tuỳ component |

**`v-model` trên `AppModal`** — hơi đặc biệt vì modal nhận cả boolean lẫn object (`components/AppModal.vue:9`):

```vue
<!-- views/CourseDetailView.vue:997-998 -->
<AppModal v-model="documentToDelete" ...>   <!-- documentToDelete là object tài liệu cần xoá, hoặc null -->
```
Truthy (có object) → modal mở; đóng modal thì modal emit `false` (`AppModal.vue:27`) → cha gán `documentToDelete = false`. Thủ thuật gọn: một biến vừa là "cờ mở" vừa là "bản ghi đang xử lý".

**`defineModel` (cú pháp mới, Vue 3.4+):** `components/BaseSelect.vue:16` — `const [model, modifiers] = defineModel({...})`. Hiện `BaseSelect`/`BaseTextarea`/`StatusChip`/`PageHeader` là component mới tạo ở GĐ3 và **chưa view nào dùng** (sẽ được áp dụng ở GĐ4). `BaseInput` vẫn dùng kiểu cũ.

---

## 8. Slot — "khe cắm" để cha nhét nội dung vào con

**So sánh:** slot như **khung ảnh**: component là khung, slot là chỗ để cha đặt ảnh.

**Slot mặc định:**
```vue
<!-- components/BaseButton.vue:11-14 -->
<button ...>
  <span v-if="loading" class="button__spinner" aria-hidden="true" />
  <slot />      <!-- chữ/icon cha truyền vào hiện ở đây -->
</button>

<!-- nơi dùng: views/LoginView.vue:89-91 -->
<BaseButton type="submit" :loading="loading" class="button--full">Đăng nhập vào FLTS</BaseButton>
```
Ví dụ cùng kiểu: `AppModal.vue:84` (`<div class="modal__body"><slot /></div>`), `AppShell.vue:19` (`<main><slot /></main>`), `CourseCard.vue:30` (chân thẻ — dùng ở `LecturerDashboardView.vue:138-142`).

**Slot có tên + nội dung dự phòng** (`components/PageHeader.vue:7-10`):
```vue
<h1><slot name="title">{{ title }}</slot></h1>
<p v-if="description || $slots.description"><slot name="description">{{ description }}</slot></p>
<div v-if="$slots.actions" class="page-heading__actions"><slot name="actions" /></div>
```
Cha có thể truyền `#title`, `#description`, `#actions`; nếu không truyền thì dùng prop `title`/`description` làm nội dung dự phòng. `$slots.actions` cho biết cha **có truyền** slot đó hay không.

**Thuộc tính "rơi xuống" (fallthrough):** `<BaseButton class="button--full">` — `class` không nằm trong props nên Vue tự gắn vào phần tử gốc `<button>`. Đó là lý do bạn thêm được class từ nơi dùng mà không sửa `BaseButton`. (`BaseSelect.vue:5` tắt hành vi này bằng `inheritAttrs: false` rồi tự gắn `v-bind="$attrs"` vào `<select>` ở dòng 40.)

**`<RouterView v-slot="{ Component }">`** (`App.vue:32`): router "đưa" component của trang hiện tại qua slot, và `App.vue` quyết định bọc nó trong `AppShell` hay không (`:33-36`).

---

## 9. `Teleport`, `Transition`, và component động

- **`<Teleport to="body">`** (`components/AppModal.vue:77`): "dịch chuyển" HTML của modal ra thẳng `<body>` để nó luôn nằm trên cùng, không bị CSS của cha cắt.
- **`<Transition name="toast">`** (`components/AppToast.vue:8`): Vue tự thêm class `toast-enter-active`… để bạn viết hiệu ứng CSS khi phần tử vào/ra.
- **`<component :is="...">`** (`AppSidebar.vue:87`, `App.vue:34`): hiện component **do biến chọn** — như `icons[item.icon]` chọn đúng icon theo từng mục menu.

---

## 10. Composable — gói logic dùng chung

**Composable** là một hàm tên bắt đầu bằng `use…` đóng gói `ref/computed/watch/lifecycle` để nhiều component dùng lại. Giống **bộ dụng cụ** có thể mượn.

| Composable | Làm gì | Nơi dùng |
|---|---|---|
| `useClassSections(courseId)` — `composables/useClassSections.js:30` | Tải danh sách lớp học phần, nhớ lựa chọn trong `localStorage` | `CourseDetailView.vue:27-33` |
| `useDocumentSettings()` — `composables/useDocumentSettings.js:9` | Lấy giới hạn tải tệp từ API, chỉ gọi 1 lần | `CourseDetailView.vue:34` |
| `useUnsavedChanges(form, object)` — `composables/useUnsavedChanges.js:15` | Cảnh báo "có thay đổi chưa lưu" khi rời trang | `QuizEditorView.vue:23` |
| `useId()` — của Vue | Sinh id duy nhất để nối `<label for>` với `<input id>` | `BaseInput.vue:15` |

Mẫu dùng (`CourseDetailView.vue:27-33`) đã giải thích ở file 01 (mục 4d). Composable thuộc phần **logic** → **không sửa** khi redesign.

---

## 11. Router cơ bản (chuyển trang trong SPA)

| Công cụ | Làm gì | Ví dụ |
|---|---|---|
| `<RouterLink :to="...">` | Thẻ liên kết **không tải lại trang** | `LoginView.vue:103`, `LecturerDashboardView.vue:134` |
| `useRoute()` | Đọc thông tin trang hiện tại (`route.params`, `route.query`, `route.meta`) | `LoginView.vue:11`; `ProfileView.vue:30` (`route.params.id`) |
| `useRouter()` | Ra lệnh chuyển trang (`router.push`, `router.replace`) | `LoginView.vue:37`, `CourseDetailView.vue:53` |

- `params` là phần trong đường dẫn (`/lecturer/courses/:id`), `query` là phần sau `?` (`?tab=documents`).
- Danh sách route và "người gác cổng" `beforeEach` nằm ở `router/index.js:33-85`; sẽ phân tích kỹ ở `04-luong-he-thong.md`.

---

## 12. Đọc trọn một view: `LoginView.vue` từng khối

```text
LoginView.vue (127 dòng)
├─ <script setup>  dòng 1-44
│   ├─ import (3-8)                  → lấy component, store, router
│   ├─ useRouter / useRoute (10-11)  → công cụ chuyển trang & đọc URL
│   ├─ reactive form (12)            → email/password
│   ├─ ref error, loading (13-14)    → trạng thái giao diện
│   ├─ fillDemo (16-20)              → nút điền nhanh tài khoản demo
│   └─ submit (22-43)                → kiểm tra → gọi authStore.login → chuyển trang
├─ <template>      dòng 46-108
│   ├─ form @submit.prevent (71)
│   ├─ BaseInput v-model ×2 (72-85)
│   ├─ <p v-if="error" role="alert"> (87)
│   └─ BaseButton :loading (89)
└─ <style scoped>  dòng 110-…
```

**Chuỗi gọi từ nút bấm đến server** (sẽ vẽ thành sơ đồ ở file 04):
`submit()` (`LoginView.vue:22`) → `authStore.login` (`stores/auth.js:49`) → `authService.login` (`services/authService.js:5`) → `apiRequest` (`services/api.js:23`) → `fetch`.

---

## 13. Dành cho người duyệt redesign

### 13.1. Được sửa / không được sửa
| Được sửa | Không được sửa |
|---|---|
| Thẻ HTML, class tĩnh trong `<template>` | `<script setup>` (logic, `import` nghiệp vụ) |
| `<style>` và token trong `main.css` | `defineProps`, `defineEmits` |
| Thứ tự/bố cục các phần tử | Nội dung `services/`, `stores/`, `router/`, `composables/` |

(Ngoại lệ đã duyệt NL-01…NL-04 nằm trong `docs/redesign/00-workflow.md`.)

### 13.2. Checklist 8 binding phải còn nguyên sau khi đổi template
Khi xem diff của một `.vue`, kiểm tra **mỗi thứ dưới đây trước và sau là như nhau**:

1. `v-if` / `v-else-if` / `v-else` / `v-show`
2. `v-for` **và** `:key`
3. `v-model` (kể cả trên component)
4. `@sự-kiện` và modifier (`.prevent`, `.self`, `.stop`)
5. `:thuộc-tính` (kể cả `:class` động, `:disabled`, `:to`)
6. `ref="..."` (template ref — script có thể đang dùng, ví dụ `FileDropzone.vue:56`)
7. `<slot>` / `#tên-slot` (đừng bỏ slot mà cha đang truyền vào)
8. Nội dung `{{ }}` (biến và hàm gọi trong đó)

**Mẹo đọc diff:** nếu dòng bị xoá có chứa `v-`, `:`, `@` hoặc `{{`, hãy tìm dòng tương ứng ở phần thêm vào. Nếu không thấy, rất có thể đã mất binding.

---

## Tự kiểm tra

**Câu 1.** Trong `<script setup>` bạn viết `loading.value = true` còn trong `<template>` bạn viết `:loading="loading"`. Vì sao khác nhau? Và tại sao `AppTopbar.vue:69` lại phải viết `authStore.user.value?.name` trong template?

**Câu 2.** Vì sao `v-for` phải đi kèm `:key`? Cho ví dụ `v-for` có `:key` trong `AppSidebar.vue`.

**Câu 3.** `AppShell` giữ biến `navOpen`; `AppSidebar` muốn đóng menu. Con có được sửa trực tiếp `navOpen` không? Con làm gì? Dòng nào của `AppShell.vue` đón tín hiệu?

**Câu 4.** `<BaseInput v-model="form.email" ... />` thực chất tương đương hai thứ gì? Chỉ ra dòng trong `BaseInput.vue` cho từng nửa.

**Câu 5.** Bạn đang sửa template của một view và thấy dòng `<BaseButton :loading="saving" @click="save">`. Bạn muốn đổi thành thẻ `<button class="btn-new">`. Có được không? Nếu được thì cần giữ gì?

<details>
<summary>Đáp án</summary>

1. Trong `<script>`, `ref` là một "hộp" nên phải mở bằng `.value`. Trong `<template>`, Vue tự mở hộp **với `ref` khai báo ở cấp cao của `<script setup>`**. `authStore` là một **object thường** (`stores/auth.js:82`) chứa các `computed` bên trong, Vue không mở hộp lồng trong object, nên template vẫn cần `.value`.
2. `:key` giúp Vue nhận biết phần tử nào ứng với dữ liệu nào khi danh sách thêm/xoá/đổi thứ tự, tránh cập nhật nhầm. Ví dụ: `AppSidebar.vue:85` → `v-for="item in navigation" :key="item.label"`.
3. **Không** — con không sửa biến của cha. Con **emit** `close` (`AppSidebar.vue:79` → `$emit('close')`); cha đón ở `AppShell.vue:15` → `@close="navOpen = false"`.
4. Tương đương `:model-value="form.email"` (nửa đưa giá trị xuống → `BaseInput.vue:21` dùng `:value="modelValue"`) **và** `@update:model-value="form.email = $event"` (nửa đưa giá trị lên → `BaseInput.vue:21` dùng `@input="$emit('update:modelValue', ...)"`).
5. Đổi thẻ thì được (đổi giao diện), nhưng phải giữ **cả hai binding**: `@click="save"` (hành vi) và trạng thái `saving` (nếu bỏ `:loading`, nút mất spinner/chặn bấm đúp; cần thay bằng `:disabled="saving"` hoặc giữ `BaseButton`). Cách an toàn nhất theo luật "tái sử dụng trước": giữ `BaseButton` và chỉ đổi `variant`/class.
</details>
