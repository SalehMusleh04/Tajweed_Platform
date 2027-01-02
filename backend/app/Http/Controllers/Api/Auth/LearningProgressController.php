<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\LearningProgress;
use Illuminate\Http\Request;

class LearningProgressController extends Controller
{
    public function __construct(private LearningProgress $progress) {}

    public function overview(Request $request)
    {
        return response()->json(['data' => $this->progress->overview($this->student($request))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request)
    {
        $id = $this->student($request);
        $feedback = $request->boolean('feedback');
        $page = $this->progress->completed($id)
            ->when($feedback, fn ($query) => $query->where(fn ($query) => $query->has('lessonProgress')
                ->orWhere(fn ($query) => $query->whereNotNull('teacher_feedback')->where('teacher_feedback', '<>', ''))))
            ->with(['lesson:id,title,teacher_id,curriculum_lesson_id', 'lesson.curriculumLesson:id,title',
                'lesson.teacher' => fn ($query) => $query->withTrashed()->select('id', 'first_name', 'last_name'), 'lessonProgress'])
            ->orderByDesc('ends_at')->orderByDesc('id')->paginate(15)->through(fn ($booking) => [
                ...$booking->only(['id', 'starts_at', 'ends_at', 'is_trial']),
                'title' => $booking->lesson->curriculumLesson?->title ?? $booking->lesson->title,
                'teacher' => $booking->lesson->teacher?->only(['first_name', 'last_name']),
                'teacher_feedback' => $booking->teacher_feedback,
                'report' => $booking->lessonProgress?->only([
                    'id', 'understanding_level', 'mastery_status', 'teacher_notes', 'recommendations',
                ]),
            ]);

        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function recommendations(Request $request)
    {
        return response()->json($this->progress->finalized($this->student($request))
            ->whereNotNull('recommendations')->where('recommendations', '<>', '')
            ->paginate(15)->through(LearningProgress::details(...)))->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, int $report)
    {
        return $this->readReport($request, $report);
    }

    public function teacherReport(Request $request, int $booking)
    {
        $record = Booking::forTeacher($request->user()->id)->with('lessonProgress')->findOrFail($booking);
        return response()->json(['data' => [
            'editable' => LearningProgress::attended(Booking::whereKey($record->id), ['awaiting_approval', 'completed'])->exists(),
            'report' => $record->lessonProgress,
        ]]);
    }

    public function save(Request $request, int $booking)
    {
        $fields = $request->validate([
            'understanding_level' => 'required|in:needs_practice,good,excellent',
            'mastery_status' => 'required|in:in_progress,mastered',
            'teacher_notes' => 'present|nullable|string|max:2000',
            'recommendations' => 'present|nullable|string|max:2000',
            'student_id' => 'missing', 'teacher_id' => 'missing', 'booking_id' => 'missing',
        ]);
        [$report, $created] = $this->progress->save($request->user()->id, $booking, $fields);

        return response()->json(['data' => $report], $created ? 201 : 200);
    }

    public function adminIndex(Request $request)
    {
        $filters = $request->validate([
            'student_id' => 'sometimes|integer|min:1', 'teacher_id' => 'sometimes|integer|min:1',
            'topic_id' => 'sometimes|integer|min:1', 'level' => 'sometimes|in:'.implode(',', LearningProgress::LEVELS),
            'understanding_level' => 'sometimes|in:needs_practice,good,excellent',
            'mastery_status' => 'sometimes|in:in_progress,mastered',
        ]);
        $query = $this->progress->reports()->latest('id');
        foreach ($filters as $field => $value) {
            match ($field) {
                'student_id' => $query->whereRelation('booking', 'student_id', $value),
                'teacher_id', 'topic_id' => $query->whereRelation('booking.lesson', $field, $value),
                'level' => $query->whereRelation('booking.lesson.topic', 'level', $value),
                default => $query->where($field, $value),
            };
        }

        return response()->json($query->paginate(20)->through(fn ($report) => [
            ...$report->only(['id', 'booking_id', 'understanding_level', 'mastery_status']),
            'student_id' => $report->booking->student_id, 'teacher_id' => $report->booking->lesson->teacher_id,
            'title' => $report->booking->lesson->title, 'status' => $report->booking->status,
        ]));
    }

    public function adminShow(int $report)
    {
        $record = $this->progress->reports()->findOrFail($report);
        return response()->json(['data' => [
            ...LearningProgress::details($record),
            'student_id' => $record->booking->student_id, 'teacher_id' => $record->booking->lesson->teacher_id,
        ]]);
    }

    private function readReport(Request $request, int $report)
    {
        $record = $this->progress->finalized($this->student($request))->findOrFail($report);
        return response()->json(['data' => LearningProgress::details($record)]);
    }

    private function student(Request $request): int
    {
        $actor = $request->user();
            abort_unless($actor->role === 'student' && $actor->hasIndependentCredentials(), 403);
            return $actor->id;
    }
}
