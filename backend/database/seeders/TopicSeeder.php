<?php

namespace Database\Seeders;

use App\Models\Topic;
use Illuminate\Database\Seeder;

class TopicSeeder extends Seeder
{
    public function run(): void
    {
        $topics = [
            [
                'name' => 'أحكام النون الساكنة والتنوين',
                'description' => 'تعلم الإظهار والإدغام والإقلاب والإخفاء.',
                'level' => 'تكميلي',
            ],
            [
                'name' => 'أحكام الميم الساكنة',
                'description' => 'تعلم الإظهار الشفوي والإدغام الشفوي والإخفاء الشفوي.',
                'level' => 'تكميلي',
            ],
            [
                'name' => 'أحكام المدود',
                'description' => 'التعرف على المد الطبيعي والمدود الفرعية.',
                'level' => 'تكميلي',
            ],
            [
                'name' => 'مخارج الحروف وصفاتها',
                'description' => 'تعلم النطق الصحيح للحروف العربية وصفاتها.',
                'level' => 'تأسيسي',
            ],
            [
                'name' => 'الوقف والابتداء',
                'description' => 'تعلم قواعد الوقف والابتداء أثناء تلاوة القرآن الكريم.',
                'level' => 'متقدم',
            ],
        ];

        foreach ($topics as $topic) {
            Topic::updateOrCreate(
                ['name' => $topic['name']],
                [
                    'description' => $topic['description'],
                    'level' => $topic['level'],
                    'is_active' => true,
                ]
            );
        }
    }
}