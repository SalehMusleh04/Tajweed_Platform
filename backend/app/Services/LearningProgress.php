<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CurriculumLesson;
use App\Models\LessonProgress;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class LearningProgress
{
    public const LEVELS = ['تأسيسي', 'تكميلي', 'متقدم'];

    public function __construct(private WorkflowNotifications $notifications) {}

    public static function attended(Builder $query, array $statuses = ['completed']): Builder
    {
        return $query->whereIn('status', $statuses)->where('ends_at', '<=', now())
            ->whereNotNull('teacher_confirmed_at')->whereNull('no_show_party')
            ->where(fn ($query) => $query->where('status', '<>', 'completed')->orWhereNotNull('completed_at'));
    }

    public function save(int $teacher, int $id, array $fields): array
    {
        return DB::transaction(function () use ($teacher, $id, $fields) {
            $booking = Booking::forTeacher($teacher)->lockForUpdate()->findOrFail($id);
            abort_unless(self::attended(Booking::whereKey($id), ['awaiting_approval', 'completed'])->exists(),
                409, 'التقرير متاح بعد تسجيل حضور الدرس وإتمامه.');
            $report = $booking->lessonProgress()->firstOrNew();
            $created = !$report->exists;
            $report->fill($fields);
            if ($report->isDirty()) {
                $recommendation = $report->isDirty('recommendations');
                $report->save();
                if ($booking->status === 'completed') {
                    $this->notifications->progress($report->id, $created, $recommendation);
                }
            }

            return [$report, $created];
        }, 3);
    }

    public function completed(int $student): Builder
    {
        return self::attended(Booking::where('student_id', $student));
    }

    public function reports(): Builder
    {
        return LessonProgress::query()->with(['booking.lesson.curriculumLesson.topic', 'booking.lesson.topic']);
    }

    public function finalized(int $student): Builder
    {
        return $this->reports()->whereHas('booking', fn (Builder $query) => self::attended($query)->where('student_id', $student))
            ->orderByDesc(Booking::select('ends_at')->whereColumn('bookings.id', 'lesson_progress.booking_id'))
            ->orderByDesc('booking_id');
    }

    public function overview(int $student): array
    {
        $duration = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(ABS(strftime('%s', ends_at) - strftime('%s', starts_at)) / 60 AS INTEGER)"
            : 'ABS(TIMESTAMPDIFF(MINUTE, starts_at, ends_at))';
        $attendance = $this->completed($student)->selectRaw("COUNT(*) AS sessions, SUM($duration) AS minutes")->first();
        $minutes = (int) $attendance->minutes;
        $reports = $this->finalized($student);

        return [
            'completed_lessons' => (int) $attendance->sessions, 'learning_minutes' => $minutes,
            'learning_hours' => round($minutes / 60, 2), 'assessed_sessions' => (clone $reports)->reorder()->count(),
            ...$this->curriculumSummary($this->latestCanonical($student)),
            'recent_assessments' => $reports->limit(5)->get()->map(self::details(...))->values(),
        ];
    }

    public function continuation(int $student): ?array
    {
        $latest = $this->latestCanonical($student);
        $report = $latest->first();
        if (!$report) return null;

        $lesson = $report->booking->lesson->curriculumLesson;
        $summary = $this->curriculumSummary($latest);
        $topic = $summary['topics']->firstWhere('id', $lesson->topic_id);
        return [
            'title' => $lesson->title, 'level' => $lesson->topic->level, 'topic' => $lesson->topic->name,
            'topic_id' => $lesson->topic_id, 'active_topic' => $lesson->topic->is_active,
            'recommendations' => $report->recommendations, 'mastery_status' => $report->mastery_status,
            'curriculum_progress' => $summary['mastery']['total'] ? $summary['mastery'] : null,
            'topic_progress' => $topic,
        ];
    }

    private function curriculumSummary(Collection $latest): array
    {
        $catalog = CurriculumLesson::with('topic')->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('is_active', true)->whereHas('topic', fn ($topic) => $topic->where('is_active', true)))
            ->orWhereIn('id', $latest->keys()))->orderBy('id')->get();
        $lessons = $catalog->map(function (CurriculumLesson $lesson) use ($latest) {
            $assessment = $latest->get($lesson->id);
            return [
                'id' => $lesson->id, 'title' => $lesson->title, 'topic_id' => $lesson->topic_id,
                'topic' => $lesson->topic->name, 'level' => $lesson->topic->level,
                'active' => $lesson->is_active && $lesson->topic->is_active,
                'mastery_status' => $assessment?->mastery_status,
                'understanding_level' => $assessment?->understanding_level,
                'report_id' => $assessment?->id,
            ];
        });
        $active = $lessons->where('active', true);
        $byTopic = $active->groupBy('topic_id');
        $count = static function ($group): array {
            $mastered = $group->where('mastery_status', 'mastered')->count();
            return ['mastered' => $mastered, 'total' => $group->count(), 'assessed' => $group->whereNotNull('report_id')->count(),
                'practice' => $group->where('understanding_level', 'needs_practice')->count(),
                'percentage' => $group->isEmpty() ? 0 : round(100 * $mastered / $group->count(), 1)];
        };

        return [
            'mastery' => $count($active), 'lessons' => $lessons->values(),
            'levels' => collect(self::LEVELS)->map(fn ($level) => ['name' => $level, ...$count($active->where('level', $level))]),
            'topics' => Topic::where('is_active', true)->orderBy('id')->get(['id', 'name', 'level'])->map(fn (Topic $topic) => [
                ...$topic->only(['id', 'name', 'level']), ...$count($byTopic->get($topic->id, collect())),
            ]),
            'practice' => $active->where('understanding_level', 'needs_practice')->values(),
        ];
    }

    public function latestAssessments(int $student, array $lessonIds): \Illuminate\Support\Collection
    {
        return $lessonIds ? $this->latestCanonical($student, $lessonIds) : collect();
    }

    private function latestCanonical(int $student, ?array $lessonIds = null): Collection
    {
        $ranked = $this->finalized($student)->reorder()
            ->join('bookings', 'bookings.id', '=', 'lesson_progress.booking_id')
            ->join('lessons', 'lessons.id', '=', 'bookings.lesson_id')
            ->whereNotNull('lessons.curriculum_lesson_id')
            ->when($lessonIds !== null, fn ($query) => $query->whereIn('lessons.curriculum_lesson_id', $lessonIds))
            ->selectRaw('lesson_progress.id, ROW_NUMBER() OVER (
                PARTITION BY lessons.curriculum_lesson_id ORDER BY bookings.ends_at DESC, bookings.id DESC
            ) AS curriculum_rank');
        $ids = DB::query()->fromSub($ranked, 'ranked_reports')->where('curriculum_rank', 1)->select('id');
        return $this->finalized($student)->whereIn('lesson_progress.id', $ids)->get()
            ->keyBy(fn ($report) => $report->booking->lesson->curriculum_lesson_id);
    }

    public static function details(LessonProgress $report): array
    {
        $booking = $report->booking;
        $lesson = $booking->lesson;
        return [
            ...$report->only(['id', 'booking_id', 'understanding_level', 'mastery_status', 'teacher_notes', 'recommendations', 'updated_at']),
            'title' => $lesson->curriculumLesson?->title ?? $lesson->title,
            'curriculum_lesson_id' => $lesson->curriculumLesson?->is_active && $lesson->curriculumLesson->topic?->is_active
                ? $lesson->curriculum_lesson_id : null,
            'topic' => $lesson->topic?->name, 'level' => $lesson->topic?->level,
            'ends_at' => $booking->ends_at, 'status' => $booking->status, 'is_trial' => $booking->is_trial,
        ];
    }
}
