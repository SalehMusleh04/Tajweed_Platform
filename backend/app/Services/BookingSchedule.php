<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Lesson;
use App\Models\TeacherAvailability;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BookingSchedule
{
    public function offerings(): Builder
    {
        return Lesson::query()->withActiveCurriculum()->where('status','approved')->where('is_active',true)
            ->whereIn('duration_minutes',[30,45,60])->whereHas('teacher',fn ($q) => $q
                ->adults()->where('role','teacher')->where('status','active')->whereRelation('teacherProfile','approval_status','approved'));
    }

    public function lockOffering(int $id, int $teacherId): Lesson
    {
        $lesson = Lesson::where('teacher_id',$teacherId)->lockForUpdate()->findOrFail($id);
        $curriculum = $lesson->curriculumLesson()->lockForUpdate()->first();
        $topic = $curriculum?->topic()->lockForUpdate()->first();
        $teacher = User::adults()->lockForUpdate()->findOrFail($teacherId);
        $profile = $teacher->teacherProfile()->lockForUpdate()->first();
        abort_unless($curriculum?->is_active && $topic?->is_active && $topic->id === $lesson->topic_id
            && $teacher->role === 'teacher' && $teacher->status === 'active' && $profile?->approval_status === 'approved'
            && $lesson->is_active && $lesson->status === 'approved' && in_array($lesson->duration_minutes,[30,45,60],true),404);
        $lesson->setRelation('teacher',$teacher->setRelation('teacherProfile',$profile));
        return $lesson;
    }

    public function covers(Lesson $lesson, int $student, CarbonImmutable $start, ?int $except = null): bool
    {
        if ($start->lt(now()->addHours(2)) || $start->gt(now()->addDays(30))) return false;
        $end = $start->addMinutes($lesson->duration_minutes);
        $local = $start->setTimezone(Booking::REPORTING_TIMEZONE);
        $endLocal = $end->setTimezone(Booking::REPORTING_TIMEZONE);
        if (!$local->isSameDay($endLocal)) return false;
        $availability = TeacherAvailability::where('teacher_id',$lesson->teacher_id)
            ->where(fn ($q) => $q->whereDate('specific_date',$local->toDateString())->orWhere(
                fn ($q) => $q->whereNull('specific_date')->where('day_of_week',$local->dayOfWeek)
            ))->get();
        return $this->periodCovers($availability, $local, $endLocal) && !$this->conflictingBookings()
            ->where('starts_at','<',$end->utc())->where('ends_at','>',$start->utc())
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->where('student_id',$student)->orWhereHas('lesson',
                fn ($q) => $q->where('teacher_id',$lesson->teacher_id)))->exists();
    }

    private function conflictingBookings(): Builder
    {
        return Booking::query()->whereNotIn('bookings.status', ['cancelled', 'no_show']);
    }

    private function periodCovers(Collection $periods, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $from = $start->format('H:i:s');
        $until = $end->format('H:i:s');
        return $periods->where('is_available', true)->contains(fn ($period) =>
            $period->start_time <= $from && $period->end_time >= $until)
            && !$periods->where('is_available', false)->contains(fn ($period) =>
                (!$period->start_time || $period->start_time < $until)
                && (!$period->end_time || $period->end_time > $from));
    }

    public function preview(Collection $durationsByTeacher, CarbonImmutable $firstDay, int $days, int $limit, ?int $student = null, ?int $except = null): array
    {
        if ($durationsByTeacher->isEmpty()) return [];
        $until = $firstDay->addDays($days);
        $now = CarbonImmutable::now(Booking::REPORTING_TIMEZONE);
        $notice = $now->addHours(2);
        $deadline = $now->addDays(30);
        $ids = $durationsByTeacher->keys();
        $periods = TeacherAvailability::whereIn('teacher_id', $ids)
            ->where(fn ($query) => $query->whereNull('specific_date')->orWhere(fn ($specific) => $specific
                ->where('specific_date', '>=', $firstDay->toDateString())
                ->where('specific_date', '<', $until->toDateString())))->get()->groupBy('teacher_id');
        $conflicts = $this->conflictingBookings()->join('lessons', 'lessons.id', '=', 'bookings.lesson_id')
            ->when($except, fn ($query) => $query->where('bookings.id', '<>', $except))
            ->where('starts_at', '<', $until->utc())->where('ends_at', '>', $firstDay->utc())
            ->where(fn ($query) => $query->whereIn('lessons.teacher_id', $ids)
                ->when($student, fn ($query) => $query->orWhere('bookings.student_id', $student)))
            ->get(['lessons.teacher_id', 'bookings.student_id', 'starts_at', 'ends_at']);
        $studentConflicts = $student ? $conflicts->where('student_id', $student) : collect();
        $byTeacher = $conflicts->groupBy('teacher_id');
        $slots = [];
        foreach ($durationsByTeacher as $teacher => $durations) {
            $busy = ($byTeacher->get($teacher) ?? collect())->concat($studentConflicts);
            $schedule = $periods->get($teacher) ?? collect();
            for ($day = $firstDay; $day->lt($until); $day = $day->addDay()) {
                $periodsForDay = $schedule->filter(fn ($period) => $period->specific_date
                    ? $period->specific_date->toDateString() === $day->toDateString()
                    : $period->day_of_week === $day->dayOfWeek);
                if (!$periodsForDay->where('is_available', true)->count()) continue;
                for ($start = $day; $start->lt($day->addDay()) && $start->lte($deadline); $start = $start->addMinutes(15)) {
                    if ($start->lt($notice)) continue;
                    foreach ($durations as $duration) {
                        $end = $start->addMinutes($duration);
                        if (!$start->isSameDay($end) || !$this->periodCovers($periodsForDay, $start, $end)
                            || $busy->contains(fn ($booking) => $booking->starts_at->lt($end) && $booking->ends_at->gt($start))) continue;
                        $slots[$teacher][] = ['starts_at' => $start->utc()->toISOString(), 'duration' => $duration];
                        if (count($slots[$teacher]) >= $limit) break 3;
                    }
                }
            }
        }
        return $slots;
    }

    public function trialAvailable(Lesson $lesson, int $student): bool
    {
        return $lesson->duration_minutes === 30 && $lesson->teacher->teacherProfile?->offers_free_trial
            && $this->hasTrialEntitlement($student);
    }

    public function hasTrialEntitlement(int $student): bool
    {
        return $this->trialStatus($student) === 'eligible';
    }

    public function trialStatus(int $student): string
    {
        $statuses = $this->conflictingBookings()->where('student_id', $student)->where('is_trial', true)
            ->distinct()->pluck('status');
        return $statuses->contains('completed') ? 'trial_completed' : ($statuses->isEmpty() ? 'eligible' : 'trial_active');
    }
}
