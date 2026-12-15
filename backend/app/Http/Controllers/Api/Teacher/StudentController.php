<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'sometimes|required|integer|min:1',
            'search' => 'sometimes|required|string|max:100',
        ]);
        $teacherId = $request->user()->id;
        $now = now();
        $completed = fn (Builder $bookings) => $bookings->forTeacher($teacherId)->where('status', 'completed');
        $query = User::query()->where('role', 'student')
            ->select(['id', 'first_name', 'last_name', 'profile_image'])
            ->whereHas('studentBookings', fn (Builder $bookings) => $bookings->forTeacher($teacherId))
            ->withCount(['studentBookings as completed_count' => $completed])
            ->withMax(['studentBookings as last_lesson_at' => $completed], 'starts_at')
            ->withMin(['studentBookings as upcoming_booking_at' => fn (Builder $bookings) => $bookings
                ->forTeacher($teacherId)->whereIn('status', ['reserved', 'confirmed'])->where('starts_at', '>=', $now)], 'starts_at');

        if (isset($filters['search'])) {
            $term = $filters['search'];
            $query->where(fn (Builder $names) => $names
                ->whereLike('first_name', "%{$term}%")->orWhereLike('last_name', "%{$term}%"));
        }
        $page = $query->orderByDesc('id')
            ->paginate(10, ['*'], 'page', $filters['page'] ?? 1);
        $data = $page->getCollection()->map(fn (User $student) => [
            ...$student->only(['id', 'first_name', 'last_name', 'profile_image']),
            'completed_count' => (int) $student->completed_count,
            'last_lesson_at' => $this->utcDate($student->last_lesson_at),
            'upcoming_booking_at' => $this->utcDate($student->upcoming_booking_at),
        ]);

        return response()->json(['data' => $data, 'meta' => $this->pagination($page)]);
    }

    public function history(Request $request, string $student): JsonResponse
    {
        $teacherId = $request->user()->id;
        User::query()->where('role', 'student')
            ->whereHas('studentBookings', fn (Builder $bookings) => $bookings->forTeacher($teacherId))
            ->findOrFail($student, ['id']);
        $filters = $request->validate(['page' => 'sometimes|required|integer|min:1']);
        $page = Booking::query()->forTeacher($teacherId)->where('student_id', $student)
            ->with('lesson:id,title')->orderByDesc('id')
            ->paginate(10, ['id', 'lesson_id', 'status', 'starts_at', 'ends_at', 'teacher_feedback'], 'page', $filters['page'] ?? 1);
        $data = $page->getCollection()->map(fn (Booking $booking) => [
            ...$booking->only(['id', 'status', 'starts_at', 'ends_at']),
            'lesson' => $booking->lesson->title,
            'teacher_feedback' => $booking->status === 'completed' ? $booking->teacher_feedback : null,
        ]);

        return response()->json(['data' => $data, 'meta' => $this->pagination($page)]);
    }

    public function updateFeedback(Request $request, string $booking): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $booking) {
            $record = Booking::query()->forTeacher($request->user()->id)->lockForUpdate()->findOrFail($booking);
            abort_unless($record->status === 'completed', 409, 'Only completed bookings can have feedback.');
            $fields = $request->validate([
                'teacher_feedback' => ['bail', 'required', 'string', function (string $attribute, string $value, \Closure $fail) {
                    if (strlen($value) > 65535) {
                        $fail('الملاحظة أطول من الحد المسموح.');
                    }
                }],
            ]);
            $record->teacher_feedback = $fields['teacher_feedback'];
            $record->save();

            return $record;
        });

        return response()->json(['data' => $record->only(['id', 'teacher_feedback'])]);
    }

    private function utcDate(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }

    private function pagination(LengthAwarePaginator $page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()];
    }
}
