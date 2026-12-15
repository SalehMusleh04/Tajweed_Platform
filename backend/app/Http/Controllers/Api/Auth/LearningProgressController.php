<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\LearningProgress;
use App\Services\ManagedChildren;
use Illuminate\Http\Request;

class LearningProgressController extends Controller
{
    public function __construct(private LearningProgress $progress, private ManagedChildren $children) {}

    public function overview(Request $request, ?int $student = null)
    {
        return response()->json(['data' => $this->progress->overview($this->student($request, $student))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $request, ?int $student = null)
    {
        $id = $this->student($request, $student);
        $self = $student === null && $request->user()->role === 'student' && !$request->attributes->has('effective_child');
        $feedback = $self && $request->boolean('feedback');
        $page = $this->progress->completed($id)
            ->when($feedback, fn ($query) => $query->where(fn ($query) => $query->has('lessonProgress')
                ->orWhere(fn ($query) => $query->whereNotNull('teacher_feedback')->where('teacher_feedback', '<>', ''))))
            ->with(['lesson:id,title,teacher_id,curriculum_lesson_id', 'lesson.curriculumLesson:id,title',
                'lesson.teacher' => fn ($query) => $query->withTrashed()->select('id', 'first_name', 'last_name'), 'lessonProgress'])
            ->orderByDesc('ends_at')->orderByDesc('id')->paginate(15)->through(fn ($booking) => [
                ...$booking->only(['id', 'starts_at', 'ends_at', 'is_trial']),
                'title' => $booking->lesson->curriculumLesson?->title ?? $booking->lesson->title,
                ...($self ? ['teacher' => $booking->lesson->teacher?->only(['first_name', 'last_name']),
                    'teacher_feedback' => $booking->teacher_feedback] : []),
                'report' => $booking->lessonProgress?->only([
                    'id', 'understanding_level', 'mastery_status', 'teacher_notes', 'recommendations',
                ]),
            ]);

        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function recommendations(Request $request, ?int $student = null)
    {
        return response()->json($this->progress->finalized($this->student($request, $student))
            ->whereNotNull('recommendations')->where('recommendations', '<>', '')
            ->paginate(15)->through(LearningProgress::details(...)))->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request, int $report)
    {
        return $this->readReport($request, null, $report);
    }

    public function childReport(Request $request, int $student, int $report)
    {
        return $this->readReport($request, $student, $report);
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

    private function readReport(Request $request, ?int $student, int $report)
    {
        $record = $this->progress->finalized($this->student($request, $student))->findOrFail($report);
        return response()->json(['data' => LearningProgress::details($record)]);
    }

    private function student(Request $request, ?int $id): int
    {
        $child = $request->attributes->get('effective_child');
        if ($child) {
            return $child->id;
        }
        $actor = $request->user();
        if ($id === null) {
            abort_unless($actor->role === 'student' && !$actor->isManagedChild(), 403);
            return $actor->id;
        }

        abort_unless($actor->canManageChildren(), 403);
        $child = $this->children->owned($actor, $id);
        abort_unless($child->status === 'active', 404);
        return $child->id;
    }
}
