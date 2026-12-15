<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ManagedChildren
{
    public function lockedParent(int $id): User
    {
        $parent = User::query()->lockForUpdate()->findOrFail($id);
        abort_unless($parent->canManageChildren(), 403);
        return $parent;
    }

    public function owned(User $parent, int $id, bool $trashed = false): User
    {
        $query = $parent->children();
        if ($trashed) {
            $query->onlyTrashed();
        }
        $child = $query->findOrFail($id);
        abort_unless($child->isManagedChild(), 404);
        return $child;
    }

    public function assertCapacity(User $parent): void
    {
        abort_if($parent->children()->where('role', 'student')->whereNull('email')->whereNull('password')
            ->whereNull('child_independent_at')->count() >= 4, 409,
            'الحد الأقصى أربعة أطفال.');
    }

    public function youngerThanEleven(string $birthday): bool
    {
        return CarbonImmutable::parse($birthday, 'Asia/Amman')->addYearsNoOverflow(11)
            ->isAfter(CarbonImmutable::today('Asia/Amman'));
    }

    public function delete(User $child): void
    {
        abort_if($child->studentBookings()->whereIn('status', ['reserved', 'confirmed', 'awaiting_approval', 'disputed'])->exists()
            || $child->subscriptions()->where('status', 'active')->exists()
            || DB::table('payments')->where('checkout_child_id',$child->id)->where('status','pending')->exists()
            || $child->payments()->where('status', 'pending')->exists(), 409, 'يجب تسوية الحجوزات والاشتراكات أولًا.');
        $child->child_transition = null;
        $child->save();
        $this->revoke($child);
        $child->delete();
    }

    public function revoke(User $user): void
    {
        $user->setRememberToken(null);
        $user->save();
        DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        $user->tokens()->delete();
    }
}
