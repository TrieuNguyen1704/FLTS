<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAuditLog extends Model
{
    protected $fillable = [
        'admin_id', 'target_user_id', 'action', 'before_values', 'after_values',
        'ip_address', 'user_agent',
    ];

    /** Khai báo ép kiểu dữ liệu cho các thuộc tính của bản ghi kiểm toán. */
    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
        ];
    }

    /** Quan hệ tới quản trị viên đã thực hiện hành động. */
    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    /** Quan hệ tới người dùng bị tác động bởi hành động quản trị. */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
