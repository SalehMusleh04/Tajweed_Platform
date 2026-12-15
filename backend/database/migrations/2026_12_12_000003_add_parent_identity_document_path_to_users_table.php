<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('parent_identity_document_path')->nullable());
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('parent_identity_document_path')->exists()) {
            throw new RuntimeException('Rollback would discard parent document references.');
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('parent_identity_document_path'));
    }
};
