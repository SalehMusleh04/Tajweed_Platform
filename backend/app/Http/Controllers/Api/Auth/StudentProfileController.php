<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class StudentProfileController extends Controller
{
    public function show(Request $request)
    {
        return $this->result($this->student($request));
    }

    public function update(Request $request)
    {
        $student = $this->student($request);
        $fields = $request->validate([
            'first_name' => 'sometimes|required|string|max:100', 'last_name' => 'sometimes|required|string|max:100',
            'timezone' => 'sometimes|required|timezone', 'email' => 'missing', 'date_of_birth' => 'missing',
            'gender' => 'missing', 'role' => 'missing', 'status' => 'missing', 'parent_id' => 'missing',
            'email_verified_at' => 'missing', 'verification_status' => 'missing', 'profile_image' => 'missing',
            'child_independent_at' => 'missing', 'password' => 'missing', 'id' => 'missing',
        ]);
        $student->update($fields);
        return $this->result($student);
    }

    public function upload(Request $request)
    {
        $student = $this->student($request);
        $request->validate(['avatar' => 'required|image|mimes:jpg,jpeg,png|max:5120|dimensions:max_width=4096,max_height=4096']);
        $disk = Storage::disk('local');
        try {
            $path = $request->file('avatar')->store('student-avatars/'.$student->id, 'local');
        } catch (Throwable $error) {
            report($error);
            abort(503, 'avatar_storage_unavailable');
        }
        abort_unless($path, 503, 'avatar_storage_unavailable');
        try {
            $this->replace($student, $path);
        } catch (Throwable $error) {
            $disk->delete($path);
            throw $error;
        }
        return $this->result($student->refresh());
    }

    public function remove(Request $request)
    {
        $student = $this->student($request);
        $this->replace($student, null);
        return response()->noContent();
    }

    public function avatar(Request $request)
    {
        $student = $this->student($request);
        abort_unless($student->hasManagedStudentAvatar() && Storage::disk('local')->exists($student->profile_image), 404);
        return Storage::disk('local')->response($student->profile_image, null,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function replace(User $student, ?string $path): void
    {
        DB::transaction(function () use ($student, $path): void {
            $record = User::lockForUpdate()->findOrFail($student->id);
            abort_unless($record->status === 'active' && $record->role === 'student' && $record->hasIndependentCredentials(), 403);
            $old = $record->hasManagedStudentAvatar() ? $record->profile_image : null;
            $record->forceFill(['profile_image' => $path])->save();
            if ($old) DB::afterCommit(function () use ($old): void {
                try {
                    Storage::disk('local')->delete($old);
                } catch (Throwable $error) {
                    report($error);
                }
            });
        }, 3);
    }

    private function student(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student' && $actor->hasIndependentCredentials(), 403);
        return $actor;
    }

    private function result(User $student)
    {
        return response()->json(['data' => [
            ...$student->only(['id', 'first_name', 'last_name', 'email', 'role', 'gender', 'date_of_birth', 'timezone']),
            'email_verified' => $student->hasVerifiedEmail(), 'avatar_url' => $student->studentAvatarUrl(),
        ]])->header('Cache-Control', 'private, no-store');
    }
}
