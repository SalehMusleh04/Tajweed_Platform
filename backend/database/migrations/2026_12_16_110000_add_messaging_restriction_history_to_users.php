<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('messaging_restriction_history')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback would remove messaging moderation history.');
    }
};
