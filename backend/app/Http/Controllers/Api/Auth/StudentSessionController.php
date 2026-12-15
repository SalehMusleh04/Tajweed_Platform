<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentSessionController extends Controller
{
    public function index(Request $request)
    {
        $sessions = $this->sessions($request);
        $current = $request->session()->getId();
        $sessions = $sessions->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$current])
            ->orderByDesc('last_activity')->limit(30)->get(['id', 'last_activity']);
        return response()->json(['data' => $sessions->map(fn ($session) => [
            'handle' => $session->id === $current ? null : $this->handle($session->id),
            'current' => $session->id === $current,
            'last_activity' => gmdate(DATE_ATOM, $session->last_activity),
        ])])->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request, ?string $handle = null)
    {
        $sessions = $this->sessions($request)->where('id', '<>', $request->session()->getId());
        $request->validate(['current_password' => 'required|string|max:72|current_password:web']);
        if ($handle === null) {
            $sessions->delete();
        } else {
            $id = (clone $sessions)->select('id')->cursor()->first(fn ($entry) => hash_equals($this->handle($entry->id), $handle))?->id;
            abort_unless($id && $sessions->where('id', $id)->delete(), 404);
        }
        return response()->noContent();
    }

    private function sessions(Request $request)
    {
        $actor = $request->user();
        abort_unless($actor->role === 'student' && $actor->hasIndependentCredentials(), 403);
        abort_unless($request->hasSession() && config('session.driver') === 'database', 503);
        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $actor->id)->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp);
    }

    private function handle(string $id): string
    {
        return hash_hmac('sha256', 'student-session:'.$id, config('app.key'));
    }
}
