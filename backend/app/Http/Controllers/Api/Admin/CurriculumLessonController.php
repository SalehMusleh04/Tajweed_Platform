<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\SaveCurriculumLessonRequest;
use App\Models\CurriculumLesson;
use App\Models\Topic;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CurriculumLessonController extends Controller
{
    public function index(Topic $topic): JsonResponse
    {
        return response()->json([
            'data' => $topic->curriculumLessons()->withCount('lessons')->orderByDesc('id')->get(),
        ]);
    }

    public function show(Topic $topic, CurriculumLesson $curriculumLesson): JsonResponse
    {
        return response()->json(['data' => $curriculumLesson->loadCount('lessons')]);
    }

    public function store(SaveCurriculumLessonRequest $request, Topic $topic): JsonResponse
    {
        return $this->save(fn () => DB::transaction(function () use ($request, $topic) {
            $parent = Topic::query()->lockForUpdate()->findOrFail($topic->id);

            return response()->json([
                'data' => $parent->curriculumLessons()->create($request->validated())->refresh(),
            ], 201);
        }, attempts: 3));
    }

    public function update(SaveCurriculumLessonRequest $request, Topic $topic, CurriculumLesson $curriculumLesson): JsonResponse
    {
        return $this->save(fn () => DB::transaction(function () use ($request, $topic, $curriculumLesson) {
            $record = $topic->curriculumLessons()->lockForUpdate()->findOrFail($curriculumLesson->id);
            $record->fill($request->validated());
            abort_if($record->isDirty(['title', 'topic_id']) && $record->lessons()->exists(), 409,
                'هذا العنوان مرتبط بعروض معلّمين.');
            if ($record->isDirty('topic_id') && ! Topic::query()->lockForUpdate()->find($record->topic_id)) {
                throw ValidationException::withMessages(['topic_id' => 'الموضوع غير متاح.']);
            }
            $record->save();

            return response()->json(['data' => $record->loadCount('lessons')]);
        }, attempts: 3));
    }

    public function destroy(Topic $topic, CurriculumLesson $curriculumLesson): Response
    {
        return DB::transaction(function () use ($topic, $curriculumLesson) {
            $record = $topic->curriculumLessons()->lockForUpdate()->findOrFail($curriculumLesson->id);
            abort_if($record->lessons()->exists(), 409, 'هذا العنوان مرتبط بعروض معلّمين.');
            $record->delete();

            return response()->noContent();
        }, attempts: 3);
    }

    private function save(callable $operation): JsonResponse
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => 'هذا العنوان موجود في الموضوع.']);
        }
    }
}
