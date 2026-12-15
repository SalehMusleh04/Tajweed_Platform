<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ParentDocuments;
use App\Services\WorkflowNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ParentVerificationController extends Controller
{
    public function __construct(private ParentDocuments $documents, private WorkflowNotifications $notifications) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => self::details($this->parent($request))]);
    }

    public function resend(Request $request): Response
    {
        $parent = $this->parent($request);
        if (! $parent->hasVerifiedEmail()) {
            $parent->sendEmailVerificationNotification();
        }
        return response()->noContent();
    }

    public function verifyEmail(Request $request, string $id, string $hash): RedirectResponse
    {
        $parent = $this->parent($request);
        abort_unless((string) $parent->id === $id && hash_equals(sha1($parent->email), $hash), 403);
        if (! $parent->hasVerifiedEmail()) {
            $parent->markEmailAsVerified();
        }
        return redirect()->away(rtrim(config('cors.allowed_origins.0'), '/').'/account');
    }

    public function submit(Request $request): JsonResponse
    {
        $parent = $this->parent($request, verified: true);
        $request->validate([
            'guardian_declaration' => ['required', 'accepted'],
            'document' => ['required', 'file', 'max:5120', 'mimetypes:application/pdf,image/jpeg,image/png', 'extensions:pdf,jpeg,jpg,png'],
        ], [
            'guardian_declaration.accepted' => 'أكّد إقرار ولي الأمر.',
            'document.max' => 'الحد الأقصى للمستند 5 ميغابايت.',
            'document.mimetypes' => 'ارفع ملف PDF أو JPEG أو PNG.',
            'document.extensions' => 'ارفع ملف PDF أو JPEG أو PNG.',
        ]);
        $path = null;
        try {
            [$record, $previous] = DB::transaction(function () use ($parent, $request, &$path): array {
                $record = User::query()->lockForUpdate()->findOrFail($parent->id);
                abort_unless($record->role === 'parent' && $record->status === 'active' && $record->hasVerifiedEmail(), 403);
                abort_unless(in_array($record->verification_status, [null, 'not_submitted', 'rejected'], true), 409);
                $previous = $record->parent_identity_document_path;
                $path = $this->documents->store($record->id, $request->file('document'));
                $record->forceFill([
                    'parent_identity_document_path' => $path, 'guardian_declared_at' => now(),
                    'verification_status' => 'pending', 'rejection_reason' => null, 'verified_by' => null, 'verified_at' => null,
                ])->save();
                $this->notifications->send($this->notifications->admins(), 'parent.verification.submitted',
                    'طلب اعتماد ولي أمر', 'وصل طلب جديد للمراجعة.', 'parent', $record->id, $path);
                return [$record, $previous];
            });
        } catch (Throwable $failure) {
            $this->documents->delete($parent->id, $path);
            throw $failure;
        }
        $this->documents->delete($parent->id, $previous);
        return response()->json(['data' => self::details($record)], 201);
    }

    public function document(Request $request): StreamedResponse
    {
        $parent = $this->parent($request, verified: true);
        return $this->documents->download($parent->id, $parent->parent_identity_document_path);
    }

    private function parent(Request $request, bool $verified = false): User
    {
        $user = $request->user('web');
        abort_unless($user?->role === 'parent' && $user->status === 'active'
            && (! $verified || $user->hasVerifiedEmail()), 403);
        return $user;
    }

    public static function details(User $parent): array
    {
        return [
            ...$parent->only(['id', 'first_name', 'last_name', 'email', 'status', 'guardian_declared_at', 'verified_at', 'rejection_reason']),
            'email_verified' => $parent->hasVerifiedEmail(),
            'verification_status' => $parent->verification_status ?? 'not_submitted',
            'has_document' => $parent->parent_identity_document_path !== null,
        ];
    }
}
