<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('users', function (Blueprint $table) { $table->json('messaging_blocked_user_ids')->nullable()->after('status'); });
        Schema::table('safety_reports', function (Blueprint $table) {
            $table->foreignId('reporter_id')->nullable()->after('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reported_user_id')->nullable()->after('reporter_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('message_id')->nullable()->after('reported_user_id')->constrained('messages')->restrictOnDelete();
            $table->enum('status', ['pending', 'resolved', 'dismissed'])->default('pending')->after('description');
            $table->text('decision')->nullable()->after('status');
            $table->foreignId('processed_by')->nullable()->after('decision')->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable()->after('created_at');
            $table->index(['reported_user_id', 'status']);
        });
    }
    public function down(): void {
        Schema::table('safety_reports', function (Blueprint $table) { $table->dropForeign(['reporter_id']); $table->dropForeign(['reported_user_id']); $table->dropForeign(['message_id']); $table->dropForeign(['processed_by']); $table->dropIndex(['reported_user_id', 'status']); $table->dropColumn(['reporter_id','reported_user_id','message_id','status','decision','processed_by','updated_at']); });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('messaging_blocked_user_ids'));
    }
};
