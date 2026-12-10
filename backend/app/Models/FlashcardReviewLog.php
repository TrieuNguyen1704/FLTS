<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FlashcardReviewLog extends Model
{
    protected $fillable = ['flashcard_progress_id', 'study_session_id', 'request_id', 'rating', 'previous_state', 'next_state', 'review_duration_ms', 'reviewed_at'];
    /** Khai báo ép kiểu dữ liệu trạng thái trước/sau và thời điểm ôn tập. */
    protected function casts(): array { return ['previous_state' => 'array', 'next_state' => 'array', 'reviewed_at' => 'datetime']; }

    /** Quan hệ tới bản ghi tiến độ flashcard gắn với lượt ôn tập này. */
    public function progress(): BelongsTo { return $this->belongsTo(FlashcardProgress::class, 'flashcard_progress_id'); }
}
