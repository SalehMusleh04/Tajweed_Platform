<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Teacher\IndexTeacherRequest;
use App\Http\Requests\Api\Admin\Teacher\RejectTeacherRequest;
use App\Models\TeacherProfile;
use App\Services\TeacherDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherController extends Controller
{
    public function index(IndexTeacherRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $profiles = TeacherProfile::query()
            ->whereHas('user', fn ($user) => $user->where('role', 'teacher'));
        $counts = (clone $profiles)->selectRaw('approval_status, COUNT(*) AS total')
            ->groupBy('approval_status')->pluck('total', 'approval_status');

        $query = $profiles->with('user');

        if (!empty($filters['approval_status'])) {
            $query->where('approval_status', $filters['approval_status']);
        }

        if (!empty($filters['status'])) {
            $query->whereHas('user', fn ($user) => $user->where('status', $filters['status']));
        }

        if (isset($filters['experience_years'])) {
            $query->where('experience_years', '>=', $filters['experience_years']);
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $terms = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $query->whereHas('user', function ($user) use ($terms) {
                foreach ($terms as $term) {
                    $user->where(function ($match) use ($term) {
                        $match->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%");
                    });
                }
            });
        }

        $teachers = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 10);

        return response()->json([
            'data' => $teachers->items(),
            'summary' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'draft' => (int) ($counts['draft'] ?? 0),
            ],
            'pagination' => [
                'current_page' => $teachers->currentPage(),
                'last_page' => $teachers->lastPage(),
                'per_page' => $teachers->perPage(),
                'total' => $teachers->total(),
            ],
        ]);
    }

    public function show(TeacherProfile $teacher, TeacherDocuments $documents): JsonResponse
    {
        return response()->json(['data' => $teacher->load('user')->toArray() + ['documents' => $documents->list($teacher)]]);
    }

    public function document(TeacherProfile $teacher, string $kind, int $index, TeacherDocuments $documents): StreamedResponse
    {
        return $documents->download($teacher, $kind, $index);
    }

    public function approve(TeacherProfile $teacher): JsonResponse
    {
        abort_unless($teacher->user()->adults()->exists(), 422, 'Teacher must be at least 18.');
        return $this->review($teacher, [
            'approval_status' => 'approved',
            'approved_at' => now(),
            'rejection_reason' => null,
        ], 'Teacher approved successfully.');
    }

    public function reject(RejectTeacherRequest $request, TeacherProfile $teacher, TeacherDocuments $documents): JsonResponse
    {
        $removed = DB::transaction(function () use ($request, $teacher, $documents) {
            $profile = TeacherProfile::query()->lockForUpdate()->findOrFail($teacher->id);
            abort_unless($profile->approval_status === 'pending', 409, 'Only pending teachers can be rejected.');
            $paths = $documents->discardSubmitted($profile);
            $profile->approval_status = 'rejected';
            $profile->approved_at = null;
            $profile->rejection_reason = $request->validated('rejection_reason');
            $profile->save();

            return $paths;
        });
        $documents->deleteManaged($teacher->user_id, $removed);

        return response()->json(['message' => 'Teacher rejected successfully.', 'data' => $teacher->refresh()]);
    }

    private function review(TeacherProfile $teacher, array $changes, string $message): JsonResponse
    {
        $updated = DB::transaction(function () use ($teacher, $changes) {
            $profile = TeacherProfile::query()->lockForUpdate()->findOrFail($teacher->id);
            if ($profile->approval_status !== 'pending') {
                return false;
            }
            $profile->forceFill($changes)->save();
            return true;
        });

        if (!$updated) {
            $decision = $changes['approval_status'];
            return response()->json(['message' => "Only pending teachers can be {$decision}."], 409);
        }

        return response()->json(['message' => $message, 'data' => $teacher->refresh()]);
    }
}
