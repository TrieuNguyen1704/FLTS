<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profiles and class ranking (R1, R3).
 *
 * users.avatar_path: file name of the resized avatar in storage/app/avatars (random, served publicly).
 * users.profile: {bio, links: [{label, url}], ranking_anonymous} — one JSON column instead of one
 * column per optional field. class_sections.ranking_enabled: the lecturer can hide the leaderboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path', 80)->nullable()->after('role');
            $table->json('profile')->nullable()->after('avatar_path');
        });
        Schema::table('class_sections', function (Blueprint $table) {
            $table->boolean('ranking_enabled')->default(true)->after('is_enrollment_open');
        });
    }

    public function down(): void
    {
        Schema::table('class_sections', function (Blueprint $table) {
            $table->dropColumn('ranking_enabled');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['avatar_path', 'profile']);
        });
    }
};
