<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('started_at');
            $table->json('draft_answers')->nullable()->after('expires_at');
            $table->boolean('auto_submitted')->default(false)->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn(['expires_at', 'draft_answers', 'auto_submitted']);
        });
    }
};
