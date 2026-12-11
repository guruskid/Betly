<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionIsCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('session.driver') !== 'database') {
            return $next($request);
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        if (! Schema::connection($connection)->hasTable($table)) {
            return $next($request);
        }

        $session = DB::connection($connection)
            ->table($table)
            ->where('id', $request->session()->getId())
            ->first();

        if (! $session || $session->revoked_at === null) {
            return $next($request);
        }

        $reason = (string) ($session->revoked_reason ?? '');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = $reason === 'password_changed'
            ? 'Your password was changed. Please sign in again.'
            : 'Your account was signed in on another device. For security, this session has been signed out.';

        return redirect()->route('login')->with('error', $message);
    }
}
