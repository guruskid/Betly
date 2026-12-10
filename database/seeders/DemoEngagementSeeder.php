<?php

namespace Database\Seeders;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Plan;
use App\Models\Prediction;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SystemSetting;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo presentation data: readable short names, a Pro demo member, mobile
 * notifications and a truthful "sample data" mode. Safe to rerun.
 */
class DemoEngagementSeeder extends Seeder
{
    /** @var array<string, string> */
    private array $teamCodes = [
        'Arsenal' => 'ARS', 'Liverpool' => 'LIV', 'Manchester City' => 'MCI',
        'Chelsea' => 'CHE', 'Tottenham Hotspur' => 'TOT', 'Manchester United' => 'MUN',
        'Newcastle United' => 'NEW', 'Aston Villa' => 'AVL',
        'Real Madrid' => 'RMA', 'Barcelona' => 'BAR', 'Atletico Madrid' => 'ATM',
        'Athletic Club' => 'ATH', 'Real Sociedad' => 'RSO', 'Villarreal' => 'VIL',
        'Real Betis' => 'BET', 'Sevilla' => 'SEV',
        'Inter Milan' => 'INT', 'AC Milan' => 'MIL', 'Juventus' => 'JUV',
        'Napoli' => 'NAP', 'Atalanta' => 'ATA', 'Roma' => 'ROM', 'Lazio' => 'LAZ',
        'Fiorentina' => 'FIO',
        'Bayern Munich' => 'FCB', 'Bayer Leverkusen' => 'B04', 'Borussia Dortmund' => 'BVB',
        'RB Leipzig' => 'RBL', 'Eintracht Frankfurt' => 'SGE', 'Stuttgart' => 'STU',
        'Wolfsburg' => 'WOB', 'Freiburg' => 'SCF',
        'Paris Saint-Germain' => 'PSG', 'Marseille' => 'OM', 'Monaco' => 'ASM',
        'Lille' => 'LIL', 'Lyon' => 'OL', 'Nice' => 'NIC', 'Lens' => 'RCL', 'Rennes' => 'REN',
        'Enyimba' => 'ENY', 'Rangers International' => 'RAN', 'Remo Stars' => 'REM',
        'Rivers United' => 'RIV', 'Shooting Stars' => '3SC', 'Lobi Stars' => 'LOB',
        'Kano Pillars' => 'KAN', 'Plateau United' => 'PLU',
    ];

    /** @var array<string, string> */
    private array $leagueCodes = [
        'Premier League' => 'EPL',
        'La Liga' => 'LAL',
        'Serie A' => 'SER',
        'Bundesliga' => 'BUN',
        'Ligue 1' => 'LIG',
        'NPFL' => 'NPF',
    ];

    public function run(): void
    {
        foreach ($this->leagueCodes as $name => $code) {
            League::where('name', $name)->update(['short_name' => $code]);
        }

        Team::query()->each(function (Team $team): void {
            $code = $this->teamCodes[$team->name] ?? $this->fallbackCode($team->name);

            if ($team->short_name !== $code) {
                $team->forceFill(['short_name' => $code])->save();
            }
        });

        SystemSetting::put(
            'football.data_mode',
            'demo',
            'string',
            'football',
            'live or demo — shown as a transparency badge.',
        );

        $memberRole = Role::where('slug', Role::USER)->first();

        $freeUser = User::firstOrCreate(
            ['email' => 'free@betly.test'],
            [
                'name' => 'Free Member',
                'username' => 'free',
                'password' => 'Free@12345',
                'role_id' => $memberRole?->id,
                'timezone' => 'Africa/Lagos',
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );
        $freeUser->notificationPreferences()->firstOrCreate();

        $user = User::where('email', 'demo@betly.test')->first();

        if (! $user) {
            return;
        }

        $plan = Plan::where('slug', 'pro-monthly')->first();

        if ($plan) {
            Subscription::updateOrCreate(
                ['user_id' => $user->id, 'plan_id' => $plan->id],
                [
                    'status' => 'active',
                    'provider' => 'demo',
                    'provider_reference' => 'DEMO-PRO',
                    'starts_at' => now()->subDay(),
                    'ends_at' => now()->addYear(),
                    'cancelled_at' => null,
                    'meta' => ['demo' => true],
                ],
            );
        }

        $this->seedNotifications($user);

        $prediction = Prediction::query()
            ->where('is_recommended', true)
            ->whereHas('fixture', fn ($query) => $query->where('kickoff_at', '>=', now()))
            ->orderByDesc('probability')
            ->first();

        if ($prediction) {
            DB::table('saved_predictions')->updateOrInsert(
                ['user_id' => $user->id, 'prediction_id' => $prediction->id],
                ['notes' => 'Demo saved pick', 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    private function seedNotifications(User $user): void
    {
        DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->where('type', 'App\Notifications\DemoMobileUpdate')
            ->delete();

        $fixtures = Fixture::query()
            ->where('status', 'scheduled')
            ->with(['homeTeam', 'awayTeam', 'league'])
            ->orderBy('kickoff_at')
            ->limit(3)
            ->get();

        $latestWon = DB::table('prediction_history')
            ->where('status', 'won')
            ->latest('settled_at')
            ->first();
        $latestLost = DB::table('prediction_history')
            ->where('status', 'lost')
            ->latest('settled_at')
            ->first();

        $items = [];

        if ($fixtures->isNotEmpty()) {
            $fixture = $fixtures[0];
            $pick = Prediction::query()
                ->where('fixture_id', $fixture->id)
                ->where('is_recommended', true)
                ->with('market')
                ->orderByDesc('probability')
                ->first();
            $detail = $pick
                ? $pick->market->name.' · '.$pick->outcome_label
                  .' at '.number_format((float) $pick->probability, 1).'%'
                : 'A high-confidence model lean is available.';

            $items[] = [
                'kind' => 'pick',
                'title' => 'New model pick · '.$fixture->homeTeam->name.' vs '.$fixture->awayTeam->name,
                'body' => $detail.' for the '.$fixture->kickoff_at->format('D H:i').' kick-off.',
                'fixture_id' => $fixture->id,
                'minutes_ago' => 8,
                'read' => false,
            ];
        }

        if ($fixtures->count() > 1) {
            $fixture = $fixtures[1];
            $items[] = [
                'kind' => 'value',
                'title' => 'Value alert · '.$fixture->homeTeam->name.' vs '.$fixture->awayTeam->name,
                'body' => 'The model sees a price edge on this '.
                    $fixture->league->name.' fixture. Open the analysis for the full board.',
                'fixture_id' => $fixture->id,
                'minutes_ago' => 42,
                'read' => false,
            ];
        }

        if ($latestWon) {
            $items[] = [
                'kind' => 'settlement',
                'title' => $latestWon->fixture_label.' settled · Won',
                'body' => $latestWon->market_name.' — '.$latestWon->outcome_label
                    .' ('.number_format((float) $latestWon->probability, 0).'%) landed.',
                'fixture_id' => $latestWon->fixture_id,
                'minutes_ago' => 95,
                'read' => false,
            ];
        }

        $items[] = [
            'kind' => 'model',
            'title' => 'Model v2.4 is live',
            'body' => 'Calibration refreshed across goals and BTTS markets. Locked picks stay unchanged.',
            'fixture_id' => null,
            'minutes_ago' => 300,
            'read' => true,
        ];

        if ($latestLost) {
            $items[] = [
                'kind' => 'settlement',
                'title' => $latestLost->fixture_label.' settled · Lost',
                'body' => $latestLost->market_name.' — '.$latestLost->outcome_label
                    .' did not land. The settled outcome is on the record.',
                'fixture_id' => $latestLost->fixture_id,
                'minutes_ago' => 1400,
                'read' => true,
            ];
        }

        $items[] = [
            'kind' => 'safety',
            'title' => 'Your weekly play summary',
            'body' => 'Set a budget before the weekend. Bet only what you can afford to lose. 18+.',
            'fixture_id' => null,
            'minutes_ago' => 2000,
            'read' => true,
        ];

        foreach ($items as $item) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\Notifications\DemoMobileUpdate',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode([
                    'kind' => $item['kind'],
                    'title' => $item['title'],
                    'body' => $item['body'],
                    'fixture_id' => $item['fixture_id'],
                ]),
                'read_at' => $item['read'] ? now()->subMinutes($item['minutes_ago'] - 5) : null,
                'created_at' => now()->subMinutes($item['minutes_ago']),
                'updated_at' => now()->subMinutes($item['minutes_ago']),
            ]);
        }
    }

    private function fallbackCode(string $name): string
    {
        $words = preg_split('/\s+/', trim($name)) ?: [];

        if (count($words) >= 2) {
            return mb_strtoupper(mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 2));
        }

        return mb_strtoupper(mb_substr($name, 0, 3));
    }
}
