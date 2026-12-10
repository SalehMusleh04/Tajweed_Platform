<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\BookingService;
use Illuminate\Console\Command;

class AutoCompleteBookings extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bookings:auto-complete';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Complete bookings after the dispute period';

    /**
     * Execute the console command.
     */
    public function handle(BookingService $bookingService): int
    {
        $count = 0;
        $failed = 0;

        Booking::where('status', 'awaiting_approval')
            ->whereNotNull('teacher_confirmed_at')
            ->where('teacher_confirmed_at', '<=', now()->subHours(24))
            ->where('ends_at', '<=', now())
            ->chunkById(100, function ($bookings) use (
                $bookingService,
                &$count,
                &$failed
            ) {
                foreach ($bookings as $booking) {
                    try {
                        $bookingService->complete($booking);
                        $count++;
                    } catch (Throwable $exception) {
                        report($exception);

                        $failed++;

                        $this->warn(
                            "Booking {$booking->id} could not be completed."
                        );
                    }
                }
            });

        $this->info("$count bookings completed successfully.");

        if ($failed > 0) {
            $this->error("$failed bookings failed.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
