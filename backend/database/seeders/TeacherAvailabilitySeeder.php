<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TeacherAvailabilitySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
    {
        $teachers = User::whereHas('teacherProfile', function ($query) {
            $query->where('approval_status', 'approved');
        })->get();

        foreach ($teachers as $teacher) {
            foreach ([1, 3] as $day) {
                $teacher->teacherAvailabilities()->firstOrCreate(
                    [
                        'day_of_week' => $day,
                        'specific_date' => null,
                        'start_time' => '16:00:00',
                        'end_time' => '20:00:00',
                    ],
                    [
                        'is_available' => true,
                    ]
                );
            }
        }
    }
}
