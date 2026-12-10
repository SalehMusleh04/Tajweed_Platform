<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Topic\StoreTopicRequest;
use App\Http\Requests\Api\Admin\Topic\UpdateTopicRequest;
use App\Models\Topic;
use Illuminate\Http\Request;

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

    $topics = $query->get();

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
    $topic->update($request->validated());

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
    if ($topic->lessons()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a topic that contains lessons'
            ], 409);
        }
        
    $topic->delete();
    return response()->noContent();
}
}
