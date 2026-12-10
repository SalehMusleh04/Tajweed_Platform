<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Review;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $bookings = Booking::with('lesson')
            ->where('status', 'completed')
            ->get();

        foreach ($bookings as $booking) {
            if (Review::where('booking_id', $booking->id)->exists()) {
                continue;
            }

            $review = new Review();

            $review->booking_id = $booking->id;
            $review->reviewer_id = $booking->booked_by_id;
            $review->teacher_id = $booking->lesson->teacher_id;
            $review->rating = 5;
            $review->comment = 'معلم ممتاز وشرحه واضح ومفيد.';

            $review->save();
        }
    }
}
