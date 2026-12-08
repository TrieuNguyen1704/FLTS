# Chuẩn định dạng tài liệu FLTS (C1SE.32)

> Trích ngày 25/11/2026 từ `docs/reference/C1SE32-Proposal_FLTS_ver1.1.docx`, chỉ lấy phần Proposal (bìa → mục 10.1 AI Use Disclosure). Các phần gộp phía sau (AI Tools Declaration, Team Declaration…) **không** dùng làm chuẩn.
> Số liệu đo trực tiếp trong file Word (styles.xml, numbering.xml, header/footer). Chỗ nào Proposal tự mâu thuẫn, chuẩn dưới đây chọn cách dùng nhiều nhất và ghi rõ ở mục 12.

---

## 1. Trang và lề

| Thuộc tính | Giá trị |
|---|---|
| Khổ giấy | A4 (21,0 × 29,7 cm), dọc |
| Lề trên / dưới | 2,0 cm |
| Lề trái | **3,5 cm** (chừa gáy đóng) |
| Lề phải | 2,0 cm |
| Khoảng cách header / footer tới mép | 1,27 cm |

## 2. Font chung

- **Times New Roman** cho toàn bộ tài liệu (bìa, heading, nội dung, bảng, header/footer). Không dùng Calibri.
- Cỡ chữ nội dung: **13 pt**. Style Normal mặc định là 12 pt, nên mọi đoạn phải đặt 13 pt (qua style riêng ở mục 6–8).
- Màu chữ: đen (`000000`). Không dùng chữ màu.

## 3. Thứ tự các phần

1. **Trang bìa** (mục 4).
2. Trang mới → **PROJECT INFORMATION**.
3. Ngắt trang → **DOCUMENT APPROVALS**.
4. Ngắt trang → **DOCUMENT NAME** rồi **REVISION HISTORY** ngay bên dưới, chung một trang (theo template). Bảng DOCUMENT NAME 2 cột × 5 dòng: Tên tài liệu / Tác giả / Vai trò / Ngày / Tên file (bản EN: Document Title / Author(s) / Role / Date / File name). Tài liệu nào cũng phải có bảng này.
5. Ngắt trang → **TABLE OF CONTENT**.

**Quy tắc (03/12/2026):** PROJECT INFORMATION, DOCUMENT APPROVALS và REVISION HISTORY mỗi phần nằm trên **một trang riêng**; riêng bảng DOCUMENT NAME đứng chung trang với REVISION HISTORY (ở trên nó).

**SRS (03/12/2026):** SRS không còn là tài liệu phải nộp. Không đưa SRS vào bảng tài liệu tham chiếu, phụ lục hay nội dung của bất kỳ tài liệu nào, và không dùng mã yêu cầu `NFR-…` của SRS. Ngưỡng chất lượng cần nêu thì ghi thẳng con số.
6. **Section break (Next Page)** → nội dung chính, bắt đầu từ "1. Introduction".

Phần 1–5 thuộc section 1: **không có footer**. Nội dung chính thuộc section 2, có footer (mục 10).

## 4. Trang bìa

Tất cả căn giữa, giãn dòng 1,5, **in đậm**:

| Dòng | Cỡ chữ |
|---|---|
| Logo Duy Tan University (ảnh, căn giữa) | |
| International School | 14 pt |
| Capstone Project 1 | 20 pt |
| CMU-SE 450 | 13 pt |
| C1SE.32 | 13 pt |
| *(dòng trống)* | |
| Tên tài liệu, ví dụ **Project Proposal** | 20 pt |
| Version x.y | 12 pt |
| Date: September 3rd, 2026 | 12 pt |
| *(dòng trống)* | |
| FLTS: A RAG-Based Learning Content Generation Platform for Flipped Learning | 16 pt |
| *(dòng trống)* | |
| Submitted by | 13 pt |
| Nguyen, Truong Cong Trieu / Khoa, Tra Van Minh / Hung, Le The Khanh / Vuong, Dang Trung (mỗi người một dòng) | 13 pt |
| *(dòng trống)* | |
| Approved by | 13 pt |
| MSc Huy, Truong Dinh | 13 pt |

Khối ký duyệt cuối bìa, **căn trái**, 13 pt:
- `Proposal Review Panel Representative:` (đậm), dòng trống, rồi `Name⇥⇥⇥⇥⇥Signature⇥⇥⇥⇥Date` (thường).
- `Capstone Project 1- Mentor:` (đậm), dòng trống, rồi dòng `Name … Signature … Date` như trên.

Tên người viết theo thứ tự **Họ tên tiếng Anh: "Tên, Họ Đệm"** (ví dụ "Nguyen, Truong Cong Trieu").

**Khung viền trang bìa** (lấy đúng theo Proposal VI):
- Page Border kiểu **Box**: cạnh trên và trái nét *thin-thick small gap*, cạnh dưới và phải nét *thick-thin small gap*, dày **3 pt**, màu Automatic.
- **Apply to: This section – First page only**: chỉ trang bìa có khung.
- **Measure from: Text**, khoảng cách tới chữ: trên 1 pt, trái 4 pt, dưới 1 pt, phải 4 pt. Khung ôm sát khung chữ, **không** đo từ mép giấy (Measure from: Edge of page làm khung lệch ra sát mép trang).
- Bỏ chọn **Surround header** và **Surround footer**.
- Logo Duy Tan University rộng **5,24 cm** (cao 1,55 cm), không chạm cạnh trên của khung.

## 5. Các trang đầu (front matter)

### 5.1 PROJECT INFORMATION
- Tiêu đề "PROJECT INFORMATION": 13 pt, đậm, căn giữa.
- Bảng 13 hàng × 4 cột, rộng đúng khung chữ 15,5 cm (8782 twips), thụt 0, không lấn lề. Cột: Nhãn 3,0 | Name 3,0 | Email 6,7 | Tel 2,75 cm (1710 | 1712 | 3800 | 1560 twips); tên thành viên được xuống dòng, email và số điện thoại giữ 1 dòng.
- Viền ô: đơn, **0,25 pt, đen**. Nền trắng. Cột đầu (nhãn) **in đậm**. Chữ 13 pt, căn giữa theo chiều dọc.
- Các hàng: Project acronym · Project Title · Start Date / End Date · Lead Institution · Project Mentor · Scrum master / Project Leader & contact details · Partner Organization · Project Web URL · Team members (Name | Email | Tel) · 4 hàng thành viên (Mã SV | Tên | Email | SĐT).

### 5.2 DOCUMENT APPROVALS
- Bắt đầu trang mới. Tiêu đề 16 pt, đậm, căn giữa, giãn dòng 1,15.
- Câu dẫn "The following signatures are required for approval of this document." 13 pt, căn giữa.
- Bảng 3 cột (Tên / Student ID / Vai trò | Signature | Date), căn giữa trang, rộng khoảng 15,5 cm.
- Viền **0,5 pt màu xanh nhạt `8EAADB`**. Không tô nền. Chữ 13 pt, căn giữa.

### 5.3 REVISION HISTORY
- Tiêu đề 13 pt, đậm, căn giữa (style Title, đặt cỡ 13 pt).
- Bảng 4 cột theo đúng thứ tự: **Version | Date | Comments | Author**. Căn giữa trang, rộng khoảng 14,7 cm.
- Dòng tiêu đề: nền xám **`A6A6A6`**, chữ đậm, **lặp lại ở đầu mỗi trang**. Viền đen 0,5 pt.

### 5.4 TABLE OF CONTENT
- Bắt đầu trang mới. Tiêu đề "TABLE OF CONTENT" căn giữa.
- Mục lục là trường tự động `TOC \h \z \t "C1,1,C2,2,C3,3"`: chỉ lấy 3 cấp từ các style C1, C2, C3 (mục 6). Không dùng `\o "1-3"`, vì tùy chọn này kéo cả các đề mục Heading 1/2/3 của phần phụ lục gộp phía sau vào mục lục chính.
- Thụt lề: cấp 1 sát lề, cấp 2 0,42 cm, cấp 3 0,85 cm. Dấu chấm dẫn tới số trang canh phải ở 16 cm.
- **Cỡ chữ mọi dòng mục lục là 12 pt** (đặt ở style "TOC 1", "TOC 2", "TOC 3"), áp dụng cho cả mục lục chính, danh mục bảng, danh mục hình và mục lục phụ lục. Không định dạng trực tiếp trên từng dòng, vì F9 sẽ dựng lại theo style.
- Trước khi xuất file: chọn tất cả rồi nhấn **F9** để cập nhật số trang.

## 6. Heading (đề mục)

Đề mục dùng **3 style riêng C1, C2, C3**, không dùng Heading 1/2/3 của Word. Mục lục được dựng từ chính các style này.

| Cấp | Style | Ví dụ | Định dạng |
|---|---|---|---|
| 1 | **C1** | `1. Introduction` | 13 pt, **đậm**, đen, căn trái, giãn dòng 1,5 |
| 2 | **C2** | `1.1. Purpose of Document` | giống C1 |
| 3 | **C3** | `6.2.3. Scrum Process` | giống C1 |

- **Số mục gõ tay**, không dùng đánh số tự động. Mỗi cấp kết thúc bằng dấu chấm: `1.`, `1.1.`, `6.2.1.`.
- Ba cấp cùng cỡ và cùng kiểu chữ; phân biệt cấp chỉ bằng số mục.
- Không thêm khoảng cách trước/sau đoạn.

## 7. Đoạn văn nội dung (style **111**)

- 13 pt, thường, **căn đều hai bên (Justify)**.
- **Thụt dòng đầu 0,51 cm** (288 twips).
- Giãn dòng **1,5** (`line=360`), không thêm khoảng cách trước/sau.

## 8. Danh sách

| Loại | Style | Ký hiệu | Thụt lề | Định dạng |
|---|---|---|---|---|
| Danh sách ý chính trong mục | **132** | `-` | trái 1,27 cm, treo 0,63 cm | 13 pt, **bỏ đậm** (style mặc định đậm, phải tắt), căn đều, giãn dòng 1,5, cách trước và sau 6 pt |
| Danh sách theo nhóm (ví dụ chức năng từng vai trò) | **13333** cấp 2 | `o` | trái 2,54 cm, treo 0,63 cm | 13 pt, căn đều, giãn dòng 1,5 |
| Dòng tên nhóm của danh sách trên | Normal | không ký hiệu, ví dụ `Lecturer:` | sát lề | 13 pt, **đậm**, giãn dòng 1,5 |
| Phụ lục đính kèm | List Bullet | `•` | trái 0,63 cm | 13 pt, giãn dòng 1,5, cách sau 2 pt |

## 9. Bảng biểu

**Chú thích bảng (đặt phía TRÊN bảng):**
- Căn giữa, 13 pt, giãn dòng 1,5.
- Phần "**Table N.**" in đậm, phần tên bảng in nghiêng: `Table 1.` *Comparison of AI-assisted learning systems*.
- Số bảng gõ tay, đánh liên tục trong toàn tài liệu (Table 1, 2, 3…).

**Thân bảng:**
- Viền đơn **0,5 pt đen** ở mọi cạnh và đường kẻ trong (style Table Grid).
- **Dòng tiêu đề: nền xám `A6A6A6`, chữ đậm, căn giữa.** Với bảng dài, bật "Repeat as header row".
- Chữ trong bảng: **13 pt**, Times New Roman.
- Ô số thứ tự, ngày, mã: căn giữa. Ô mô tả dài: căn đều (Justify). Căn giữa theo chiều dọc với ô ngắn.
- Bảng căn giữa, **không vượt khung chữ** (rộng tối đa 15,5 cm = 8782 twips, thụt 0). Bảng nhiều cột thì thu hẹp cột theo tỉ lệ và cho chữ xuống dòng, không lấn ra lề.

**Đoạn giải thích dưới bảng** (ví dụ bảng chi phí):
- Dòng dẫn `- The explanation for the table` (phần "-" đậm).
- Các dòng giải thích: 13 pt, căn đều, thụt trái 0,05 cm, treo 0,15 cm, cách sau 6 pt.

## 10. Header và footer

**Header** (áp dụng cho mọi tài liệu từ 02/12/2026; mọi trang trừ trang bìa và phần phụ lục gộp phía sau):
- Một dòng, Times New Roman **11 pt, in nghiêng, màu xám `808080`**, không in đậm, không kẻ đường dưới.
- Bên trái: `FLTS – Capstone Project 1`.
- Bên phải (tab phải đặt đúng mép phải khung chữ, khoảng 15,5 cm): `C1SE.32 · <Tên tài liệu>`, ví dụ `C1SE.32 · Project Proposal`, `C1SE.32 · Project Plan`. Tên tài liệu lấy đúng như trên trang bìa, viết hoa chữ đầu mỗi từ.
- Dấu nối bên trái là gạch ngang dài `–`; dấu phân cách bên phải là chấm giữa `·`.
- Thay hẳn header cũ dạng `PROJECT PROPOSAL | International School Capstone 1 – 2026`.

**Footer** (chỉ từ phần nội dung chính trở đi):
- Một đường kẻ ngang **0,25 pt phía trên** footer.
- Bên trái: `Flipped-Learning Team` (13 pt).
- Bên phải (tab phải ở 16 cm): `Page X of Y`, cỡ 11 pt; **X và Y in đậm**. X là trường `PAGE`; Y là `PAGEREF _FltsEnd` trỏ tới bookmark `_FltsEnd` đặt ở đoạn cuối tài liệu, để Y chỉ đếm trang nội dung (không dùng `NUMPAGES` vì nó đếm cả bìa và front matter).

## 11. Hình, tài liệu tham khảo

**Hình:**
- Ảnh căn giữa, rộng tối đa khung chữ (~15,5 cm), giữ tỉ lệ.
- Chú thích đặt **phía DƯỚI hình**, căn giữa, 13 pt: "**Figure N.**" đậm, tên hình nghiêng (*Context Diagram*). Số hình gõ tay, đánh liên tục.

**Tài liệu tham khảo (mục References):**
- Chuẩn **IEEE**: `[1] P. Lewis et al., “Title,” in *Venue*, vol. 33, pp. 9459–9474, 2020.`
- 13 pt, giãn dòng 1,5, **thụt treo 1,6 cm** (số `[n]` nằm ngoài, các dòng sau thẳng hàng với chữ).
- Tên sách, hội nghị, `et al` in nghiêng. Nguồn web có `[Online]. Available: <URL>`.

## 12. Chỗ Proposal tự lệch nhau (chuẩn hóa khi làm tài liệu mới)

| Điểm lệch trong Proposal | Chuẩn áp dụng |
|---|---|
| Table 1 có dòng tiêu đề nền `CFCFCF`, các bảng khác `A6A6A6` | Dùng **`A6A6A6`** |
| Chú thích bảng khi dùng style 111, khi dùng C1/C2 (làm chú thích lọt vào mục lục) | Dùng **Normal/111, không dùng C1/C2/C3** cho chú thích |
| Một số dòng ở mục 4.2 không căn đều | Căn đều mọi đoạn văn và gạch đầu dòng |
| Style "toc 1" để căn giữa | Nếu mục lục trông lệch, đổi "toc 1" về căn trái; cỡ chữ giữ 12 pt |
| Số bảng, số hình gõ tay | Giữ gõ tay cho đồng bộ với Proposal. Nếu dùng Insert Caption thì phải chọn đúng nhãn "Table"/"Figure" và nhấn F9 trước khi xuất |

## 13. Áp dụng cho tài liệu tiếng Việt

- Giữ nguyên font, cỡ chữ, lề, bảng màu, header, footer như trên (header giữ tiếng Anh).
- Tiêu đề các trang đầu giữ **tiếng Anh in hoa** (PROJECT INFORMATION, DOCUMENT APPROVALS, REVISION HISTORY, TABLE OF CONTENT) để cả bộ tài liệu đồng bộ.
- Nhãn chú thích: chọn **một** cách cho cả tài liệu, "Table/Figure" hoặc "Bảng/Hình", không trộn.
- Footer giữ `Flipped-Learning Team` và `Page X of Y`.

## 14. Checklist trước khi nộp

- [ ] Lề 2 / 2 / 3,5 / 2 cm, khổ A4.
- [ ] Toàn bộ Times New Roman; nội dung 13 pt.
- [ ] Bìa đủ dòng, đúng cỡ chữ, tên dạng "Tên, Họ Đệm".
- [ ] Khung viền bìa: đo từ chữ (Measure from: Text), chỉ trang đầu, không bao header/footer; logo rộng 5,24 cm.
- [ ] Project Information, Document Approvals (viền `8EAADB`), Revision History (Version | Date | Comments | Author), mỗi phần một trang riêng; DOCUMENT NAME có mặt và nằm chung trang, ngay trên Revision History.
- [ ] Không nhắc SRS hay mã `NFR-…` ở bất kỳ đâu.
- [ ] Footer "Page X of Y": Y bằng số trang nội dung, không tính bìa và front matter.
- [ ] Heading dùng C1/C2/C3, số gõ tay kết thúc bằng dấu chấm.
- [ ] Đoạn văn style 111: căn đều, thụt đầu 0,51 cm, giãn 1,5.
- [ ] Bảng: chú thích ở trên, tiêu đề nền `A6A6A6` đậm, viền đen 0,5 pt, chữ 13 pt; mọi bảng (kể cả Project Information) nằm trong khung chữ, không tràn lề.
- [ ] Hình: chú thích ở dưới, "Figure N." đậm + tên nghiêng.
- [ ] Header "FLTS – Capstone Project 1" | "C1SE.32 · <Tên tài liệu>" (11 pt, nghiêng, xám), không có trên trang bìa.
- [ ] Footer có kẻ trên, "Flipped-Learning Team" và "Page X of Y"; front matter không có footer.
- [ ] Project Information điền đủ: Project acronym dạng "FLTS – Flipped Learning Teaching System", mã sinh viên của cả 4 thành viên.
- [ ] Mục lục, danh mục bảng, danh mục hình: chữ 12 pt ở mọi cấp.
- [ ] Đã nhấn F9 cập nhật mục lục và số trang.
