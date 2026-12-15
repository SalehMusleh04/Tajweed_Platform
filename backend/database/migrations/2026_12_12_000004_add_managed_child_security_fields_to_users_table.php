<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('child_access_version')->nullable();
            $table->timestamp('child_independent_at')->nullable();
            $table->text('child_transition')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('child_access_version')->orWhereNotNull('child_independent_at')
            ->orWhereNotNull('child_transition')->exists()) {
            throw new RuntimeException('Rollback would discard child access or transition data.');
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'child_access_version', 'child_independent_at', 'child_transition',
        ]));
    }
};
