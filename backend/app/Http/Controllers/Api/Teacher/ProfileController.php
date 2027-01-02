<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\TeacherDocuments;
use App\Services\WorkflowNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileController extends Controller
{
    public function __construct(private TeacherDocuments $documents, private WorkflowNotifications $notifications) {}

    public function show(Request $request): JsonResponse
    {
        $teacher = $request->user();
        $profile = $teacher->teacherProfile;

        return response()->json(['data' => [
            'personal' => [
                ...$teacher->only(['first_name', 'last_name', 'email', 'gender']),
                'date_of_birth' => $teacher->date_of_birth?->toDateString(),
                'profile_image' => $teacher->teacherAvatarUrl(),
            ],
            'professional' => [
                'bio' => $profile?->bio,
                'experience_years' => $profile?->experience_years,
                'qualifications' => $profile?->qualifications,
                'offers_free_trial' => $profile?->offers_free_trial ?? false,
            ],
            'verification' => [
                'status' => $profile?->approval_status ?? 'draft',
                'rejection_reason' => $profile?->rejection_reason,
                'documents' => $this->documents->list($profile),
                'draft_documents' => $this->documents->list($profile, draft: true),
            ],
        ]]);
    }

    public function personal(Request $request): Response
    {
        $fields = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'prohibited',
            'date_of_birth' => 'prohibited',
            'gender' => 'prohibited',
        ]);
        $request->user()->update(array_intersect_key($fields, array_flip(['first_name', 'last_name'])));

        return response()->noContent();
    }

    public function professional(Request $request): Response
    {
        $fields = $request->validate([
            'bio' => 'sometimes|nullable|string|max:10000',
            'experience_years' => 'sometimes|nullable|integer|between:0,65535',
            'offers_free_trial' => 'sometimes|required|boolean',
            'qualifications' => 'sometimes|required|string|max:5000',
        ]);
        $this->updateProfile($request->user(), function (TeacherProfile $profile) use ($fields) {
            $profile->fill($fields);
            if ($profile->isDirty('qualifications') && $profile->approval_status !== 'rejected') {
                $this->sendForReview($profile);
            }
        });

        return response()->noContent();
    }

    public function uploadAvatar(Request $request): Response
    {
        $request->validate(['avatar' => 'required|image|mimes:jpg,jpeg,png|max:5120']);
        $teacher = $request->user();
        $path = $request->file('avatar')->store('teacher-avatars/'.$teacher->id, 'local');
        abort_unless($path, 500, 'Unable to store image.');
        try {
            $old = DB::transaction(function () use ($teacher, $path) {
                $locked = User::query()->lockForUpdate()->findOrFail($teacher->id);
                $old = $locked->hasManagedTeacherAvatar() ? $locked->profile_image : null;
                $locked->update(['profile_image' => $path]);
                return $old;
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        $teacher->setAttribute('profile_image', $path)->syncOriginalAttribute('profile_image');

        return response()->noContent();
    }

    public function avatar(Request $request): StreamedResponse
    {
        $teacher = $request->user();
        abort_unless($teacher->hasManagedTeacherAvatar() && Storage::disk('local')->exists($teacher->profile_image), 404);

        return Storage::disk('local')->response($teacher->profile_image, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadDocuments(Request $request): Response
    {
        $fields = $request->validate([
            'kind' => ['required', Rule::in(TeacherDocuments::KINDS)],
            'intent' => 'prohibited',
            'documents' => ['required', 'array', 'min:1', ...($request->input('kind') === 'identity' ? ['size:1'] : [])],
            'documents.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);
        $teacher = $request->user();
        $directory = 'teacher-documents/'.$teacher->id;
        $paths = [];
        try {
            foreach ($fields['documents'] as $file) {
                $path = $file->store($directory, 'local');
                abort_unless($path, 500, 'Unable to store document.');
                $paths[] = $path;
            }
            $old = $this->updateProfile($teacher, function (TeacherProfile $profile) use ($fields, $paths) {
                $kind = $fields['kind'];
                $drafts = $this->documents->drafts($profile);
                $old = $kind === 'identity' ? ($drafts['identity'] ?? []) : [];
                $drafts[$kind] = $kind === 'identity' ? $paths : [...($drafts[$kind] ?? []), ...$paths];
                $documents = $this->documents->paths($profile);
                unset($documents['identity']);
                $profile->qualification_documents = [...$documents, 'drafts' => $drafts];

                return $old;
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
        $this->documents->deleteManaged($teacher->id, $old);

        return response()->noContent();
    }

    public function submitDocuments(Request $request): Response
    {
        $teacher = $request->user();
        $old = $this->updateProfile($teacher, function (TeacherProfile $profile) {
            $drafts = $this->documents->drafts($profile);
            if (!$this->documents->list($profile, draft: true)) {
                throw ValidationException::withMessages(['documents' => 'لم ترفع أي وثيقة.']);
            }

            return $this->publishDocuments($profile, $drafts);
        });
        $this->documents->deleteManaged($teacher->id, $old);

        return response()->noContent();
    }

    private function publishDocuments(TeacherProfile $profile, array $drafts): array
    {
        $published = $this->documents->paths($profile);
        $old = [];
        if (isset($drafts['identity'][0])) {
            $old = $published['identity'];
            $profile->identity_document_path = $drafts['identity'][0];
        }
        unset($published['identity']);
        foreach ($published as $kind => $paths) {
            $published[$kind] = [...$paths, ...($drafts[$kind] ?? [])];
        }
        $profile->qualification_documents = $published;
        $alreadyPending = $profile->approval_status === 'pending';
        $this->sendForReview($profile);
        if ($alreadyPending) {
            $this->notifications->teacherApproval($profile);
        }

        return $old;
    }

    public function document(Request $request, string $kind, int $index): StreamedResponse
    {
        return $this->documents->download($request->user()->teacherProfile, $kind, $index);
    }

    public function draftDocument(Request $request, string $kind, int $index): StreamedResponse
    {
        return $this->documents->download($request->user()->teacherProfile, $kind, $index, draft: true);
    }

    public function removeDraft(Request $request, string $kind, string $draft): Response
    {
        $teacher = $request->user();
        $removed = $this->updateProfile($teacher, function (TeacherProfile $profile) use ($kind, $draft) {
            $drafts = $this->documents->drafts($profile);
            foreach ($drafts[$kind] ?? [] as $index => $path) {
                if (!is_string($path) || hash('sha256', $path) !== $draft) {
                    continue;
                }
                unset($drafts[$kind][$index]);
                $drafts[$kind] = array_values($drafts[$kind]);
                if (!$drafts[$kind]) {
                    unset($drafts[$kind]);
                }
                $documents = $this->documents->paths($profile);
                unset($documents['identity']);
                $profile->qualification_documents = $drafts ? [...$documents, 'drafts' => $drafts] : $documents;

                return $path;
            }

            abort(404);
        });
        $this->documents->deleteManaged($teacher->id, [$removed]);

        return response()->noContent();
    }

    public function resubmit(Request $request): Response
    {
        abort_unless($request->user()->teacherProfile?->approval_status === 'rejected', 409, 'Only rejected profiles can be resubmitted.');

        return $this->submitDocuments($request);
    }

    public function password(Request $request): Response
    {
        abort_unless($request->hasSession(), 419);
        $fields = $request->validate([
            'current_password' => 'required|string|max:72',
            'password' => 'required|string|min:8|max:72|confirmed|different:current_password',
        ]);
        if (strlen($fields['current_password']) > 72 || str_contains($fields['current_password'], "\0")) {
            throw ValidationException::withMessages(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
        }
        if (strlen($fields['password']) > 72 || str_contains($fields['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صالحة.']);
        }
        $teacher = $request->user();
        DB::transaction(function () use ($teacher, $fields) {
            $locked = User::query()->lockForUpdate()->findOrFail($teacher->id);
            if (!Hash::check($fields['current_password'], $locked->password)) {
                throw ValidationException::withMessages(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
            }
            $locked->password = $fields['password'];
            $locked->setRememberToken(null);
            $locked->save();
            $teacher->setRawAttributes($locked->getAttributes(), true);
        });
        $request->session()->regenerate(true);

        return response()->noContent();
    }

    private function updateProfile(User $teacher, callable $change): mixed
    {
        $result = DB::transaction(function () use ($teacher, $change) {
            User::query()->whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $profile = $teacher->teacherProfile()->lockForUpdate()->firstOrNew();
            $result = $change($profile);
            $teacher->teacherProfile()->save($profile);
            return $result;
        });
        $teacher->unsetRelation('teacherProfile');

        return $result;
    }

    private function sendForReview(TeacherProfile $profile): void
    {
        $profile->approval_status = 'pending';
        $profile->approved_at = null;
        $profile->rejection_reason = null;
    }

}
