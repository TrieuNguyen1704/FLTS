<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teaching calendar (L1–L3): the sessions of a class section and the learning objects students prepare
 * before each one (flipped classroom). The preparation deadline is the session start.
 *
 * series_id groups sessions created together as a weekly series, so "this and following" edits work.
 * chapters: [{document_id, section_id, title}] chosen for the session, used to pre-fill generation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_section_id')->constrained('class_sections')->cascadeOnDelete();
            $table->uuid('series_id')->nullable()->index();
            $table->string('title', 160);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('location', 160)->nullable();
            $table->string('meeting_url', 255)->nullable();
            $table->text('notes')->nullable();
            $table->json('chapters')->nullable();
            $table->enum('status', ['scheduled', 'cancelled'])->default('scheduled');
            $table->timestamps();
            $table->index(['class_section_id', 'starts_at']);
        });
        Schema::create('class_session_learning_objects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('learning_object_id')->constrained('learning_objects')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['class_session_id', 'learning_object_id'], 'class_session_learning_object_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_session_learning_objects');
        Schema::dropIfExists('class_sessions');
    }
};
