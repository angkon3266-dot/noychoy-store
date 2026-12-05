<?php

namespace App\Http\Middleware;

use App\Modules\Meta\Services\MetaDebug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Meta Integration module is for the Super Admin (role = admin) only;
 * managers and staff are refused.
 *
 * It used to sit behind a second, module-only password as well, unlocked per
 * session for a couple of hours. The owner asked for that step to go
 * (2026-12-05: "remove the additional password protection in marketing"), so
 * the admin login is now the only key. The stored password hash is left in
 * the meta settings row, unused.
 */
class MetaSecurityGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Diagnostics only: this fires on every Meta admin request, so it is
        // gated behind Meta debug mode rather than written to production logs.
        if (app(MetaDebug::class)->enabled()) {
            Log::info('[meta-oauth] meta.gate ENTER', [
                'path' => $request->path(),
                'user_role' => $user?->role,
            ]);
        }

        if (! $user || $user->role !== 'admin') {
            Log::warning('[meta-oauth] meta.gate ABORT 403 (not super admin) — controller NOT reached', ['path' => $request->path(), 'role' => $user?->role]);
            abort(403, 'Only the Super Admin can access Meta Integration.');
        }

        return $next($request);
    }
}
