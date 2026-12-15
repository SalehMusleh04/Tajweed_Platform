<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\WorkflowNotifications;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['cursor' => 'sometimes|required|string|max:512',
            'state' => 'sometimes|in:all,unread,read', 'limit' => 'sometimes|integer|in:5,15']);
        $query = $this->visible($request);
        match ($filters['state'] ?? 'all') {
            'unread' => $query->whereNull('read_at'),
            'read' => $query->whereNotNull('read_at'),
            default => null,
        };
        $notifications = $query->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate((int) ($filters['limit'] ?? 15), ['id', 'type', 'data', 'read_at', 'created_at']);

        if ($request->attributes->has('effective_child')) {
            $notifications->through(fn ($record) => [
                ...$record->only(['id', 'type', 'read_at', 'created_at']),
                'data' => ['title' => $record->data['title'] ?? 'إشعار'],
            ]);
        } elseif ($request->user()->role === 'student') {
            $preview = (int) ($filters['limit'] ?? 15) === 5;
            $reviewable = $preview ? [] : $this->reviewableBookings($request, $notifications->items());
            $notifications->through(function ($record) use ($preview, $reviewable) {
                $payload = $record->data;
                $redact = fn ($value) => !$preview && is_string($value)
                    ? preg_replace('~https?://\S+|[\w.+-]+@[\w.-]+\.[\p{L}]{2,}~u', '…', $value) : null;

                return [...$record->only(['id', 'type', 'read_at', 'created_at']), 'data' => [
                    'title' => $redact($payload['title'] ?? null),
                    'message' => $redact($payload['message'] ?? null),
                    'entity' => is_string($payload['entity'] ?? null) ? $payload['entity'] : null,
                    'entity_id' => filter_var($payload['entity_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
                    'can_review' => in_array($record->id, $reviewable, true),
                ]];
            });
        }

        return response()->json([
            'data' => $notifications->items(),
            'meta' => ['next_cursor' => $notifications->nextCursor()?->encode(),
                'timezone' => $request->user()->timezone ?: 'Asia/Amman',
                'unread_count' => $request->user()->role === 'student' && (int) ($filters['limit'] ?? 15) !== 5
                    ? $this->visible($request)->whereNull('read_at')->count() : null],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function reviewableBookings(Request $request, array $records): array
    {
        $student = $request->user();
        if ($student->isMinorStudent() || !$student->hasIndependentCredentials()) {
            return [];
        }

        $references = collect($records)->filter(fn ($record) =>
            in_array($record->type, ['booking.completed', 'demo.booking.completed'], true)
            && ($record->data['entity'] ?? null) === 'booking'
            && filter_var($record->data['entity_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))
            ->mapWithKeys(fn ($record) => [$record->id => (int) $record->data['entity_id']]);
        if ($references->isEmpty()) {
            return [];
        }

        $ids = Booking::whereKey($references->values()->all())
            ->where('student_id', $student->id)->where('booked_by_id', $student->id)
            ->where('status', 'completed')->whereDoesntHave('review')->pluck('id')->flip();

        return $references->filter(fn ($booking) => $ids->has($booking))->keys()->all();
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $this->visible($request)->whereNull('read_at')->count()]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $notification): JsonResponse
    {
        $record = $this->visible($request)->findOrFail($notification);
        return response()->json(['data' => [
            'id' => $record->id, 'title' => $record->data['title'], 'type' => $record->type,
            'read_at' => $record->read_at, 'created_at' => $record->created_at,
        ]]);
    }

    public function read(Request $request, string $notification): Response
    {
        $record = $this->visible($request)->findOrFail($notification);
        $this->visible($request)->whereKey($record->id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $this->visible($request)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->noContent();
    }

    private function visible(Request $request): MorphMany
    {
        $child = $request->attributes->get('effective_child');
        if ($child) {
            return $child->notifications()->whereIn('type', WorkflowNotifications::educationalEvents());
        }
        $user = $request->user();
        $notifications = $user->notifications();
        if ($user->role !== 'admin') {
            $notifications->whereNotIn('type', ['lesson.pending', 'demo.lesson.pending']);
        }
        if ($user->role === 'student' && !$user->hasVerifiedEmail()) {
            $notifications->where('type', 'not like', 'payment.%')->where('type', 'not like', 'subscription.%')
                ->where('type', 'not like', 'demo.payment.%')->where('type', 'not like', 'demo.subscription.%');
        }
        if ($user->isMinorStudent()) {
            $notifications->where(function ($query) {
                $query->where('type', 'like', 'booking.%')->orWhere('type', 'like', 'demo.booking.%')
                    ->orWhereIn('type', WorkflowNotifications::educationalEvents());
            });
        }
        return $notifications;
    }
}
