<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('learning_object_versions', 'title')) {
            Schema::table('learning_object_versions', function (Blueprint $table) {
                $table->string('title')->nullable()->after('version_number');
                $table->text('description')->nullable()->after('title');
                $table->string('change_type', 24)->default('generated')->after('generation_params');
            });
        }

        if (!Schema::hasColumn('learning_objects', 'published_version_id')) {
            Schema::table('learning_objects', function (Blueprint $table) {
                $table->foreignId('published_version_id')->nullable()->after('published_at')
                    ->constrained('learning_object_versions')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('quizzes', 'learning_object_version_id')) {
            // MySQL needs another index to support the existing FK before its unique index can be removed.
            Schema::table('quizzes', fn (Blueprint $table) => $table->index('learning_object_id', 'quizzes_learning_object_id_index'));
            Schema::table('quizzes', fn (Blueprint $table) => $table->dropUnique(['learning_object_id']));
            Schema::table('quizzes', function (Blueprint $table) {
                $table->foreignId('learning_object_version_id')->nullable()->after('learning_object_id')
                    ->constrained('learning_object_versions')->nullOnDelete();
                $table->unique('learning_object_version_id');
            });
        }

        // Backfill metadata without replacing any existing content or attempt history.
        DB::table('learning_object_versions')->orderBy('id')->get()->each(function ($version) {
            $object = DB::table('learning_objects')->find($version->learning_object_id);
            if (!$object) return;
            DB::table('learning_object_versions')->where('id', $version->id)->update([
                'title' => $object->title,
                'description' => $object->description,
            ]);
        });

        DB::table('quizzes')->orderBy('id')->get()->each(function ($quiz) {
            $version = DB::table('learning_object_versions')
                ->where('learning_object_id', $quiz->learning_object_id)
                ->orderByDesc('version_number')->first();
            if ($version) {
                DB::table('quizzes')->where('id', $quiz->id)->update(['learning_object_version_id' => $version->id]);
            }
        });

        DB::table('learning_objects')->where('status', 'published')->orderBy('id')->get()->each(function ($object) {
            $version = DB::table('learning_object_versions')
                ->where('learning_object_id', $object->id)->orderByDesc('version_number')->first();
            if ($version) {
                DB::table('learning_objects')->where('id', $object->id)->update(['published_version_id' => $version->id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropUnique(['learning_object_version_id']);
            $table->dropForeign(['learning_object_version_id']);
            $table->dropColumn('learning_object_version_id');
            $table->unique('learning_object_id');
        });
        Schema::table('learning_objects', function (Blueprint $table) {
            $table->dropForeign(['published_version_id']);
            $table->dropColumn('published_version_id');
        });
        Schema::table('learning_object_versions', function (Blueprint $table) {
            $table->dropColumn(['title', 'description', 'change_type']);
        });
    }
};
