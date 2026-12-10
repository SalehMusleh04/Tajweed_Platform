<?php

namespace Database\Seeders;

use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Seeder;

class LessonSeeder extends Seeder
{
    public function run(): void
    {
        $topic = Topic::where('name', 'أحكام المدود')
            ->firstOrFail();

        $teachers = User::whereHas('teacherProfile', function ($query) {
            $query->where('approval_status', 'approved');
        })->get();

        foreach ($teachers as $teacher) {
            $teacher->lessons()->updateOrCreate(
                ['title' => 'تعلم أحكام المدود'],
                [
                    'topic_id' => $topic->id,
                    'description' => 'شرح المد الطبيعي والمدود الفرعية مع تطبيقات عملية.',
                    'duration_minutes' => 30,
                    'price_credits' => 5,
                    'is_active' => true,
                    'status' => 'approved',
                    'rejection_reason' => null,
                ]
            );

            $teacher->lessons()->updateOrCreate(
                ['title' => 'التطبيق العملي على أحكام المدود'],
                [
                    'topic_id' => $topic->id,
                    'description' => 'تدريبات عملية لتحسين التلاوة وتطبيق أحكام المدود.',
                    'duration_minutes' => 60,
                    'price_credits' => 10,
                    'is_active' => true,
                    'status' => 'pending',
                    'rejection_reason' => null,
                ]
            );

            $teacher->lessons()->updateOrCreate(
                ['title' => 'مراجعة أحكام المدود'],
                [
                    'topic_id' => $topic->id,
                    'description' => 'مراجعة عامة لأحكام المدود.',
                    'duration_minutes' => 45,
                    'price_credits' => 7.5,
                    'is_active' => true,
                    'status' => 'rejected',
                    'rejection_reason' => 'يرجى توضيح أهداف الدرس ومحتواه بشكل أفضل.',
                ]
            );
        }
    }
}