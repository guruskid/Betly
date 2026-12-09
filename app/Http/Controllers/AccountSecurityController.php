<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('dashboard.account-security', [
            'user' => $user,
            'recentLogins' => $user->loginActivities()->limit(10)->get(),
            'activeSessions' => $this->activeDatabaseSessions($request),
        ]);
    }

    /**
     * @return Collection<int, object>
     */
    private function activeDatabaseSessions(Request $request): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        $connection = config('session.connection');
        $table = (string) config('session.table', 'sessions');

        if (! Schema::connection($connection)->hasTable($table)) {
            return collect();
        }

        return DB::connection($connection)
            ->table($table)
            ->where('user_id', $request->user()->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);
    }
}
