<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Services\WorkflowNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MessagingController extends Controller
{
    public function conversations(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccount($user);
        $search = trim((string) $request->query('search', ''));
        $ids = Message::query()->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('receiver_id', $user->id))
            ->selectRaw('CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS participant_id', [$user->id])
            ->distinct();
        $participants = User::query()->whereIn('id', $ids)->where('status', 'active')
            ->where('role', $user->role === 'student' ? 'teacher' : 'student')
            ->whereNotNull('email_verified_at')
            ->whereDate('date_of_birth', '<=', now('Asia/Amman')->subYearsNoOverflow(18)->toDateString())
            ->when($user->role === 'student', fn ($q) => $q->whereRelation('teacherProfile', 'approval_status', 'approved'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")))
            ->paginate(20);
        $participants->getCollection()->transform(fn (User $person) => $this->conversation($user, $person));
        return response()->json($participants);
    }

    public function messages(Request $request, User $participant)
    {
        $this->authorizePair($request->user(), $participant, false);
        $query = Message::query()->where(function ($q) use ($request, $participant) {
            $q->where(function ($q) use ($request, $participant) {
                $q->where('sender_id', $request->user()->id)->where('receiver_id', $participant->id);
            })->orWhere(function ($q) use ($request, $participant) {
                $q->where('sender_id', $participant->id)->where('receiver_id', $request->user()->id);
            });
        })->latest('id');
        return response()->json(['data' => $query->cursorPaginate(30)]);
    }

    public function store(Request $request, User $participant, WorkflowNotifications $notifications)
    {
        $sender = $request->user();
        $this->authorizePair($sender, $participant, true);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $body = trim($data['body']);
        if (preg_match('~^\s*$|://|@|\b[\pL\d-]+\.[a-z]{2,}\b|\d[\d\s().-]{7,}\d~iu', $body)) {
            throw ValidationException::withMessages(['body' => 'أرسل رسالة نصية دون روابط أو أرقام تواصل.']);
        }
        $message = DB::transaction(function () use ($sender, $participant, $body) {
            $accounts = User::whereKey([$sender->id, $participant->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $sender = $accounts->get($sender->id);
            $participant = $accounts->get($participant->id);
            abort_unless($sender && $participant, 403);
            $this->authorizePair($sender, $participant, true);
            $sent = Message::where('sender_id', $sender->id);
            abort_if((clone $sent)->where('created_at', '>=', now()->subMinute())->count() >= 15, 429);
            abort_if((clone $sent)->where('receiver_id', $participant->id)->where('body', $body)
                ->where('created_at', '>=', now()->subSeconds(10))->exists(), 429);
            $student = $sender->role === 'student' ? $sender : $participant;
            $existing = Message::where('sender_id', $student->id)->where('receiver_id', $sender->role === 'student' ? $participant->id : $sender->id)->exists();
            if ($sender->role === 'student' && ! $existing) {
                $today = now('Asia/Amman')->startOfDay()->setTimezone(config('app.timezone'));
                $startedToday = Message::where('sender_id', $student->id)->where('created_at', '>=', $today)
                    ->whereNotExists(fn ($q) => $q->from('messages as prior')->whereColumn('prior.sender_id', 'messages.sender_id')
                        ->whereColumn('prior.receiver_id', 'messages.receiver_id')->whereColumn('prior.id', '<', 'messages.id'))
                    ->count();
                abort_if($startedToday >= 10, 429, 'تجاوزت حد المحادثات الجديدة اليوم.');
            }
            return Message::create(['sender_id' => $sender->id, 'receiver_id' => $participant->id, 'body' => $body]);
        });
        $notifications->send([$participant->id], 'message.received', 'رسالة جديدة', 'لديك رسالة جديدة.', 'conversation', $sender->id, (string) $message->id);
        return response()->json(['data' => $message], 201);
    }

    public function read(Request $request, User $participant)
    {
        $this->authorizePair($request->user(), $participant, false);
        $fields = $request->validate(['through' => 'sometimes|integer|min:1']);
        Message::where('sender_id', $participant->id)->where('receiver_id', $request->user()->id)
            ->whereNull('read_at')->when(isset($fields['through']), fn ($query) => $query->where('id', '<=', $fields['through']))
            ->update(['read_at' => now()]);
        return response()->noContent();
    }

    public function unreadCount(Request $request)
    {
        $user = $request->user();
        $this->authorizeAccount($user);
        $count = Message::where('receiver_id', $user->id)->whereNull('read_at')->whereHas('sender', function ($query) use ($user) {
            $query->where('role', $user->role === 'student' ? 'teacher' : 'student')->where('status', 'active')
                ->whereNotNull('email_verified_at')
                ->whereDate('date_of_birth', '<=', now('Asia/Amman')->subYearsNoOverflow(18)->toDateString())
                ->when($user->role === 'student', fn ($q) => $q->whereRelation('teacherProfile', 'approval_status', 'approved'));
        })->count();
        return response()->json(['data' => ['count' => $count]]);
    }

    public function block(Request $request, User $participant)
    {
        $this->authorizePair($request->user(), $participant, false);
        DB::transaction(function () use ($request, $participant) { $user = User::query()->lockForUpdate()->findOrFail($request->user()->id); $user->messaging_blocked_user_ids = collect($user->messaging_blocked_user_ids ?? [])->push((int) $participant->id)->unique()->values()->all(); $user->save(); });
        return response()->json(['data' => ['blocked' => true]]);
    }

    public function unblock(Request $request, User $participant)
    {
        $this->authorizeAccount($request->user());
        DB::transaction(function () use ($request, $participant) { $user = User::query()->lockForUpdate()->findOrFail($request->user()->id); $user->messaging_blocked_user_ids = collect($user->messaging_blocked_user_ids ?? [])->reject(fn ($id) => (int) $id === (int) $participant->id)->values()->all(); $user->save(); });
        return response()->json(['data' => ['blocked' => false]]);
    }

    private function authorizePair(User $user, User $participant, bool $sending): void
    {
        abort_unless($participant->id !== $user->id && in_array($participant->role, ['student', 'teacher'], true), 403);
        $student = $user->role === 'student' ? $user : $participant;
        $teacher = $user->role === 'teacher' ? $user : $participant;
        abort_unless($student->role === 'student' && $teacher->role === 'teacher' && $student->status === 'active' && $teacher->status === 'active', 403);
        abort_unless($student->date_of_birth && !$student->isMinorStudent() && $student->hasVerifiedEmail(), 403);
        abort_unless($teacher->hasVerifiedEmail() && $teacher->date_of_birth
            && $teacher->date_of_birth->toImmutable()->addYearsNoOverflow(18)->toDateString() <= now('Asia/Amman')->toDateString()
            && $teacher->teacherProfile?->approval_status === 'approved', 403);
        if ($sending) {
            abort_if(in_array((int) $participant->id, $user->messaging_blocked_user_ids ?? [], true)
                || in_array((int) $user->id, $participant->messaging_blocked_user_ids ?? [], true), 403);
        }
        if ($sending && $user->role === 'teacher') {
            abort_unless(Message::where('sender_id', $student->id)->where('receiver_id', $teacher->id)->exists(), 403);
        }
    }

    private function authorizeAccount(User $user): void
    {
        abort_unless(in_array($user->role, ['student', 'teacher'], true)
            && $user->status === 'active' && $user->hasVerifiedEmail() && $user->date_of_birth
            && $user->date_of_birth->toImmutable()->addYearsNoOverflow(18)->toDateString() <= now('Asia/Amman')->toDateString()
            && ($user->role === 'student' || $user->teacherProfile?->approval_status === 'approved'), 403);
    }

    private function conversation(User $user, User $person): array
    {
        $latest = Message::where(function ($q) use ($user, $person) {
            $q->where(function ($q) use ($user, $person) {
                $q->where('sender_id', $user->id)->where('receiver_id', $person->id);
            })->orWhere(function ($q) use ($user, $person) {
                $q->where('sender_id', $person->id)->where('receiver_id', $user->id);
            });
        })->latest('id')->first();
        return ['participant' => $person->only(['id', 'first_name', 'last_name', 'profile_image']), 'latest' => $latest, 'unread_count' => Message::where('sender_id', $person->id)->where('receiver_id', $user->id)->whereNull('read_at')->count()];
    }
}
