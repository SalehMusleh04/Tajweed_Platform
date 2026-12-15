<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Teacher\SaveLessonRequest;
use App\Models\CurriculumLesson;
use App\Models\Lesson;
use App\Models\Topic;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonController extends Controller
{
    private const LESSON_FIELDS = [
        'id', 'topic_id', 'curriculum_lesson_id', 'title', 'duration_minutes', 'price_credits', 'status', 'is_active',
    ];
    private const RELATIONS = ['topic:id,name,level,is_active', 'curriculumLesson:id,topic_id,title,is_active'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['page' => 'sometimes|required|integer|min:1']);
        $page = $request->user()->lessons()
            ->with(self::RELATIONS)
            ->orderByDesc('id')
            ->paginate(10, self::LESSON_FIELDS, 'page', $filters['page'] ?? 1);

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, string $lesson): JsonResponse
    {
        $record = $request->user()->lessons()->with(self::RELATIONS)
            ->findOrFail($lesson, [...self::LESSON_FIELDS, 'description', 'rejection_reason']);

        return response()->json(['data' => $record]);
    }

    public function topics(Request $request): JsonResponse
    {
        $filters = $request->validate(['level' => 'sometimes|required|in:تأسيسي,تكميلي,متقدم']);
        $topics = Topic::where('is_active', true)
            ->when(isset($filters['level']), fn ($query) => $query->where('level', $filters['level']))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'level']);

        return response()->json(['data' => $topics]);
    }

    public function curriculumLessons(Topic $topic): JsonResponse
    {
        abort_unless($topic->is_active, 404);

        return response()->json(['data' => $topic->curriculumLessons()->where('is_active', true)
            ->orderBy('id')->get(['id', 'topic_id', 'title'])]);
    }

    public function store(SaveLessonRequest $request): JsonResponse
    {
        $record = $this->save(function () use ($request) {
            $fields = $this->resolveDetails($request);
            $record = $request->user()->lessons()->make($fields);
            $record->status = 'pending';
            $record->save();

            return $record->refresh();
        });

        return $this->savedLesson($record, 201);
    }

    public function update(SaveLessonRequest $request, string $lesson): JsonResponse
    {
        $record = $this->save(function () use ($request, $lesson) {
            $record = $request->user()->lessons()->lockForUpdate()->findOrFail($lesson);
            $record->update($this->resolveDetails($request, $record));

            return $record;
        });

        return $this->savedLesson($record);
    }

    public function activation(Request $request, string $lesson): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $lesson) {
            $record = $request->user()->lessons()->lockForUpdate()->findOrFail($lesson);
            abort_unless($record->status === 'approved', 409, 'Only approved lessons can change activation.');
            $request->validate(['is_active' => 'required|boolean', ...SaveLessonRequest::PROTECTED_FIELDS]);
            $record->is_active = $request->boolean('is_active');
            $record->save();

            return $record;
        });

        return $this->savedLesson($record);
    }

    public function resubmit(Request $request, string $lesson): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $lesson) {
            $record = $request->user()->lessons()->lockForUpdate()->findOrFail($lesson);
            abort_unless($record->status === 'rejected', 409, 'Only rejected lessons can be resubmitted.');
            $request->validate(['is_active' => 'prohibited', ...SaveLessonRequest::PROTECTED_FIELDS]);
            $record->status = 'pending';
            $record->rejection_reason = null;
            $record->save();

            return $record;
        });

        return $this->savedLesson($record);
    }

    private function resolveDetails(SaveLessonRequest $request, ?Lesson $lesson = null): array
    {
        $fields = $request->validated();
        $id = $fields['curriculum_lesson_id'] ?? $lesson?->curriculum_lesson_id;
        if ($lesson && $lesson->curriculum_lesson_id === null) {
            if (array_intersect(['curriculum_lesson_id', 'topic_id', 'level', 'duration_minutes'], array_keys($fields))) {
                throw ValidationException::withMessages(['curriculum_lesson_id' => 'ربط الدرس القديم يتطلب اعتمادًا.']);
            }

            return $fields;
        }

        $curriculum = CurriculumLesson::query()->lockForUpdate()->find($id);
        $topic = $curriculum?->topic()->lockForUpdate()->first();
        $retainingSelection = $lesson && (int) $id === (int) $lesson->curriculum_lesson_id;
        if (! $topic || (! $retainingSelection && (! $topic->is_active || ! $curriculum->is_active))) {
            throw ValidationException::withMessages(['curriculum_lesson_id' => 'اختر عنوانًا منهجيًا نشطًا.']);
        }
        if (isset($fields['topic_id']) && (int) $fields['topic_id'] !== $topic->id) {
            throw ValidationException::withMessages(['topic_id' => 'العنوان لا ينتمي لهذا الموضوع.']);
        }
        if (isset($fields['level']) && $fields['level'] !== $topic->level) {
            throw ValidationException::withMessages(['level' => 'المستوى لا يطابق الموضوع.']);
        }

        $duplicate = $request->user()->lessons()->where('curriculum_lesson_id', $curriculum->id)
            ->where('duration_minutes', $fields['duration_minutes'] ?? $lesson->duration_minutes)
            ->when($lesson, fn ($query) => $query->whereKeyNot($lesson->id))
            ->exists();
        if ($duplicate) {
            $this->duplicateOffering();
        }

        unset($fields['level']);

        return array_replace($fields, [
            'curriculum_lesson_id' => $curriculum->id, 'topic_id' => $topic->id, 'title' => $curriculum->title,
        ]);
    }

    private function save(callable $operation): Lesson
    {
        try {
            return DB::transaction($operation, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->duplicateOffering();
        }
    }

    private function duplicateOffering(): never
    {
        throw ValidationException::withMessages(['duration_minutes' => 'لديك عرض لهذا العنوان بالمدة نفسها.']);
    }

    private function savedLesson(Lesson $lesson, int $status = 200): JsonResponse
    {
        $data = $lesson->only([...self::LESSON_FIELDS, 'description', 'rejection_reason']);
        $data += $lesson->load(self::RELATIONS)->relationsToArray();

        return response()->json(['data' => $data], $status);
    }
}
