<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RestrictChildMode;
use App\Services\ManagedChildren;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class FamilyModeController extends Controller
{
    public function __construct(private ManagedChildren $children) {}

    public function show(Request $request)
    {
        $context = $request->session()->get(RestrictChildMode::KEY);
        if ($context !== null) {
            $child = $request->attributes->get('effective_child');
            return response()->json(['data' => ['mode' => 'child',
                'child' => $child ? ManagedChildController::details($child) : null]]);
        }
        $parent = $request->user();
        if ($parent->role !== 'parent') {
            return response()->json(['data' => ['mode' => 'standard']]);
        }
        return response()->json(['data' => ['mode' => 'parent', 'eligible' => $parent->canManageChildren(),
            'pin_configured' => $parent->parent_pin !== null]]);
    }

    public function pin(Request $request)
    {
        $parent = $request->user();
        abort_unless($parent->canManageChildren(), 403);
        $data = $request->validate(['pin' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'password' => 'required|current_password:web']);
        DB::transaction(function () use ($parent, $data): void {
            $record = $this->children->lockedParent($parent->id);
            abort_unless(Hash::check($data['password'], $record->password), 403);
            $record->parent_pin = $data['pin'];
            $record->save();
        });
        return response()->noContent();
    }

    public function enter(Request $request, int $child)
    {
        $parent = $request->user()->fresh();
        abort_unless($parent?->canManageChildren(), 403);
        abort_if($parent->parent_pin === null, 409, 'اضبط رمز ولي الأمر أولًا.');
        $record = $this->children->owned($parent, $child);
        abort_unless($record->status === 'active', 403);
        $request->session()->put(RestrictChildMode::KEY, ['id' => $record->id, 'version' => $record->child_access_version]);
        $request->session()->regenerate(true);
        return $this->contextAfterEnter($record);
    }

    public function exit(Request $request)
    {
        abort_unless($request->session()->has(RestrictChildMode::KEY), 409);
        $parent = $request->user();
        abort_unless($parent->canManageChildren(), 403);
        $pin = $request->validate(['pin' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']])['pin'];
        $key = 'parent-pin:'.$parent->id;
        try {
            Cache::lock($key.':lock', 10)->block(3, function () use ($key, $parent, $pin): void {
                abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'محاولات كثيرة. حاول لاحقًا.');
                $current = $parent->fresh()?->parent_pin;
                if (!$current || !Hash::check($pin, $current)) {
                    RateLimiter::hit($key, 300);
                    throw ValidationException::withMessages(['pin' => 'رمز ولي الأمر غير صحيح.']);
                }
                RateLimiter::clear($key);
            });
        } catch (LockTimeoutException) {
            abort(429);
        }
        $request->session()->forget(RestrictChildMode::KEY);
        $request->session()->regenerate(true);
        return response()->noContent();
    }

    public function lessons(Request $request)
    {
        $student = $request->attributes->get('effective_child') ?? $request->user();
        abort_unless($student->role === 'student', 403);
        $bookings = $student->studentBookings()->with('lesson:id,title,teacher_id,duration_minutes', 'lesson.teacher:id,first_name,last_name')->whereIn('status', ['confirmed', 'awaiting_approval', 'completed'])
            ->orderByDesc('id')->paginate(15);
        return response()->json(['data' => $bookings->getCollection()->map(fn ($booking) => [
            ...$booking->only(['id', 'starts_at', 'ends_at', 'status']),
            'title' => $booking->lesson?->title,
            'teacher' => $booking->lesson?->teacher?->only(['first_name', 'last_name']),
            'duration_minutes' => $booking->lesson?->duration_minutes,
            'meeting_url' => $booking->status === 'confirmed' && $booking->ends_at->isFuture()
                && $booking->starts_at->lte(now()->addMinutes(10))
                && preg_match('~^https://~i', (string) $booking->meeting_url) ? $booking->meeting_url : null,
        ]), 'meta' => ['current_page' => $bookings->currentPage(), 'last_page' => $bookings->lastPage()]]);
    }

    public function notifications(Request $request)
    {
        $child = $request->attributes->get('effective_child');
        $query = $child->notifications()->whereIn('type', \App\Services\WorkflowNotifications::educationalEvents());
        $page = (clone $query)->paginate(15);
        return response()->json([
            'data'=>$page->getCollection()->map(fn ($notice) => [
                'id'=>$notice->id,'title'=>$notice->data['title'],'created_at'=>$notice->created_at,'read_at'=>$notice->read_at,
            ]),
            'meta'=>['unread_count'=>$query->whereNull('read_at')->count(),'last_page'=>$page->lastPage()],
        ]);
    }

    private function contextAfterEnter(\App\Models\User $child)
    {
        return response()->json(['data' => ['mode' => 'child', 'child' => ManagedChildController::details($child)]]);
    }
}
