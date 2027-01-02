<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->trashed() || $user->status !== 'active'
            || !in_array($user->role, ['admin', 'teacher', 'student'], true)
            || !$user->hasIndependentCredentials() || $user->isBelowIndependentAge()) {
            return response()->json([
                'message' => 'Your account is not active.'
            ], 403);
        }

        return $next($request);
    }
}
