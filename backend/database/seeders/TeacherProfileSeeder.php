<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TeacherProfileSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $teachers = User::where('role', 'teacher')->get();

        foreach ($teachers as $index => $teacher) {
            $profile = $teacher->teacherProfile()->firstOrCreate(
                [],
                [
                    'bio' => 'معلم قرآن كريم متخصص في تعليم أحكام التجويد.',
                    'qualifications' => 'إجازة في تلاوة القرآن الكريم برواية حفص عن عاصم.',
                    'experience_years' => 3 + $index,
                    'identity_document_path' => "demo/teachers/{$teacher->id}/id.pdf",
                    'qualification_documents' => [
                        "demo/teachers/{$teacher->id}/ijazah.pdf",
                    ],
                    'offers_free_trial' => true,
                ]
            );

            if ($profile->wasRecentlyCreated) {
                $profile->approval_status = $index < 2
                    ? 'approved'
                    : 'pending';

                if ($profile->approval_status === 'approved') {
                    $profile->approved_at = now();
                }

                $profile->save();
            }
        }
    }
}
