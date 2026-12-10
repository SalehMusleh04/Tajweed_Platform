<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Teacher\IndexTeacherRequest;
use App\Http\Requests\Api\Admin\Teacher\RejectTeacherRequest;
use App\Models\TeacherProfile;
use Illuminate\Http\JsonResponse;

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

        $teachers = $query->latest()->orderByDesc('id')->paginate($filters['per_page'] ?? 10);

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

    public function show(TeacherProfile $teacher): JsonResponse
    {
        return response()->json(['data' => $teacher->load('user')]);
    }

    public function approve(TeacherProfile $teacher): JsonResponse
    {
        return $this->review($teacher, [
            'approval_status' => 'approved',
            'approved_at' => now(),
            'rejection_reason' => null,
        ], 'Teacher approved successfully.');
    }

    public function reject(RejectTeacherRequest $request, TeacherProfile $teacher): JsonResponse
    {
        return $this->review($teacher, [
            'approval_status' => 'rejected',
            'approved_at' => null,
            'rejection_reason' => $request->validated('rejection_reason'),
        ], 'Teacher reject successfully');
    }

    private function review(TeacherProfile $teacher, array $changes, string $message): JsonResponse
    {
        $updated = TeacherProfile::whereKey($teacher->id)
            ->where('approval_status', 'pending')->update($changes);

        if (!$updated) {
            $decision = $changes['approval_status'];
            return response()->json(['message' => "Only pending teachers can be {$decision}."], 409);
        }

        return response()->json(['message' => $message, 'data' => $teacher->refresh()]);
    }
}
