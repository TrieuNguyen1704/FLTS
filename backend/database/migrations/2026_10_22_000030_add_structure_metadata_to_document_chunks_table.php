<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            // These optional fields keep legacy chunks readable while allowing newly processed
            // documents to preserve the source structure needed for reliable neighbouring retrieval.
            $table->string('source_start', 160)->nullable()->after('source_locator');
            $table->string('source_end', 160)->nullable()->after('source_start');
            $table->unsignedInteger('page_start')->nullable()->after('source_end');
            $table->unsignedInteger('page_end')->nullable()->after('page_start');
            $table->string('section_title')->nullable()->after('page_end');
            $table->json('heading_path')->nullable()->after('section_title');
            $table->string('chunking_strategy', 64)->nullable()->after('heading_path');
        });
    }

    public function down(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropColumn([
                'source_start', 'source_end', 'page_start', 'page_end',
                'section_title', 'heading_path', 'chunking_strategy',
            ]);
        });
    }
};
