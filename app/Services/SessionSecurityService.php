<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SessionSecurityService
{
    /**
     * Claim the account for this browser. Every other browser session and every
     * mobile token is revoked, so only one device is signed in at a time.
     *
     * @return array{web: int, mobile: int}
     */
    public function claimWebSession(Request $request, User $user): array
    {
        $currentSession = $request->session()->getId();

        $revoked = [
            'web' => $this->revokeWebSessions($user, $currentSession, 'new_login'),
            'mobile' => $this->revokeMobileTokens($user, null, 'new_login'),
        ];

        $this->rotateRememberToken($user);
        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit($request, $user, 'web', $revoked);

        return $revoked;
    }

    /**
     * Claim the account for this mobile device. Every browser session and every
     * other mobile token is revoked before the new token is issued.
     *
     * @return array{web: int, mobile: int}
     */
    public function claimMobileSession(Request $request, User $user): array
    {
        $revoked = [
            'web' => $this->revokeWebSessions($user, null, 'new_login'),
            'mobile' => $this->revokeMobileTokens($user, null, 'new_login'),
        ];

        $this->rotateRememberToken($user);
        $user->forceFill(['last_login_at' => now()])->save();

        $this->audit($request, $user, 'mobile', $revoked);

        return $revoked;
    }

    private function revokeWebSessions(User $user, ?string $keepSessionId = null, string $reason = 'new_login'): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        if (! Schema::connection($connection)->hasTable($table)) {
            return 0;
        }

        $query = DB::connection($connection)
            ->table($table)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at');

        if ($keepSessionId !== null) {
            $query->where('id', '!=', $keepSessionId);
        }

        return $query->update([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ]);
    }

    public function revokeMobileTokens(User $user, ?int $keepTokenId = null, string $reason = 'new_login'): int
    {
        $query = $user->mobileAccessTokens()->whereNull('revoked_at');

        if ($keepTokenId !== null) {
            $query->whereKeyNot($keepTokenId);
        }

        return $query->update([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ]);
    }

    /**
     * Invalidating the remember token also invalidates live "remember me"
     * cookies from older browsers.
     */
    private function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * @param  array{web: int, mobile: int}  $revoked
     */
    private function audit(Request $request, User $user, string $channel, array $revoked): void
    {
        try {
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'auth.session.claimed',
                'auditable_type' => $user->getMorphClass(),
                'auditable_id' => $user->getKey(),
                'after' => [
                    'channel' => $channel,
                    'revoked_web_sessions' => $revoked['web'],
                    'revoked_mobile_tokens' => $revoked['mobile'],
                    'device' => Str::limit((string) $request->userAgent(), 160),
                ],
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
