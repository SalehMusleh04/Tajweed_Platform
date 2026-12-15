<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\User;
use Carbon\Carbon;
use DB;
use Illuminate\Database\Seeder;

class BookingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $parents = User::where('role', 'parent')->get();

        $teachers = User::whereHas('teacherProfile', function ($query) {
            $query->where('approval_status', 'approved');
        })->get();

        if ($teachers->isEmpty()) {
            return;
        }

        foreach ($parents as $index => $parent) {
            $student = $parent->children()->first();
            $subscription = $parent->subscriptions()
                ->where('status', 'active')
                ->first();

            $teacher = $teachers[$index % $teachers->count()];
            $lesson = $teacher->lessons()->withActiveCurriculum()->first();

            if (!$student || !$subscription || !$lesson) {
                continue;
            }

            $slots = [
                [
                    'start' => Carbon::now('Asia/Amman')
                        ->previous(Carbon::MONDAY)
                        ->setTime(17, 0)
                        ->utc(),
                    'status' => 'completed',
                ],
                [
                    'start' => Carbon::now('Asia/Amman')
                        ->next(Carbon::MONDAY)
                        ->setTime(17, 0)
                        ->utc(),
                    'status' => 'reserved',
                ],
            ];

            foreach ($slots as $slot) {
                DB::transaction(function () use (
                    $parent, $student, $subscription, $lesson, $slot
                ) {
                    $exists = Booking::where('student_id', $student->id)
                        ->where('lesson_id', $lesson->id)
                        ->where('starts_at', $slot['start'])
                        ->exists();

                    if ($exists) {
                        return;
                    }

                    $booking = new Booking();

                    $booking->booked_by_id = $parent->id;
                    $booking->student_id = $student->id;
                    $booking->lesson_id = $lesson->id;
                    $booking->subscription_id = $subscription->id;
                    $booking->starts_at = $slot['start'];
                    $booking->ends_at = $slot['start']->copy()
                        ->addMinutes($lesson->duration_minutes);
                    $booking->price_credits = $lesson->price_credits;
                    $booking->status = $slot['status'];
                    $booking->is_trial = false;

                    if ($slot['status'] === 'completed') {
                        $booking->teacher_confirmed_at =
                            $slot['start']->copy()->subDay();

                        $booking->completed_at = $booking->ends_at;
                        $booking->meeting_url =
                            'https://example.com/demo-meeting';
                    }

                    $booking->save();

                    $column = $slot['status'] === 'completed'
                        ? 'credits_used'
                        : 'credits_reserved';

                    $subscription->increment(
                        $column,
                        $lesson->price_credits
                    );
                });
            }
        }
    }
}
