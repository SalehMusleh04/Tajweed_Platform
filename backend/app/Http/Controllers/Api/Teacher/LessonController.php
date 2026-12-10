<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LessonController extends Controller
{
    private const LESSON_FIELDS = [
        'id', 'topic_id', 'title', 'duration_minutes', 'price_credits', 'status', 'is_active',
    ];
    private const TOPIC_RELATION = 'topic:id,name,level,is_active';

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['page' => 'sometimes|required|integer|min:1']);
        $page = $request->user()->lessons()
            ->with(self::TOPIC_RELATION)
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
        $record = $request->user()->lessons()->with(self::TOPIC_RELATION)
            ->findOrFail($lesson, [...self::LESSON_FIELDS, 'description', 'rejection_reason']);

        return response()->json(['data' => $record]);
    }

    public function topics(): JsonResponse
    {
        $topics = Topic::where('is_active', true)->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'level']);

        return response()->json(['data' => $topics]);
    }

    public function store(Request $request): JsonResponse
    {
        $record = DB::transaction(function () use ($request) {
            $fields = $this->validateDetails($request);
            $record = $request->user()->lessons()->make($fields);
            $record->status = 'pending';
            $record->save();

            return $record->refresh();
        });

        return $this->savedLesson($record, 201);
    }

    public function update(Request $request, string $lesson): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $lesson) {
            $record = $request->user()->lessons()->lockForUpdate()->findOrFail($lesson);
            $record->update($this->validateDetails($request, $record));

            return $record;
        });

        return $this->savedLesson($record);
    }

    public function activation(Request $request, string $lesson): JsonResponse
    {
        $record = DB::transaction(function () use ($request, $lesson) {
            $record = $request->user()->lessons()->lockForUpdate()->findOrFail($lesson);
            abort_unless($record->status === 'approved', 409, 'Only approved lessons can change activation.');
            $request->validate(['is_active' => 'required|boolean', ...$this->protectedFields()]);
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
            $request->validate(['is_active' => 'prohibited', ...$this->protectedFields()]);
            $record->status = 'pending';
            $record->rejection_reason = null;
            $record->save();

            return $record;
        });

        return $this->savedLesson($record);
    }

    private function validateDetails(Request $request, ?Lesson $lesson = null): array
    {
        $required = $lesson ? ['sometimes', 'required'] : ['required'];
        $rules = [
            'topic_id' => [...$required, 'integer', Rule::exists('topics', 'id')->where(
                fn ($query) => $query->where(function ($query) use ($lesson) {
                    $query->where('is_active', true);
                    if ($lesson) {
                        $query->orWhere('id', $lesson->topic_id);
                    }
                })
            )],
            'title' => [...$required, 'string', 'max:255'],
            'description' => ['bail', ...$required, 'string', function (string $attribute, string $value, \Closure $fail) {
                if (strlen($value) > 65535) {
                    $fail('وصف الدرس أطول من الحد المسموح.');
                }
            }],
            'duration_minutes' => [...$required, 'integer', 'min:1', 'max:255'],
            'price_credits' => [...$required, 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'is_active' => 'prohibited',
            ...$this->protectedFields(),
        ];

        $fields = $request->validate($rules);

        return array_intersect_key($fields, array_flip((new Lesson)->getFillable()));
    }

    private function protectedFields(): array
    {
        return [
            'id' => 'prohibited',
            'teacher_id' => 'prohibited',
            'status' => 'prohibited',
            'rejection_reason' => 'prohibited',
        ];
    }

    private function savedLesson(Lesson $lesson, int $status = 200): JsonResponse
    {
        $data = $lesson->only([...self::LESSON_FIELDS, 'description', 'rejection_reason']);
        $data['topic'] = $lesson->load(self::TOPIC_RELATION)->topic;

        return response()->json(['data' => $data], $status);
    }
}
