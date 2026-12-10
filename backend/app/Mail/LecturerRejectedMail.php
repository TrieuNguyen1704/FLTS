<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Sent when an Admin rejects a self-registered lecturer (pending -> suspended/rejected). */
class LecturerRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Khởi tạo mailable thông báo từ chối đăng ký tài khoản giảng viên kèm lý do (nếu có).
     */
    public function __construct(public User $user, public string $reason = '')
    {
    }

    /**
     * Xây dựng nội dung HTML cho email thông báo từ chối phê duyệt tài khoản giảng viên.
     */
    public function build(): self
    {
        $reasonBlock = trim($this->reason) !== ''
            ? '<p><strong>Lý do:</strong> '.nl2br(e($this->reason)).'</p>'
            : '';

        $html = '<p>Xin chào <strong>'.e($this->user->name).'</strong>,</p>'
            .'<p>Yêu cầu đăng ký tài khoản giảng viên của bạn trên hệ thống <strong>FLTS</strong> chưa được phê duyệt.</p>'
            .$reasonBlock
            .'<p>Nếu bạn cho rằng đây là nhầm lẫn, vui lòng liên hệ quản trị viên để được hỗ trợ.</p>';

        return $this->subject('Thông báo về đăng ký tài khoản giảng viên FLTS')
            ->html($html);
    }
}
