<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
         if($request->user()?->role !== 'admin' || $request->user()?->status !== 'active'){
            return response([
                'message' => 'Access denied. Admins only.'
            ],403);
         }

         return $next($request);
    }
}
