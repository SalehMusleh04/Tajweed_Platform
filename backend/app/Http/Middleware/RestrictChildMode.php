<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictChildMode
{
    public const KEY = 'managed_child';

    public function handle(Request $request, Closure $next): Response
    {
        $context = $request->hasSession() ? $request->session()->get(self::KEY) : null;
        $route = $request->route()?->getName();
        if ($context === null) {
            abort_if(str_starts_with((string) $route, 'family.mode.notification')
                || in_array($route, ['family.mode.lessons', 'family.mode.avatar'], true), 403);
            $user = $request->hasSession() ? $request->user('web') : null;
            if ($user && ($user->isManagedChild() || $user->isBelowIndependentAge())) {
                $request->session()->invalidate();
                abort(403);
            }
            return $next($request);
        }

        $educational = in_array($route, ['family.mode.lessons', 'family.mode.avatar', 'family.mode.notifications',
            'family.mode.notifications.feed', 'family.mode.notifications.count',
            'family.mode.notification.show', 'family.mode.notification.read', 'family.mode.notifications.read-all',
            'student.progress.overview', 'student.progress.history', 'student.progress.recommendations',
            'student.progress.report', 'student.safety-report', 'account.dashboard'], true);
        abort_unless($educational || in_array($route, ['family.mode.show', 'family.mode.exit', 'family.mode.logout'], true)
            || ($request->isMethod('GET') && $request->is('sanctum/csrf-cookie')), 403);

        $parent = $request->user('web');
        abort_unless($parent?->canManageChildren(), 403);
        $child = $parent->children()->find($context['id'] ?? null);
        if ($child instanceof User && $child->isManagedChild() && $child->status === 'active'
            && $child->child_access_version === ($context['version'] ?? null)) {
            $request->attributes->set('effective_child', $child);
        }
        if ($educational) {
            abort_unless($request->attributes->has('effective_child'), 403);
        }

        return $next($request);
    }
}
