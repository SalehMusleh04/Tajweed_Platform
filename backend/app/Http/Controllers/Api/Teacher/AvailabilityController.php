<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\TeacherAvailability;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AvailabilityController extends Controller
{
    private const FIELDS = ['id', 'day_of_week', 'start_time', 'end_time', 'is_available'];

    public function index(Request $request): JsonResponse
    {
        $teacher = $request->user();

        return response()->json([
            'data' => $this->weeklyPeriods($teacher)
                ->orderBy('day_of_week')->orderBy('start_time')->orderBy('id')
                ->get(self::FIELDS),
            'meta' => ['timezone' => $teacher->timezone],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $teacher = $request->user();
        $fields = $this->validatePeriod($request, creating: true);
        $record = DB::transaction(function () use ($teacher, $fields) {
            $this->lockSchedule($teacher);
            $record = $teacher->teacherAvailabilities()->make(['is_available' => true, ...$fields]);
            $this->savePeriod($teacher, $record);

            return $record;
        });

        return response()->json(['data' => $record->only(self::FIELDS)], 201);
    }

    public function update(Request $request, string $period): JsonResponse
    {
        $teacher = $request->user();
        $record = DB::transaction(function () use ($request, $teacher, $period) {
            $this->lockSchedule($teacher);
            $record = $this->weeklyPeriods($teacher)->findOrFail($period);
            $record->fill($this->validatePeriod($request));
            $this->savePeriod($teacher, $record);

            return $record;
        });

        return response()->json(['data' => $record->only(self::FIELDS)]);
    }

    public function destroy(Request $request, string $period): Response
    {
        $teacher = $request->user();
        DB::transaction(function () use ($teacher, $period) {
            $this->lockSchedule($teacher);
            $this->weeklyPeriods($teacher)->findOrFail($period)->delete();
        });

        return response()->noContent();
    }

    private function validatePeriod(Request $request, bool $creating = false): array
    {
        $required = $creating ? 'required' : 'sometimes|required';
        return $request->validate([
            'day_of_week' => $required.'|integer|between:0,6',
            'start_time' => $required.'|date_format:H:i',
            'end_time' => $required.'|date_format:H:i',
            'is_available' => 'sometimes|required|boolean',
            'teacher_id' => 'prohibited',
            'specific_date' => 'prohibited',
            'id' => 'prohibited',
        ]);
    }

    private function lockSchedule(User $teacher): void
    {
        // Serialize writes even when this teacher has no availability rows yet.
        User::query()->whereKey($teacher->id)->lockForUpdate()->firstOrFail();
    }

    private function savePeriod(User $teacher, TeacherAvailability $period): void
    {
        $period->start_time = $this->withSeconds($period->start_time);
        $period->end_time = $this->withSeconds($period->end_time);
        if ($period->start_time >= $period->end_time) {
            throw ValidationException::withMessages(['end_time' => 'وقت النهاية يجب أن يكون بعد وقت البداية.']);
        }

        if ($period->is_available) {
            $overlap = $this->weeklyPeriods($teacher)
                ->where('day_of_week', $period->day_of_week)
                ->where('is_available', true)
                ->when($period->exists, fn ($query) => $query->where('id', '!=', $period->id))
                ->where('start_time', '<', $period->end_time)
                ->where('end_time', '>', $period->start_time)
                ->exists();

            abort_if($overlap, 409, 'This period overlaps an active availability period.');
        }

        $period->save();
    }

    private function withSeconds(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }

    private function weeklyPeriods(User $teacher): HasMany
    {
        return $teacher->teacherAvailabilities()
            ->whereNull('specific_date')
            ->whereNotNull('day_of_week')
            ->whereNotNull('start_time')
            ->whereNotNull('end_time');
    }
}
