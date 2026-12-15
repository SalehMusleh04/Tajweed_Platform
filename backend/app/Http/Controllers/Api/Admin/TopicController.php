<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Topic\StoreTopicRequest;
use App\Http\Requests\Api\Admin\Topic\UpdateTopicRequest;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TopicController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
{
    $request->validate([
        'level' => 'sometimes|required|in:تأسيسي,تكميلي,متقدم',
    ]);

    $query = Topic::query();

    if ($request->filled('level')) {
        $query->where('level', $request->level);
    }

    $topics = $query->orderByDesc('id')->get();

    return response()->json([
        'data' => $topics,
    ], 200);
}

    /**
     * Store a newly created resource in storage.
     */
     public function store(StoreTopicRequest $request)
    {
        $topic = Topic::create($request->validated());

        return response()->json([
            'message' => 'Topic created successfully',
            'data' => $topic
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Topic $topic)
    {
         return response()->json([
            'data' => $topic
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
    UpdateTopicRequest $request,
    Topic $topic
) {
    $topic = DB::transaction(function () use ($request, $topic) {
        $record = Topic::query()->lockForUpdate()->findOrFail($topic->id);
        $record->fill($request->validated());
        abort_if($record->isDirty(['name', 'level'])
            && ($record->lessons()->exists() || $record->curriculumLessons()->exists()),
            409, 'هذا الموضوع مرتبط بدروس.');
        $record->save();
        return $record;
    }, attempts: 3);

    return response()->json([
        'message' => 'Topic updated successfully',
        'data' => $topic
    ], 200);
}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Topic $topic)
{
    return DB::transaction(function () use ($topic) {
        $record = Topic::query()->lockForUpdate()->findOrFail($topic->id);
        abort_if($record->lessons()->exists() || $record->curriculumLessons()->exists(),
            409, 'لا يمكن حذف موضوع مرتبط بدروس.');
        $record->delete();
        return response()->noContent();
    }, attempts: 3);
}
}
