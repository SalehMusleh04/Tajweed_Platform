<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Lesson;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function __construct(private BookingSchedule $schedule, private BookingAccess $access) {}

    public function reserve(User $actor, int $student, int $lessonId, CarbonImmutable $start,
        ?int $subscriptionId, bool $trial, ?array $review = null): Booking
    {
        $teacher = Lesson::findOrFail($lessonId)->teacher_id;
        return DB::transaction(function () use ($actor,$student,$lessonId,$start,$subscriptionId,$trial,$teacher,$review): Booking {
            $bookingStudent = $this->access->lock($actor,$student,$teacher);
            if ($review !== null) {
                abort_if($actor->id !== $student, 403);
                $fields = [$lessonId, $subscriptionId, $start->utc()->toIso8601String(),
                    $trial ? '0.00' : bcadd($review['expected_price'], '0', 2), $trial ? 30 : (int) $review['expected_duration']];
                if ($trial) $fields[] = true;
                $fingerprint = hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
                $prior = Booking::where('booked_by_id', $actor->id)->where('paid_request_id', $review['request_id'])->first();
                if ($prior) {
                    abort_unless(hash_equals($prior->paid_request_fingerprint, $fingerprint), 409, 'request_mismatch');
                    return $prior;
                }
            }
            // Independent students can also reserve through the account route.
            // An authorized retry above only reads an existing receipt.
            if ($actor->id === $student) {
                abort_unless($bookingStudent->hasVerifiedEmail(), 403, 'email_required');
            }
            $subscription = $trial ? null : Subscription::where('owner_id',$student)->lockForUpdate()->findOrFail($subscriptionId);
            $lesson = $this->schedule->lockOffering($lessonId,$teacher);
            if ($review !== null && !$trial) {
                abort_unless(bccomp($lesson->price_credits, $review['expected_price'], 2) === 0
                    && $lesson->duration_minutes === (int) $review['expected_duration'], 409, 'offer_changed');
            }
            $end = $start->addMinutes($lesson->duration_minutes);
            if ($trial && $review !== null) {
                abort_unless($lesson->duration_minutes === 30 && $lesson->teacher->teacherProfile?->offers_free_trial, 409, 'trial_not_offered');
                $trialStatus = $this->schedule->trialStatus($student);
                abort_unless($trialStatus === 'eligible', 409, $trialStatus);
            }
            abort_unless($this->schedule->covers($lesson,$student,$start),409,$review ? 'slot_unavailable' : 'الموعد غير متاح.');
            if ($trial) {
                if ($review === null) abort_unless($this->schedule->trialAvailable($lesson,$student),409,'التجربة المجانية غير متاحة.');
            } else {
                $this->assertCoverage($subscription,$start,$end,$review ? 'no_subscription' : 'الاشتراك لا يغطي الموعد.');
                abort_if(bccomp($subscription->credits_available,$lesson->price_credits,2)<0,409,$review ? 'insufficient_credits' : 'الرصيد غير كافٍ.');
                $subscription->credits_reserved = bcadd($subscription->credits_reserved,$lesson->price_credits,2);
                $subscription->save();
            }
            $booking = new Booking();
            if ($review !== null) $booking->forceFill(['paid_request_id' => $review['request_id'], 'paid_request_fingerprint' => $fingerprint]);
            $booking->forceFill(['lesson_id'=>$lesson->id,'student_id'=>$student,'booked_by_id'=>$actor->id,
                'subscription_id'=>$subscription?->id,'starts_at'=>$start->utc(),'ends_at'=>$end->utc(),
                'price_credits'=>$trial ? '0.00' : $lesson->price_credits,'is_trial'=>$trial,'status'=>'reserved'])->save();
            return $booking;
        },3);
    }

    public function canReschedule(Booking $booking): bool
    {
        return in_array($booking->status, Booking::UPCOMING_STATUSES, true) && $booking->starts_at->gte(now()->addHours(2));
    }

    public function reschedulableOffering(Booking $booking): ?Lesson
    {
        if (!$this->canReschedule($booking)) return null;
        $offer = $this->schedule->offerings()->with('teacher.teacherProfile')->find($booking->lesson_id);
        if (!$offer || (int) $booking->starts_at->diffInMinutes($booking->ends_at) !== $offer->duration_minutes) return null;
        if ($booking->is_trial) return $offer->duration_minutes === 30 && $offer->teacher->teacherProfile?->offers_free_trial ? $offer : null;
        $subscription = $booking->subscription;
        return $subscription && (int) $subscription->owner_id === (int) $booking->student_id && $subscription->isActive() ? $offer : null;
    }

    public function rescheduleSlots(Booking $booking, CarbonImmutable $day): array
    {
        $offer = $this->reschedulableOffering($booking);
        abort_unless($offer, 409, 'reschedule_unavailable');
        $slots = $this->schedule->preview(collect([$offer->teacher_id => [$offer->duration_minutes]]), $day, 7, 7 * 96,
            $booking->student_id, $booking->id)[$offer->teacher_id] ?? [];
        return array_values(array_filter($slots, function ($slot) use ($booking, $offer): bool {
            $start = CarbonImmutable::parse($slot['starts_at']);
            return !$start->eq($booking->starts_at) && ($booking->is_trial
                || $this->subscriptionCovers($booking->subscription, $start, $start->addMinutes($offer->duration_minutes)));
        }));
    }

    public function reschedule(User $actor, Booking $booking, CarbonImmutable $start, ?CarbonImmutable $expected = null): Booking
    {
        $teacher = $booking->lesson->teacher_id;
        return DB::transaction(function () use ($actor,$booking,$start,$teacher,$expected): Booking {
            $this->access->lock($actor,$booking->student_id,$teacher);
            return $this->withLockedBooking($booking,function (Booking $record, ?Subscription $subscription) use ($start,$teacher,$expected): Booking {
                abort_if($expected && !$expected->eq($record->starts_at),409,'booking_changed');
                abort_unless($this->canReschedule($record),409,$expected ? 'reschedule_unavailable' : '');
                abort_if($expected && $start->eq($record->starts_at),409,'slot_unavailable');
                $lesson = $this->schedule->lockOffering($record->lesson_id,$teacher);
                $duration = $record->starts_at->diffInMinutes($record->ends_at);
                abort_unless((int) $duration === $lesson->duration_minutes,409,'مدة العرض تغيّرت.');
                if ($record->is_trial) {
                    abort_unless($lesson->duration_minutes === 30 && $lesson->teacher->teacherProfile?->offers_free_trial,409);
                }
                abort_unless($this->schedule->covers($lesson,$record->student_id,$start,$record->id),409,'الموعد غير متاح.');
                $end = $start->addMinutes($lesson->duration_minutes);
                if (!$record->is_trial) {
                    abort_unless($subscription && $subscription->owner_id === $record->student_id,409);
                    $this->assertCoverage($subscription,$start,$end);
                }
                $record->forceFill(['starts_at'=>$start->utc(),'ends_at'=>$end->utc(),'meeting_url'=>null,'status'=>'reserved'])->save();
                return $record;
            });
        },3);
    }

    public function confirm(Booking $booking): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $record): Booking {
            abort_unless($record->status === 'reserved' && $record->starts_at->isFuture(),409);
            $record->status = 'confirmed';
            $record->save();
            return $record;
        });
    }

    public function dispute(Booking $booking, string $unavailable = ''): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $record) use ($unavailable): Booking {
            abort_unless($this->canDispute($record),409,$unavailable);
            $record->status = 'disputed';
            $record->save();
            return $record;
        });
    }

    public function canDispute(Booking $booking): bool
    {
        return $booking->status === 'awaiting_approval'
            && $booking->teacher_confirmed_at?->gt(now()->subHours(24));
    }

    private function assertCoverage(Subscription $subscription, CarbonImmutable $start, CarbonImmutable $end, string $message = 'الاشتراك لا يغطي الموعد.'): void
    {
        abort_unless($this->subscriptionCovers($subscription, $start, $end),409,$message);
    }

    private function subscriptionCovers(Subscription $subscription, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $subscription->isActive() && $subscription->starts_at->lte($start)
            && $subscription->expires_at->gte($end);
    }

    public function previewCreditStatus(int $student, Lesson $lesson, CarbonImmutable $start): string
    {
        return $this->previewCredits($student, $lesson, $start)['status'];
    }

    public function previewCredits(int $student, Lesson $lesson, CarbonImmutable $start): array
    {
        $end = $start->addMinutes($lesson->duration_minutes);
        $subscriptions = Subscription::where('owner_id', $student)->where('status', 'active')
            ->orderBy('expires_at')->orderBy('id')->get()->filter(fn ($subscription) => $this->subscriptionCovers($subscription, $start, $end));
        if ($subscriptions->isEmpty()) return ['status' => 'no_subscription'];

        $subscription = $subscriptions->first(fn ($subscription) => bccomp($subscription->credits_available, $lesson->price_credits, 2) >= 0);
        if (!$subscription) return ['status' => 'insufficient_credits',
            'available' => $subscriptions->sortByDesc('credits_available', SORT_NUMERIC)->first()->credits_available];

        return ['status' => 'ready', 'subscription_id' => $subscription->id,
            'available' => $subscription->credits_available,
            'remaining' => bcsub($subscription->credits_available, $lesson->price_credits, 2)];
    }

    public function isLateCancellation(Booking $booking): bool
    {
        return $booking->starts_at->lt(now()->addHours(6));
    }

    public function canCancel(Booking $booking): bool
    {
        return in_array($booking->status, Booking::UPCOMING_STATUSES, true) && $booking->starts_at->isFuture();
    }

    public function cancellationPenalty(Booking $booking, string $responsibleParty): string
    {
        return $responsibleParty === 'student' && $this->isLateCancellation($booking) ? $booking->price_credits : '0.00';
    }

    public function cancel(
        Booking $booking,
        int $adminId,
        string $responsibleParty,
        string $reason,
        ?CarbonImmutable $expected = null,
        ?string $expectedPenalty = null,
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use (
                $adminId,
                $responsibleParty,
                $reason,
                $expected,
                $expectedPenalty,
            ) {
                abort_if($expected && !$expected->eq($booking->starts_at), 409, 'booking_changed');
                if (!$this->canCancel($booking)) {
                    abort(409, $expected ? 'cancel_unavailable' : (in_array($booking->status, Booking::UPCOMING_STATUSES, true)
                        ? 'Booking has already started' : 'Booking cannot be cancelled'));
                }
                $penalty = $this->cancellationPenalty($booking, $responsibleParty);
                abort_if($expectedPenalty !== null && bccomp($penalty, $expectedPenalty, 2) !== 0, 409, 'booking_changed');

                $consume = $responsibleParty === 'student'
                    && $this->isLateCancellation($booking);

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $consume
                );

                $booking->status = 'cancelled';
                $booking->cancelled_at = now();
                $booking->cancelled_by_id = $adminId;
                $booking->cancellation_reason = $reason;

                $booking->cancellation_penalty_credits = $penalty;

                $booking->save();

                return $booking;
            }
        );
    }

    public function complete(Booking $booking): Booking
    {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) {
                abort_unless(
                    $booking->status === 'awaiting_approval',
                    409,
                    'Booking is not awaiting approval'
                );

                abort_if(
                    $booking->ends_at->gt(now())
                    || !$booking->teacher_confirmed_at,
                    409,
                    'Lesson completion has not been confirmed'
                );

                abort_if(
                    $booking->teacher_confirmed_at
                        ->gt(now()->subHours(24)),
                    409,
                    'Dispute period has not ended'
                );

                $this->settleCredits(
                    $booking,
                    $subscription,
                    true
                );

                $booking->status = 'completed';
                $booking->completed_at = now();
                $booking->save();

                return $booking;
            }
        );
    }

    public function markFinished(Booking $booking): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $booking) {
            abort_unless($booking->status === 'confirmed' && $booking->ends_at->lte(now()), 409, 'Booking cannot be marked finished.');

            $booking->status = 'awaiting_approval';
            $booking->teacher_confirmed_at = now();
            $booking->save();

            return $booking;
        });
    }

    public function updateMeetingUrl(Booking $booking, string $url): Booking
    {
        return $this->withLockedBooking($booking, function (Booking $booking) use ($url) {
            abort_unless($booking->status === 'confirmed' && $booking->ends_at->gt(now()), 409, 'Meeting link cannot be edited.');

            $booking->meeting_url = $url;
            $booking->save();

            return $booking;
        });
    }

    public function noShow(
        Booking $booking,
        string $party
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use ($party) {
                abort_unless(
                    $booking->status === 'confirmed',
                    409,
                    'Booking cannot be marked as no-show'
                );

                abort_unless(
                    in_array($party, ['student', 'teacher'], true),
                    422,
                    'Invalid no-show party'
                );

                abort_if(
                    now()->lt(
                        $booking->starts_at->copy()->addMinutes(15)
                    ),
                    409,
                    'Waiting period has not ended'
                );

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $party === 'student'
                );

                $booking->status = 'no_show';
                $booking->no_show_party = $party;
                $booking->save();

                return $booking;
            }
        );
    }

    public function resolveDispute(
        Booking $booking,
        int $adminId,
        string $decision,
        string $reason
    ): Booking {
        return $this->withLockedBooking(
            $booking,
            function ($booking, $subscription) use (
                $adminId,
                $decision,
                $reason
            ) {
                abort_unless(
                    $booking->status === 'disputed',
                    409,
                    'Booking is not disputed'
                );

                abort_unless(
                    in_array($decision, ['complete', 'cancel'], true),
                    422,
                    'Invalid dispute decision'
                );

                abort_if(
                    $booking->ends_at->gt(now()),
                    409,
                    'Lesson has not ended'
                );

                $consume = $decision === 'complete';

                $this->settleCredits(
                    $booking,
                    $subscription,
                    $consume
                );

                if ($consume) {
                    $booking->status = 'completed';
                    $booking->completed_at = now();
                } else {
                    $booking->status = 'cancelled';
                    $booking->cancelled_at = now();
                    $booking->cancelled_by_id = $adminId;
                    $booking->cancellation_reason = $reason;
                    $booking->cancellation_penalty_credits = '0.00';
                }

                $booking->save();

                return $booking;
            }
        );
    }

    private function settleCredits(
        Booking $booking,
        ?Subscription $subscription,
        bool $consume
    ): void {
        $price = $booking->price_credits;

        abort_if(
            bccomp($price, '0', 2) < 0,
            409,
            'Invalid booking price'
        );

        if ($booking->is_trial) {
            abort_unless(
                bccomp($price, '0', 2) === 0,
                409,
                'Invalid trial booking price'
            );

            return;
        }

        abort_if(
            !$subscription,
            409,
            'Booking subscription is missing'
        );

        abort_if(
            bccomp($subscription->credits_reserved, $price, 2) < 0,
            409,
            'Insufficient reserved credits'
        );

        $subscription->credits_reserved = bcsub(
            $subscription->credits_reserved,
            $price,
            2
        );

        if ($consume) {
            $subscription->credits_used = bcadd(
                $subscription->credits_used,
                $price,
                2
            );
        }

        $subscription->save();
    }

    private function withLockedBooking(
        Booking $booking,
        callable $callback
    ): Booking {
        return DB::transaction(function () use (
            $booking,
            $callback
        ) {
            $subscription = null;

            if ($booking->subscription_id !== null) {
                $subscription = Subscription::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->subscription_id);
            }

            $lockedBooking = Booking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            abort_if(
                $lockedBooking->subscription_id
                    !== $booking->subscription_id,
                409,
                'Booking subscription has changed'
            );

            return $callback($lockedBooking, $subscription);
        }, 3);
    }
}
