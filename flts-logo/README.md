# FLTS logo (Phương án B · Sách tri thức)

Bộ nhận diện cho FLTS – Flipped Learning Teaching System.

## Files

| File | Dùng cho |
|---|---|
| `svg/flts-logo-horizontal.svg` | Logo ngang (biểu tượng + chữ), trên nền sáng: header web, báo cáo, slide |
| `svg/flts-logo-horizontal-white.svg` | Logo ngang trên nền tối (navbar tối, trang bìa tối) |
| `svg/flts-icon.svg` | Biểu tượng đơn, nền trong suốt, trên nền sáng |
| `svg/flts-icon-white.svg` | Biểu tượng đơn trên nền tối |
| `svg/flts-app-icon.svg` | Biểu tượng ô vuông bo góc (avatar, app icon) |
| `favicon.ico` | Favicon trình duyệt (16/32/48 px) |
| `png/flts-app-icon-180.png` | `apple-touch-icon` |
| `png/flts-app-icon-192.png`, `-512.png` | PWA manifest icons |
| `png/*@4x.png` | Bản PNG cho Word/PowerPoint |

Chữ trong SVG đã chuyển thành đường vẽ (font Space Grotesk), không cần cài font.

## Màu

- Màu chính (teal): `#0F766E`
- Màu nhấn (mint): `#5EEAD4`
- Màu chữ (ink): `#141A2E`
- Chữ phụ: `#4A5163`

## Gợi ý tích hợp web

```html
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/logo/flts-icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/logo/flts-app-icon-180.png">
<meta name="theme-color" content="#0F766E">
```

Đặt `favicon.ico` ở thư mục public gốc, các file khác trong `public/logo/`.
Giữ khoảng trống quanh logo tối thiểu bằng 1/4 chiều cao biểu tượng; không kéo méo, không đổi màu ngoài bảng trên.
