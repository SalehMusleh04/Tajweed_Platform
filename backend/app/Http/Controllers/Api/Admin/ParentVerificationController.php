<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Api\Auth\ParentVerificationController as ParentAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ParentDocuments;
use App\Services\WorkflowNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParentVerificationController extends Controller
{
    public function __construct(private ParentDocuments $documents, private WorkflowNotifications $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['verification_status' => 'sometimes|required|in:not_submitted,pending,approved,rejected'])
            ['verification_status'] ?? null;
        $query = User::query()->where('role', 'parent')->orderByDesc('id');
        if ($status === 'not_submitted') {
            $query->where(fn ($query) => $query->where('verification_status', $status)->orWhereNull('verification_status'));
        } elseif ($status !== null) {
            $query->where('verification_status', $status);
        }
        return response()->json(['data' => $query->get()->map(ParentAccount::details(...))]);
    }

    public function show(int $parent): JsonResponse
    {
        return response()->json(['data' => ParentAccount::details($this->parents()->findOrFail($parent))]);
    }

    public function document(int $parent): StreamedResponse
    {
        $record = $this->parents()->findOrFail($parent);
        return $this->documents->download($record->id, $record->parent_identity_document_path);
    }

    public function approve(Request $request, int $parent): JsonResponse
    {
        return $this->decide($request, $parent, 'approved', null);
    }

    public function reject(Request $request, int $parent): JsonResponse
    {
        $reason = $request->validate(['rejection_reason' => 'required|string|max:1000'])['rejection_reason'];
        return $this->decide($request, $parent, 'rejected', $reason);
    }

    private function decide(Request $request, int $parent, string $status, ?string $reason): JsonResponse
    {
        [$record, $removed] = DB::transaction(function () use ($request, $parent, $status, $reason): array {
            $record = $this->parents()->lockForUpdate()->findOrFail($parent);
            abort_unless($record->verification_status === 'pending' && $record->guardian_declared_at
                && $record->parent_identity_document_path && $record->hasVerifiedEmail(), 409);
            $document = $record->parent_identity_document_path;
            $keep = config('parent_verification.keep_reviewed_document');
            $record->forceFill([
                'verification_status' => $status, 'rejection_reason' => $reason,
                'verified_by' => $request->user()->id, 'verified_at' => now(),
                'parent_identity_document_path' => $keep ? $document : null,
            ])->save();
            $this->notifications->send([$record->id], 'parent.verification.'.$status,
                $status === 'approved' ? 'اعتُمد حساب ولي الأمر' : 'رُفض طلب اعتماد ولي الأمر',
                $status === 'approved' ? 'راجعت الإدارة طلبك واعتمدته.' : 'راجع سبب الرفض في حسابك.',
                'parent', $record->id, $document);
            return [$record, $keep ? null : $document];
        });
        $this->documents->delete($parent, $removed);
        return response()->json(['data' => ParentAccount::details($record)]);
    }

    private function parents(): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()->where('role', 'parent');
    }
}
