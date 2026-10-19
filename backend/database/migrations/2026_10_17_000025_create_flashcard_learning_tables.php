<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('flashcard_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('learning_object_id')->constrained()->cascadeOnDelete();
            $table->string('card_uuid', 100);
            $table->string('content_hash', 64);
            $table->json('fsrs_card')->nullable();
            $table->string('state', 20)->default('new')->index();
            $table->timestamp('due_at')->nullable()->index();
            $table->timestamp('last_review_at')->nullable();
            $table->decimal('stability', 12, 5)->nullable();
            $table->decimal('difficulty', 12, 5)->nullable();
            $table->decimal('retrievability', 8, 5)->nullable();
            $table->unsignedInteger('reps')->default(0);
            $table->unsignedInteger('lapses')->default(0);
            $table->boolean('is_starred')->default(false);
            $table->timestamps();
            $table->unique(['student_id', 'learning_object_id', 'card_uuid'], 'flashcard_student_card_unique');
        });

        Schema::create('flashcard_study_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('learning_object_id')->constrained()->cascadeOnDelete();
            $table->enum('mode', ['browse', 'review', 'learn', 'test']);
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('completed_items')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('flashcard_review_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flashcard_progress_id')->constrained('flashcard_progress')->cascadeOnDelete();
            $table->foreignId('study_session_id')->nullable()->constrained('flashcard_study_sessions')->nullOnDelete();
            $table->uuid('request_id')->unique();
            $table->unsignedTinyInteger('rating');
            $table->json('previous_state')->nullable();
            $table->json('next_state');
            $table->unsignedInteger('review_duration_ms')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();
        });

        Schema::create('flashcard_test_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('learning_object_id')->constrained()->cascadeOnDelete();
            $table->json('settings');
            $table->json('question_snapshot');
            $table->json('answers')->nullable();
            $table->decimal('score', 5, 2)->default(0);
            $table->unsignedInteger('correct_count')->default(0);
            $table->enum('status', ['in_progress', 'completed'])->default('in_progress')->index();
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flashcard_test_attempts');
        Schema::dropIfExists('flashcard_review_logs');
        Schema::dropIfExists('flashcard_study_sessions');
        Schema::dropIfExists('flashcard_progress');
    }
};
