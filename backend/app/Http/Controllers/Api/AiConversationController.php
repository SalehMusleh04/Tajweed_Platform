<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Services\AiAssistant\StudentAssistantEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AiConversationController extends Controller
{
    public function index(Request $request, StudentAssistantEligibility $eligibility): JsonResponse
    {
        $user = $request->user();
        if (! $eligibility->allows($user)) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }

        return response()->json(['data' => AiConversation::query()->where('user_id', $user->id)->withCount('messages')->orderByDesc('updated_at')->get(['id', 'locale', 'created_at', 'updated_at'])]);
    }

    public function store(Request $request, StudentAssistantEligibility $eligibility): JsonResponse
    {
        $user = $request->user();
        if (! $eligibility->allows($user)) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }
        $data = $request->validate(['locale' => ['sometimes', 'in:ar,en']]);
        $conversation = AiConversation::query()->create(['user_id' => $user->id, 'locale' => $data['locale'] ?? 'ar', 'context_state' => null, 'expires_at' => null]);

        return response()->json(['data' => $conversation->only(['id', 'locale', 'created_at', 'updated_at'])], 201);
    }

    public function show(Request $request, int $conversation, StudentAssistantEligibility $eligibility): JsonResponse
    {
        $user = $request->user();
        if (! $eligibility->allows($user)) {
            return response()->json(['code' => 'student_account_inactive'], 403);
        }
        $record = AiConversation::query()->whereKey($conversation)->where('user_id', $user->id)->with('messages')->first();
        if ($record === null) {
            return response()->json(['code' => 'conversation_not_found'], 404);
        }

        return response()->json(['data' => ['id' => $record->id, 'locale' => $record->locale, 'messages' => $record->messages->map->only(['id', 'role', 'body', 'kind', 'created_at']), 'created_at' => $record->created_at, 'updated_at' => $record->updated_at]]);
    }

    public function destroy(Request $request, int $conversation): JsonResponse
    {
        $record = AiConversation::query()->whereKey($conversation)->where('user_id', $request->user()->id)->first();
        if ($record === null) {
            return response()->json(['code' => 'conversation_not_found'], 404);
        }
        DB::transaction(function () use ($record): void {
            DB::table('ai_interaction_reservations')->where('conversation_id', $record->id)->update(['response_payload' => null, 'conversation_id' => null, 'updated_at' => now()]);
            $record->delete();
        });

        return response()->json(['deleted' => true]);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $deleted = DB::transaction(function () use ($request): int {
            $ids = AiConversation::query()->where('user_id', $request->user()->id)->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }
            DB::table('ai_interaction_reservations')->whereIn('conversation_id', $ids)->update(['response_payload' => null, 'conversation_id' => null, 'updated_at' => now()]);

            return AiConversation::query()->whereIn('id', $ids)->delete();
        });

        return response()->json(['deleted' => true, 'conversation_count' => $deleted]);
    }
}
