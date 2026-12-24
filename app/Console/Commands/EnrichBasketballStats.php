<?php

namespace App\Console\Commands;

use App\Enums\FixtureStatus;
use App\Models\Fixture;
use App\Services\MultiSport\EspnMultiSportClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('betly:enrich-basketball-stats {--days=90 : Only inspect fixtures finished within this many days} {--limit=400 : Maximum fixtures to enrich} {--sleep=120 : Milliseconds between provider requests} {--force : Refetch fixtures that already carry free-throw stats}')]
#[Description('Fetch ESPN box-score free-throw totals for finished basketball fixtures used by the free-throws model.')]
class EnrichBasketballStats extends Command
{
    public function handle(EspnMultiSportClient $espn): int
    {
        $days = max(1, min(365, (int) $this->option('days')));
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $sleepMs = max(0, min(5000, (int) $this->option('sleep')));
        $force = (bool) $this->option('force');
        $leagues = collect($espn->leagues('basketball'))->keyBy('key');

        $fixtures = Fixture::query()
            ->where('sport', 'basketball')
            ->where('status', FixtureStatus::Finished)
            ->where('provider_id', 'like', 'espn:basketball:%')
            ->where('kickoff_at', '>=', now()->subDays($days))
            ->with(['homeTeam', 'awayTeam'])
            ->orderByDesc('kickoff_at')
            ->get()
            ->filter(function (Fixture $fixture) use ($force): bool {
                if ($force) {
                    return true;
                }

                return data_get($fixture->external_payload, 'basketball_stats.free_throws_made.total') === null;
            })
            ->take($limit)
            ->values();

        $updated = 0;
        $skipped = 0;

        foreach ($fixtures as $fixture) {
            $leagueKey = $this->leagueKey($fixture);
            $eventId = (string) (data_get($fixture->external_payload, 'event_id') ?? '');

            if ($eventId === '' && preg_match('/:(\d+)$/', (string) $fixture->provider_id, $matches)) {
                $eventId = $matches[1];
            }

            $league = $leagues->get($leagueKey) ?? [
                'key' => $leagueKey,
                'path' => 'basketball/'.$leagueKey,
                'name' => strtoupper($leagueKey),
            ];

            if ($eventId === '' || $leagueKey === '') {
                $skipped++;

                continue;
            }

            try {
                $summary = $espn->eventSummary('basketball', $league, $eventId);
                $stats = $this->freeThrows($summary, $fixture->homeTeam?->name, $fixture->awayTeam?->name);

                if ($stats === null) {
                    $skipped++;

                    continue;
                }

                $payload = $fixture->external_payload ?? [];
                $payload['basketball_stats'] = [
                    'source' => 'espn',
                    'event_id' => $eventId,
                    'fetched_at' => now()->toIso8601String(),
                    'free_throws_made' => [
                        'home' => $stats['home_made'],
                        'away' => $stats['away_made'],
                        'total' => $stats['home_made'] + $stats['away_made'],
                    ],
                    'free_throws_attempted' => [
                        'home' => $stats['home_attempted'],
                        'away' => $stats['away_attempted'],
                        'total' => $stats['home_attempted'] + $stats['away_attempted'],
                    ],
                ];

                $fixture->forceFill(['external_payload' => $payload])->save();
                $updated++;
            } catch (Throwable $exception) {
                $skipped++;
                report($exception);
            }

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $this->table(
            ['Fixtures checked', 'Stats stored', 'Skipped'],
            [[$fixtures->count(), $updated, $skipped]],
        );

        return self::SUCCESS;
    }

    private function leagueKey(Fixture $fixture): string
    {
        if (preg_match('/^espn:basketball:([^:]+):/', (string) $fixture->provider_id, $matches)) {
            return strtolower($matches[1]);
        }

        return strtolower((string) data_get($fixture->external_payload, 'league', ''));
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{home_made: int, away_made: int, home_attempted: int, away_attempted: int}|null
     */
    private function freeThrows(array $summary, ?string $homeName, ?string $awayName): ?array
    {
        $home = null;
        $away = null;

        foreach ((array) data_get($summary, 'boxscore.teams', []) as $teamRow) {
            if (! is_array($teamRow)) {
                continue;
            }

            $value = null;

            foreach ((array) ($teamRow['statistics'] ?? []) as $statistic) {
                if (! is_array($statistic) || ($statistic['name'] ?? null) !== 'freeThrowsMade-freeThrowsAttempted') {
                    continue;
                }

                $value = (string) ($statistic['displayValue'] ?? '');
                break;
            }

            if (! preg_match('/^(\d+)\s*-\s*(\d+)$/', trim($value), $matches)) {
                continue;
            }

            $parsed = ['made' => (int) $matches[1], 'attempted' => (int) $matches[2]];
            $side = strtolower((string) ($teamRow['homeAway'] ?? ''));
            $teamName = (string) data_get($teamRow, 'team.displayName', '');

            if ($side === 'home') {
                $home = $parsed;
            } elseif ($side === 'away') {
                $away = $parsed;
            } elseif ($homeName !== null && strcasecmp($teamName, $homeName) === 0) {
                $home = $parsed;
            } elseif ($awayName !== null && strcasecmp($teamName, $awayName) === 0) {
                $away = $parsed;
            }
        }

        if ($home === null || $away === null) {
            return null;
        }

        return [
            'home_made' => $home['made'],
            'away_made' => $away['made'],
            'home_attempted' => $home['attempted'],
            'away_attempted' => $away['attempted'],
        ];
    }
}
