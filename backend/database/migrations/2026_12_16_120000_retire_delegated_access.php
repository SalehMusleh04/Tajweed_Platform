<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('users')->whereNotNull('parent_identity_document_path')->orWhereNotNull('child_transition')->exists()) {
            throw new RuntimeException('Review stored documents or unfinished account transitions before retiring access.');
        }
        // Keep historic identities and their foreign keys.
        DB::transaction(function (): void {
            $retired = DB::table('users')->where('role', 'parent');
            DB::table('sessions')->whereIn('user_id', (clone $retired)->select('id'))->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', (new \App\Models\User)->getMorphClass())
                ->whereIn('tokenable_id', (clone $retired)->select('id'))->delete();
            DB::table('users')->where('role', 'parent')->where('status', 'active')->update(['status' => 'inactive']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'parent_pin', 'child_access_version', 'child_transition', 'parent_identity_document_path',
        ]));
    }

    public function down(): void
    {
        // Retired credentials must never be reactivated by a schema rollback.
        Schema::table('users', function (Blueprint $table) {
            $table->string('parent_pin')->nullable();
            $table->uuid('child_access_version')->nullable();
            $table->text('child_transition')->nullable();
            $table->string('parent_identity_document_path')->nullable();
        });
    }
};
