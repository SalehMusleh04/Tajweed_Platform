<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->foreignId('curriculum_lesson_id')->nullable();
            $table->index(['curriculum_lesson_id', 'topic_id'], 'lessons_curriculum_topic_idx');
            $table->foreign(['curriculum_lesson_id', 'topic_id'])
                ->references(['id', 'topic_id'])
                ->on('curriculum_lessons')
                ->restrictOnDelete()
                ->restrictOnUpdate();
            $table->unique(
                ['teacher_id', 'curriculum_lesson_id', 'duration_minutes'],
                'lessons_teacher_curriculum_duration_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropForeign(['curriculum_lesson_id', 'topic_id']);
        });

        // InnoDB may have replaced the implicit teacher foreign-key index with the new unique index.
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            && ! Schema::hasIndex('lessons', ['teacher_id'])) {
            Schema::table('lessons', function (Blueprint $table) {
                $table->index('teacher_id', 'lessons_teacher_id_foreign');
            });
        }

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropIndex('lessons_curriculum_topic_idx');
            $table->dropUnique('lessons_teacher_curriculum_duration_unique');
            $table->dropColumn('curriculum_lesson_id');
        });
    }
};
