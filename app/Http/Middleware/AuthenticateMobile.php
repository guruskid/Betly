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
            ->first();

        if (! $token?->user || $token->user->status !== 'active') {
            return $this->unauthorized();
        }

        if ($token->expires_at->isPast()) {
            return $this->unauthorized('session_expired', 'Your session expired. Please sign in again.');
        }

        if ($token->revoked_at !== null) {
            $message = $token->revoked_reason === 'password_changed'
                ? 'Your password was changed. Please sign in again.'
                : 'Your account was signed in on another device. For security, this device has been signed out.';

            return $this->revoked($token->revoked_reason, $message);
        }

        $token->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('mobile_access_token', $token);
        Auth::guard('web')->setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }

    private function unauthorized(string $error = 'unauthenticated', string $message = 'Unauthenticated.'): Response
    {
        return response()->json([
            'message' => $message,
            'error' => $error,
            'errors' => ['token' => [$message]],
        ], 401);
    }

    private function revoked(?string $reason, string $message): Response
    {
        return response()->json([
            'message' => $message,
            'error' => 'session_revoked',
            'reason' => $reason,
            'errors' => ['token' => [$message]],
        ], 401);
    }
}
