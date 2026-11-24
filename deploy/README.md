# Deploy FLTS lên VPS

Hướng dẫn đưa FLTS lên một VPS Ubuntu 24.04 (2 vCPU / 4 GB RAM) bằng Docker Compose, có HTTPS tự động.
Bối cảnh và lý do chọn cách này nằm trong `sample_document/Hỏi đáp - Deploy.md` (file không nằm trong git).

## Các file

| File | Dùng để |
|---|---|
| `docker-compose.prod.yml` | Toàn bộ hệ thống production, tên project cố định `flts-prod`: volume riêng, không mở cổng MySQL, Chroma hay AI ra ngoài, tắt debug, không tạo tài khoản demo |
| `deploy/Caddyfile` | Cổng vào duy nhất (80/443); tự xin và gia hạn chứng chỉ HTTPS |
| `deploy/production.env.example` | Mẫu `.env.production`: tên miền, khóa bí mật, mật khẩu, email |
| `deploy/prod.sh` | **Mọi lệnh Docker của production đều chạy qua đây**. Script chặn các lệnh xóa volume |
| `deploy/setup-server.sh` | Chuẩn bị VPS mới: cập nhật, tường lửa, swap 4 GB, Docker, tài khoản `deploy` |
| `deploy/create-admin.sh` | Tạo hoặc đặt lại tài khoản quản trị; mật khẩu gõ tay, không lưu vào file |
| `deploy/backup.sh` | Sao lưu MySQL và các volume, giữ 7 bản gần nhất |
| `deploy/restore.sh` | Khôi phục từ một bản sao lưu. Hỏi xác nhận, và sao lưu trạng thái hiện tại trước khi khôi phục |

## Lần đầu

1. **Trên VPS, chạy bằng root:**
   ```bash
   bash setup-server.sh          # cập nhật, tường lửa 22/80/443, swap, Docker, tài khoản deploy
   ```
   Thử `ssh deploy@<IP>` từ máy anh. Vào được rồi mới chạy `bash setup-server.sh --lock-ssh` (từ đó chỉ đăng nhập bằng khóa, tắt đăng nhập root).
2. **Trỏ tên miền:** tạo bản ghi DNS loại `A` của tên miền về IP của VPS.
3. **Lấy code, chạy bằng tài khoản `deploy`:**
   ```bash
   git clone https://github.com/TrieuNguyen1704/FLTS.git && cd FLTS
   cp deploy/production.env.example .env.production && nano .env.production   # điền giá trị thật
   deploy/prod.sh up -d --build
   deploy/prod.sh ps                                  # mọi dịch vụ phải "healthy" hoặc "running"
   deploy/create-admin.sh admin@<tên miền> "Quản trị FLTS"
   ```
4. Mở `https://<tên miền>` và đăng nhập bằng tài khoản quản trị.
5. **Bật sao lưu hằng ngày:** chạy `crontab -e` rồi thêm dòng
   `0 3 * * * /home/deploy/FLTS/deploy/backup.sh >> /home/deploy/backup.log 2>&1`

## Công việc thường ngày

| Việc | Lệnh |
|---|---|
| Xem trạng thái | `deploy/prod.sh ps` |
| Xem log | `deploy/prod.sh logs -f --tail=100 api` (hoặc `ai`, `queue-worker`, `caddy`) |
| Cập nhật code sau khi merge vào `main` | `git pull && deploy/prod.sh up -d --build` |
| Khởi động lại một dịch vụ | `deploy/prod.sh restart api` |
| Xem RAM | `docker stats --no-stream` |
| Sao lưu ngay | `deploy/backup.sh` |
| Khôi phục | `deploy/restore.sh ~/flts-backups/<thư mục>` |

## Không được làm

- Không chạy `docker compose down -v` và không xóa volume `flts-prod_*`: sẽ mất database, file tải lên và vector.
- Không commit `.env.production`, không gửi nội dung file này qua chat.
- Không cập nhật server trong tuần đóng băng trước buổi bảo vệ, trừ khi sửa lỗi nghiêm trọng.

## Chạy thử trên máy phát triển

Bản production chạy song song với bản đang code mà không đụng dữ liệu của nhau, vì volume là `flts-prod_*` còn bản đang code dùng `flts_*`. Tạo `.env.trial` (bị git bỏ qua) với `SITE_ADDRESS=:80`, `PUBLIC_URL=http://localhost:8090`, `HTTP_PORT=8090`, `HTTPS_PORT=8453` và các khóa tạm, rồi chạy:
```bash
docker compose --env-file .env --env-file .env.trial -f docker-compose.prod.yml up -d --build
```
Mở `http://localhost:8090`. Dừng bằng lệnh tương tự với `stop`, không dùng `down -v`.
Có thể dùng các script với `FLTS_ENV_FILES=".env .env.trial"`. Trên Git Bash của Windows thì thêm `MSYS_NO_PATHCONV=1` trước `deploy/backup.sh` và `deploy/restore.sh`.
