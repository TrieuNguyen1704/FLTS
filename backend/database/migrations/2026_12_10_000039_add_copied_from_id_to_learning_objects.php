<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('learning_objects', function (Blueprint $table) {
            // Source of a copy made for another class section; kept null when the source is deleted.
            $table->foreignId('copied_from_id')->nullable()->after('class_section_id')->constrained('learning_objects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('learning_objects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('copied_from_id');
        });
    }
};
