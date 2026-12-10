#!/usr/bin/env bash
# Khôi phục hệ thống production từ thư mục sao lưu do deploy/backup.sh tạo ra.
# Thao tác này GHI ĐÈ toàn bộ cơ sở dữ liệu và volume hiện tại, nên sẽ hỏi xác nhận và sao lưu trạng thái hiện tại trước.
# Restore the production stack from one backup folder made by deploy/backup.sh. This REPLACES the current
# database and volumes, so it asks for confirmation and takes a fresh backup of the current state first.
#   deploy/restore.sh ~/flts-backups/20261205-030000
set -euo pipefail
cd "$(dirname "$0")/.."
SOURCE="${1:?usage: deploy/restore.sh <backup folder>}"
PROJECT=flts-prod
[ -f "$SOURCE/mysql.sql.gz" ] || { echo "No mysql.sql.gz in $SOURCE" >&2; exit 1; }

# Yêu cầu người dùng nhập RESTORE và sao lưu an toàn trạng thái hiện tại trước khi ghi đè
read -r -p "This replaces the production data with $SOURCE. Type RESTORE to continue: " answer
[ "$answer" = "RESTORE" ] || { echo "Cancelled."; exit 1; }

echo "Saving the current state first..."
deploy/backup.sh

# Dừng các dịch vụ ứng dụng, khôi phục từng volume, nạp lại MySQL và khởi động lại stack
deploy/prod.sh stop caddy web api queue-worker generation-worker ai chroma
for volume in document_storage avatar_storage chroma_data ai_cache; do
  [ -f "$SOURCE/${volume}.tar.gz" ] || continue
  docker run --rm -v "${PROJECT}_${volume}:/target" -v "$SOURCE:/backup:ro" alpine:3.20 \
    sh -c "find /target -mindepth 1 -delete && tar xzf /backup/${volume}.tar.gz -C /target"
done
gunzip -c "$SOURCE/mysql.sql.gz" | deploy/prod.sh exec -T mysql sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD"'
deploy/prod.sh up -d
echo "Restored from $SOURCE."
