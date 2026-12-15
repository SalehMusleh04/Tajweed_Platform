<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => 'sometimes|required|in:active,suspended,inactive',
            'parent_id' => 'sometimes|required|integer|exists:users,id',
            'has_parent' => 'sometimes|required|boolean',
            'search' => 'sometimes|required|string|max:255',
            'per_page' => 'sometimes|required|integer|min:1|max:100',
            'page' => 'sometimes|required|integer|min:1',
        ]);

        $students = User::where('role', 'student');
        $query = (clone $students)->with('parent:id,first_name,last_name,email,status');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('parent_id')) {
            $query->where('parent_id', $request->parent_id);
        }

        if ($request->filled('has_parent')) {
            if ($request->boolean('has_parent')) {
                $query->whereNotNull('parent_id');
            } else {
                $query->whereNull('parent_id');
            }
        }

        if ($request->filled('search')) {
            $terms = preg_split('/\s+/u', trim($filters['search']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $matchPerson = static function (Builder $person) use ($terms): void {
                foreach ($terms as $term) {
                    $person->where(function (Builder $match) use ($term) {
                        $match->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('email', 'like', "%{$term}%");
                    });
                }
            };

            $query->where(function (Builder $group) use ($matchPerson) {
                $group->where($matchPerson)->orWhereHas('parent', $matchPerson);
            });
        }

        $columns = [
            'id',
            'first_name',
            'last_name',
            'email',
            'status',
            'parent_id',
            'created_at',
        ];

        if (!isset($filters['per_page']) && !isset($filters['page'])) {
            return response()->json(['data' => $query->orderByDesc('id')->get($columns)]);
        }

        $counts = $students->selectRaw('status, COUNT(*) AS total, COUNT(parent_id) AS linked')
            ->groupBy('status')->get();
        $statuses = $counts->pluck('total', 'status');
        $results = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 10, $columns);

        return response()->json([
            'data' => $results->items(),
            'summary' => [
                'total' => (int) $counts->sum('total'),
                'active' => (int) ($statuses['active'] ?? 0),
                'suspended' => (int) ($statuses['suspended'] ?? 0),
                'linked' => (int) $counts->sum('linked'),
            ],
            'pagination' => [
                'current_page' => $results->currentPage(),
                'last_page' => $results->lastPage(),
                'per_page' => $results->perPage(),
                'total' => $results->total(),
            ],
        ]);
    }

    public function show(User $student)
    {
        abort_if($student->role !== 'student', 404);

        $student->load([
            'parent:id,first_name,last_name,email,status',
        ]);

        $student->loadCount([
            'studentBookings',
            'subscriptions',
        ]);

        return response()->json([
            'data' => $student,
        ], 200);
    }

    public function suspend(User $student)
    {
        abort_if($student->role !== 'student', 404);

        if ($student->status !== 'active') {
            return response()->json([
                'message' => 'Only active students can be suspended',
            ], 409);
        }

        DB::transaction(function () use ($student) {
            $student->status = 'suspended';
            $student->save();

            DB::table('sessions')
                ->where('user_id', $student->id)
                ->delete();

            $student->tokens()->delete();
        });

        return response()->json([
            'message' => 'Student suspended successfully',
            'data' => $student,
        ], 200);
    }

    public function activate(User $student)
    {
        abort_if($student->role !== 'student', 404);

        if ($student->status === 'active') {
            return response()->json([
                'message' => 'Student is already active',
            ], 409);
        }

        $student->status = 'active';
        $student->save();

        return response()->json([
            'message' => 'Student activated successfully',
            'data' => $student,
        ], 200);
    }


}
