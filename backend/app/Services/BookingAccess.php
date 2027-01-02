<?php

namespace App\Services;

use App\Models\User;

class BookingAccess
{
    public function student(User $actor, int $id): User
    {
        abort_unless($actor->id === $id && $actor->status === 'active' && $actor->isIndependentStudent(), 403);
        return $actor;
    }

    public function lock(User $actor, int $student, ?int $teacher = null): User
    {
        $ids = array_unique(array_filter([$actor->id, $student, $teacher]));
        $users = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        return $this->student($users->get($actor->id) ?? abort(403), $student);
    }
}
