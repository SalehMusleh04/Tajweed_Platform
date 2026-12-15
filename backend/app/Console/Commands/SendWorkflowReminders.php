<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Subscription;
use App\Services\WorkflowNotifications;
use App\Services\LearningProgress;
use Illuminate\Console\Command;

class SendWorkflowReminders extends Command
{
    protected $signature = 'notifications:remind';
    protected $description = 'Send database reminders for upcoming lessons and subscription expiry';

    public function handle(WorkflowNotifications $notifications): int
    {
        $now = now()->toImmutable();
        Booking::where('status', 'confirmed')->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addMinutes(30))->with(['lesson:id,teacher_id', 'subscription:id,owner_id'])->eachById(
                fn (Booking $booking) => $notifications->booking($booking, 'booking.reminder', 'موعد الدرس قريب',
                    'يبدأ الدرس خلال 30 دقيقة أو أقل.', $booking->starts_at->toISOString())
            );
        LearningProgress::attended(Booking::query(), ['awaiting_approval', 'completed'])
            ->whereBetween('teacher_confirmed_at', [$now->subDay(), $now->subHours(2)])
            ->whereDoesntHave('lessonProgress')->with('lesson:id,teacher_id')->eachById(
                fn (Booking $booking) => $notifications->send([$booking->lesson->teacher_id], 'progress.reminder',
                    'تذكير بتقرير التعلّم', 'يمكنك إضافة تقرير تعلّم للدرس الذي حضره الطالب.', 'booking', $booking->id, 'missing-report')
            );
        Subscription::where('status', 'active')->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $now->addDays(3))->eachById(
                function (Subscription $subscription) use ($notifications): void {
                    $owner = $subscription->owner;
                    $recipients = $subscription->payments()->where('status','succeeded')->pluck('payer_id')->all();
                    if ($owner && !$owner->isManagedChild() && !$owner->isMinorStudent()) $recipients[] = $owner->id;
                    $notifications->send($recipients, 'subscription.expiring',
                        'اشتراكك يوشك على الانتهاء', 'ينتهي اشتراكك خلال ثلاثة أيام أو أقل.',
                        'subscription', $subscription->id, $subscription->expires_at->toISOString());
                }
            );

        return self::SUCCESS;
    }
}
