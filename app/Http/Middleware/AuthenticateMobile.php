<?php

namespace App\Http\Middleware;

use App\Models\MobileAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMobile
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $authorization = (string) $request->header('Authorization', '');

        if ($authorization === '') {
            if ($mode === 'optional') {
                return $next($request);
            }

            return $this->unauthorized();
        }

        if (! preg_match('/^Bearer[ \t]+(\S+)$/i', $authorization, $matches)) {
            return $this->unauthorized();
        }

        $token = MobileAccessToken::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $matches[1]))
            ->where('expires_at', '>', now())
            ->first();

        if (! $token?->user || $token->user->status !== 'active') {
            return $this->unauthorized();
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('mobile_access_token', $token);
        Auth::guard('web')->setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }

    private function unauthorized(): Response
    {
        return response()->json([
            'message' => 'Unauthenticated.',
            'errors' => ['token' => ['A valid bearer token is required.']],
        ], 401);
    }
}
