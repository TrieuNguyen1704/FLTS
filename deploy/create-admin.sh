#!/usr/bin/env bash
# Tạo mới hoặc đặt lại tài khoản quản trị viên (admin) trên hệ thống production.
# Mật khẩu được nhập trực tiếp từ bàn phím và không lưu vào tệp hay lịch sử shell.
# Create (or reset) an administrator on the production stack. The password is typed here and never
# stored in a file or in shell history.
#   deploy/create-admin.sh admin@your-domain "Tên quản trị"
set -euo pipefail
cd "$(dirname "$0")/.."
EMAIL="${1:?usage: deploy/create-admin.sh <email> [name]}"
NAME="${2:-FLTS Admin}"
read -r -s -p "Password for $EMAIL (12+ characters, letters and digits): " PASSWORD; echo
[ ${#PASSWORD} -ge 12 ] || { echo "Password too short." >&2; exit 1; }

# Khởi tạo Laravel trong container api để tạo hoặc cập nhật tài khoản admin
deploy/prod.sh exec -T -e ADMIN_EMAIL="$EMAIL" -e ADMIN_NAME="$NAME" -e ADMIN_PASSWORD="$PASSWORD" api php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$user = App\Models\User::updateOrCreate(
    ["email" => getenv("ADMIN_EMAIL")],
    ["name" => getenv("ADMIN_NAME"), "role" => "admin", "password" => Illuminate\Support\Facades\Hash::make(getenv("ADMIN_PASSWORD"))]
);
echo "Admin ready: {$user->email} (id {$user->id})\n";
'
