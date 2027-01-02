<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\User\IndexUserRequest;
use App\Http\Requests\Api\Admin\User\UpdateUserStatusRequest;
use App\Models\User;
use DB;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index(IndexUserRequest $request)
    {
        $filters = $request->validated();

        $query = User::query()->activeRoles();

        if (!empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query
            ->select([
                'id',
                'first_name',
                'last_name',
                'email',
                'role',
                'status',
                'created_at',
            ])
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 10);

        return response()->json([
            'data' => $users->items(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ], 200);
    }

    public function show(User $user)
    {
        abort_unless(User::activeRoles()->whereKey($user->id)->exists(), 404);
        return response()->json([
            'data' => $user->only([
                'id',
                'first_name',
                'last_name',
                'email',
                'role',
                'status',
                'gender',
                'date_of_birth',
                'profile_image',
                'timezone',
                'email_verified_at',
                'created_at',
                'updated_at',
            ])
        ], 200);
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user)
    {
        $filters = $request->validated();

        abort_unless(User::activeRoles()->whereKey($user->id)->exists(), 404);
        if ($user->role === 'admin') {
            return response()->json([
                "message" => "You can't change admin status",
            ], 403);
        }

        DB::transaction(function () use ($user, $filters): void {
            $user->status = $filters['status'];
            $user->save();
        });

        return response()->json([
            "message" => "User status updated successfully",
            "data" => [
                "id" => $user->id,
                "status" => $user->status,
            ]
        ], 200);


    }

    public function destroy(User $user)
    {
        return DB::transaction(function () use ($user) {
            return $this->destroyUser(User::query()->activeRoles()->lockForUpdate()->findOrFail($user->id));
        });
    }

    private function destroyUser(User $user)
    {
        if ($user->role === 'admin') {
            return response()->json([
                'message' => 'Admin accounts cannot be deleted.'
            ], 403);
        }

        $activeStatuses = [
            'reserved',
            'confirmed',
            'awaiting_approval',
            'disputed'
        ];

        $hasActiveBookings =
            $user->bookingsMade()
                ->whereIn('status', $activeStatuses)
                ->exists()

            || $user->studentBookings()
                ->whereIn('status', $activeStatuses)
                ->exists()

            || $user->lessons()
                ->whereHas('bookings', function ($query) use ($activeStatuses) {
                    $query->whereIn('status', $activeStatuses);
                })
                ->exists();

        if ($hasActiveBookings) {
            return response()->json([
                'message' => 'User has active bookings.'
            ], 409);
        }

        if ($user->subscriptions()->where('status', 'active')->exists()) {
            return response()->json([
                'message' => 'User has an active subscription.'
            ], 409);
        }

        if ($user->payments()->where('status', 'pending')->exists()) {
            return response()->json([
                'message' => 'User has pending payments.'
            ], 409);
        }

        DB::transaction(function () use ($user) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->delete();

            $user->tokens()->delete();

            $user->delete();
        });

        return response()->json([
            'message' => 'User deleted successfully.'
        ], 200);
    }
}
