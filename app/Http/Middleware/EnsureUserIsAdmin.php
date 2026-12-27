<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return redirect()->route('admin.login');
        }

        $user = auth()->user();

        if (! in_array($user->role, ['admin', 'manager', 'staff'], true)) {
            abort(403, 'You do not have access to the admin area.');
        }

        // Per-section access for preset roles. Section = segment after "admin."
        // in the route name (admin.products.index → products). A section is
        // too coarse for a few routes, so User::canUseRoute() also knows the
        // ones kept for an administrator (User::ADMIN_ONLY_ROUTES) and the
        // ones every role may use (User::EVERY_ROLE_ROUTES).
        $routeName = (string) optional($request->route())->getName();
        if (str_starts_with($routeName, 'admin.') && $routeName !== 'admin.logout' && ! $user->canUseRoute($routeName)) {
            abort(403, Str::is(User::ADMIN_ONLY_ROUTES, $routeName)
                ? 'Only an administrator can do this.'
                : 'Your role does not have access to this section.');
        }

        return $next($request);
    }
}
