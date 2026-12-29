<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChange
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user?->password_change_required &&
            ! $request->routeIs(
                'admin.password.edit',
                'admin.password.update',
                'editorial.password.edit',
                'editorial.password.update',
            )
        ) {
            return redirect()->route($user->isAdmin() ? 'admin.password.edit' : 'editorial.password.edit');
        }

        return $next($request);
    }
}
