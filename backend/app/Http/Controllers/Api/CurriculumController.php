<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CurriculumLesson;
use App\Models\Topic;
use App\Services\BookingSchedule;
use App\Services\LearningProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CurriculumController extends Controller
{
    public const LEVELS = ['foundation' => 'تأسيسي', 'intermediate' => 'تكميلي', 'advanced' => 'متقدم'];

    public function index()
    {
        $topics = $this->topics()->select(['id', 'level'])
            ->withCount(['curriculumLessons' => fn ($query) => $query->where('is_active', true)])
            ->addSelect(['first_title' => CurriculumLesson::query()->select('title')
                ->whereColumn('topic_id', 'topics.id')->where('is_active', true)->orderBy('id')->limit(1)])
            ->get()->groupBy('level');
        return ['data' => collect(self::LEVELS)->map(function ($name, $key) use ($topics) {
            $group = $topics->get($name, collect());
            return ['key' => $key, 'name' => $name, 'topic_count' => $group->count(),
                'lesson_count' => $group->sum('curriculum_lessons_count'),
                'outcomes' => $group->where('curriculum_lessons_count', '>', 0)->take(3)->pluck('first_title')->values()];
        })->values()];
    }

    public function level(string $level)
    {
        $name = self::LEVELS[$level] ?? abort(404);
        $topics = $this->topics()->where('level', $name)->withCount(['curriculumLessons' => fn ($q) => $q->where('is_active', true)])
            ->with(['curriculumLessons' => $this->activeLessons(...)])->get();
        return ['data' => ['key' => $level, 'name' => $name, 'topic_count' => $topics->count(),
            'lesson_count' => $topics->sum('curriculum_lessons_count'),
            'outcomes' => $topics->flatMap(fn ($topic) => $topic->curriculumLessons->take(1)->pluck('title'))->values(),
            'topics' => $topics->map(fn ($topic) => $topic->only(['id', 'name', 'description', 'curriculum_lessons_count']))]];
    }

    public function topic(string $level, int $topic, BookingSchedule $schedule)
    {
        $name = self::LEVELS[$level] ?? abort(404);
        $record = $this->topics()->where('level', $name)->with(['curriculumLessons' => $this->activeLessons(...)])->findOrFail($topic);
        $offered = $schedule->offerings()->where('topic_id', $record->id)->distinct()->pluck('curriculum_lesson_id')->flip();
        return ['data' => ['level' => $name, ...$record->only(['id', 'name', 'description']),
            'lessons' => $record->curriculumLessons->map(fn ($lesson) => [
                'id' => $lesson->id, 'title' => $lesson->title, 'has_offers' => $offered->has($lesson->id),
            ])]];
    }

    public function progress(Request $request, LearningProgress $progress)
    {
        $student = $request->user();
        abort_unless($student->role === 'student' && $student->hasIndependentCredentials(), 403);
        $topic = $request->validate(['topic_id' => 'required|integer|min:1'])['topic_id'];
        $record = $this->topics()->findOrFail($topic);
        $catalog = $record->curriculumLessons()->where('is_active', true)->orderBy('id')->pluck('id');
        $latest = $progress->latestAssessments($student->id, $catalog->all());
        $statuses = $catalog->map(fn ($id) => [
            'id' => $id,
            'status' => match ($latest->get($id)?->mastery_status) {
                'mastered' => 'completed', 'in_progress' => 'in_progress', default => 'not_started',
            },
        ]);
        $completed = $statuses->where('status', 'completed')->count();
        return response()->json(['data' => ['lessons' => $statuses, 'completed' => $completed,
            'total' => $catalog->count(), 'percentage' => $catalog->isEmpty() ? 0 : round(100 * $completed / $catalog->count(), 1)]])
            ->header('Cache-Control', 'private, no-store');
    }

    private function topics(): Builder
    {
        return Topic::query()->select(['id', 'name', 'level', 'description'])->where('is_active', true)->orderBy('id');
    }

    private function activeLessons($query): void
    {
        $query->select(['id', 'topic_id', 'title'])->where('is_active', true)->orderBy('id');
    }
}
