<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hierarchical chunking (đoạn con – mục cha – tóm tắt mục).
 *
 * Additive only: every new column is nullable, so runs processed before H1 (flat chunks, no
 * summaries) stay readable and nothing is backfilled or deleted.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('document_sections', function (Blueprint $table) {
            // Words the section owns before its first subsection (its own text, not its subtree).
            $table->unsignedInteger('content_word_count')->nullable()->after('confidence');
            $table->text('summary')->nullable()->after('content_word_count');
            // SHA-256 of the summary instruction, i.e. of the section text the summary was made from.
            $table->char('summary_hash', 64)->nullable()->after('summary');
            $table->string('summary_source', 16)->nullable()->after('summary_hash');
            // Key points cite real child chunk vector IDs of this run.
            $table->json('summary_key_points')->nullable()->after('summary_source');
            $table->string('summary_vector_id', 191)->nullable()->after('summary_key_points');
        });

        Schema::table('document_chunks', function (Blueprint $table) {
            // NULL for legacy flat chunks, "child" for hierarchical leaf chunks. The parent section is
            // the existing document_section_id link.
            $table->string('node_type', 32)->nullable()->after('chunking_strategy');
        });
    }

    public function down(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropColumn('node_type');
        });

        Schema::table('document_sections', function (Blueprint $table) {
            $table->dropColumn([
                'content_word_count', 'summary', 'summary_hash', 'summary_source',
                'summary_key_points', 'summary_vector_id',
            ]);
        });
    }
};
