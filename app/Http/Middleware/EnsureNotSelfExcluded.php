<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotSelfExcluded
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isSelfExcluded()) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Betting activity is unavailable during your self-exclusion, which ends '
                    .$user->self_excluded_until->toDayDateTimeString().'.');
        }

        return $next($request);
    }
}
