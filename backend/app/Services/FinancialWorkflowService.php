<?php
namespace App\Services;

use App\Models\Payout;
use App\Models\RefundRequest;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class FinancialWorkflowService
{
    public function cancel(Subscription $subscription, int $student): Subscription
    {
        return DB::transaction(function () use ($subscription, $student) {
            $record = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);
            abort_unless((int) $record->owner_id === $student && $record->status === 'active' && $record->expires_at->isFuture(), 409);
            $record->cancel_at = $record->expires_at;
            $record->auto_renew = false;
            $record->save();
            return $record;
        });
    }

    public function refundRequest(int $payment, int $student, string $reason = null): RefundRequest
    {
        return DB::transaction(function () use ($payment, $student, $reason) {
            $existing = RefundRequest::where('payment_id', $payment)->lockForUpdate()->first();
            if ($existing) return $existing;
            $record = RefundRequest::create(['payment_id' => $payment, 'student_id' => $student,
                'reference' => 'refund:'.bin2hex(random_bytes(12)), 'reason' => $reason]);
            return $record;
        });
    }

    public function payout(User $teacher, string $amount, ?string $notes = null): Payout
    {
        abort_unless(bccomp($amount, config('financial.payout_minimum', '0.000'), 3) >= 0, 422);
        return Payout::firstOrCreate(['reference' => 'payout:'.$teacher->id.':'.sha1($amount)], [
            'teacher_id' => $teacher->id, 'amount' => $amount, 'currency' => 'JOD', 'status' => 'pending', 'notes' => $notes,
        ]);
    }
}
