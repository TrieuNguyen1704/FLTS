<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self-registered lecturers wait in "pending" until an Admin approves them (pending -> active).
 * Existing accounts keep their status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_status', ['active', 'suspended', 'pending'])->default('active')->change();
        });
    }

    public function down(): void
    {
        // Not approved yet, so they must not become active by a rollback.
        DB::table('users')->where('account_status', 'pending')->update(['account_status' => 'suspended']);
        Schema::table('users', function (Blueprint $table) {
            $table->enum('account_status', ['active', 'suspended'])->default('active')->change();
        });
    }
};
