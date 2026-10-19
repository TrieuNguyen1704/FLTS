<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('flashcard_test_attempts', function (Blueprint $table) {
            $table->json('draft_answers')->nullable()->after('question_snapshot');
            $table->boolean('auto_submitted')->default(false)->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('flashcard_test_attempts', function (Blueprint $table) {
            $table->dropColumn(['draft_answers', 'auto_submitted']);
        });
    }
};
