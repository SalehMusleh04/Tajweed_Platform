<?php

namespace App\Services;

use App\Models\User;

class BookingAccess
{
    public function student(User $actor, int $id): User
    {
        if ($actor->role === 'parent') {
            abort_unless($actor->canManageChildren(), 403);
            $student = $actor->children()->findOrFail($id);
            abort_unless($student->isManagedChild() && $student->status === 'active', 404);
            return $student;
        }
        abort_unless($actor->role === 'student' && $actor->id === $id && $actor->status === 'active'
            && $actor->hasIndependentCredentials() && !$actor->isMinorStudent(), 403);
        return $actor;
    }

    public function lock(User $actor, int $student, ?int $teacher = null): User
    {
        $ids = array_unique(array_filter([$actor->id, $student, $teacher]));
        $users = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        return $this->student($users->get($actor->id) ?? abort(403), $student);
    }
}
