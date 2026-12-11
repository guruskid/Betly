<?php

namespace App\Services\Football;

use App\Models\Fixture;
use App\Models\MatchStatistic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Free ESPN match summaries: half-time scores, corners, cards and other stats.
 *
 * ESPN's public scoreboard/summary API is keyless. It is used as an enrichment
 * source only; fixtures and full-time results still come from the live provider.
 */
class EspnStatsService
{
    private const BASE = 'https://site.api.espn.com/apis/site/v2/sports/soccer';

    /**
     * Betly league name fragments → ESPN competition slug.
     *
     * @var array<string, string>
     */
    private const LEAGUES = [
        'uefa europa conference league' => 'uefa.europa.conf',
        'uefa conference league' => 'uefa.europa.conf',
        'uefa europa league' => 'uefa.europa',
        'uefa champions league' => 'uefa.champions',
        'spanish la liga 2' => 'esp.2',
        'segunda division' => 'esp.2',
        'german 2. bundesliga' => 'ger.2',
        '2. bundesliga' => 'ger.2',
        'italian serie b' => 'ita.2',
        'serie b' => 'ita.2',
        'french ligue 2' => 'fra.2',
        'ligue 2' => 'fra.2',
        'dutch eerste divisie' => 'ned.2',
        'eerste divisie' => 'ned.2',
        'premier league' => 'eng.1',
        'efl championship' => 'eng.2',
        'la liga' => 'esp.1',
        'serie a' => 'ita.1',
        'bundesliga' => 'ger.1',
        'ligue 1' => 'fra.1',
        'eredivisie' => 'ned.1',
        'primeira liga' => 'por.1',
        'turkish super lig' => 'tur.1',
        'belgian pro league' => 'bel.1',
        'greek super league' => 'gre.1',
        'scottish premiership' => 'sco.1',
        'saudi arabian league' => 'ksa.1',
        'us major league soccer' => 'usa.1',
        'liga mx' => 'mex.1',
        'indian super league' => 'ind.1',
        'argentine liga profesional' => 'arg.1',
        'brazilian serie a' => 'bra.1',
        'colombian primera a' => 'col.1',
    ];

    public function enrich(Fixture $fixture): bool
    {
        $fixture->loadMissing(['league', 'homeTeam', 'awayTeam']);

        $slug = $this->leagueSlug($fixture);

        if ($slug === null) {
            return false;
        }

        $event = $this->findEvent($fixture, $slug);

        if ($event === null) {
            return false;
        }

        $summary = $this->summary($slug, (string) $event['id']);

        if ($summary === null) {
            return false;
        }

        $changed = $this->applyHeader($fixture, $summary);
        $changed = $this->applyStatistics($fixture, $summary) || $changed;

        return $changed;
    }

    private function leagueSlug(Fixture $fixture): ?string
    {
        $name = mb_strtolower(trim((string) $fixture->league?->name));

        foreach (self::LEAGUES as $needle => $slug) {
            if (str_contains($name, $needle)) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findEvent(Fixture $fixture, string $slug): ?array
    {
        $date = Carbon::parse($fixture->kickoff_at)->utc()->format('Ymd');
        $key = "espn:scoreboard:{$slug}:{$date}";

        $events = Cache::remember($key, now()->addMinutes(10), function () use ($slug, $date): array {
            try {
                $response = Http::acceptJson()
                    ->timeout(15)
                    ->retry(2, 250, throw: false)
                    ->get(self::BASE."/{$slug}/scoreboard", ['dates' => $date]);

                return $response->successful() && is_array($response->json('events'))
                    ? $response->json('events')
                    : [];
            } catch (Throwable $exception) {
                Log::warning('ESPN scoreboard request failed', [
                    'league' => $slug,
                    'date' => $date,
                    'error' => $exception->getMessage(),
                ]);

                return [];
            }
        });

        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }

            $competition = $event['competitions'][0] ?? null;

            if (! is_array($competition)) {
                continue;
            }

            $homeMatched = $awayMatched = false;

            foreach ($competition['competitors'] ?? [] as $competitor) {
                if (! is_array($competitor)) {
                    continue;
                }

                $name = (string) ($competitor['team']['displayName'] ?? $competitor['team']['name'] ?? '');
                $isHome = ($competitor['homeAway'] ?? '') === 'home';

                if ($isHome && TeamNameMatcher::matches($name, $fixture->homeTeam->name)) {
                    $homeMatched = true;
                }

                if (! $isHome && TeamNameMatcher::matches($name, $fixture->awayTeam->name)) {
                    $awayMatched = true;
                }
            }

            if (! $homeMatched || ! $awayMatched) {
                continue;
            }

            $kickoff = isset($event['date']) ? Carbon::parse((string) $event['date']) : null;

            if ($kickoff !== null && abs($kickoff->diffInMinutes($fixture->kickoff_at)) > 180) {
                continue;
            }

            return $event;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function summary(string $slug, string $eventId): ?array
    {
        $key = "espn:summary:{$slug}:{$eventId}";

        return Cache::remember($key, now()->addMinutes(10), function () use ($slug, $eventId): ?array {
            try {
                $response = Http::acceptJson()
                    ->timeout(20)
                    ->retry(2, 250, throw: false)
                    ->get(self::BASE."/{$slug}/summary", ['event' => $eventId]);

                return $response->successful() && is_array($response->json())
                    ? $response->json()
                    : null;
            } catch (Throwable $exception) {
                Log::warning('ESPN summary request failed', [
                    'league' => $slug,
                    'event_id' => $eventId,
                    'error' => $exception->getMessage(),
                ]);

                return null;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function applyHeader(Fixture $fixture, array $summary): bool
    {
        $competition = $summary['header']['competitions'][0] ?? null;

        if (! is_array($competition)) {
            return false;
        }

        $updates = [];

        foreach ($competition['competitors'] ?? [] as $competitor) {
            if (! is_array($competitor)) {
                continue;
            }

            $isHome = ($competitor['homeAway'] ?? '') === 'home';
            $lines = $competitor['linescores'] ?? [];

            if (is_array($lines) && isset($lines[0]['displayValue']) && is_numeric($lines[0]['displayValue'])) {
                $halfTime = (int) $lines[0]['displayValue'];
                $updates[$isHome ? 'ht_home_score' : 'ht_away_score'] = $halfTime;
            }

            if (isset($competitor['score']) && is_numeric($competitor['score'])) {
                $updates[$isHome ? 'home_score' : 'away_score'] = (int) $competitor['score'];
            }
        }

        $changed = false;

        foreach ($updates as $key => $value) {
            if ($fixture->{$key} !== $value) {
                $fixture->{$key} = $value;
                $changed = true;
            }
        }

        if ($changed) {
            $fixture->save();
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function applyStatistics(Fixture $fixture, array $summary): bool
    {
        $teams = $summary['boxscore']['teams'] ?? null;

        if (! is_array($teams)) {
            return false;
        }

        $changed = false;

        foreach ($teams as $team) {
            if (! is_array($team)) {
                continue;
            }

            $name = (string) ($team['team']['displayName'] ?? $team['team']['name'] ?? '');
            $isHome = TeamNameMatcher::matches($name, $fixture->homeTeam->name);
            $isAway = TeamNameMatcher::matches($name, $fixture->awayTeam->name);

            if (! $isHome && ! $isAway) {
                continue;
            }

            $stats = [];

            foreach ($team['statistics'] ?? [] as $statistic) {
                if (is_array($statistic) && isset($statistic['name'])) {
                    $stats[(string) $statistic['name']] = $statistic['displayValue'] ?? null;
                }
            }

            $teamId = $isHome ? $fixture->home_team_id : $fixture->away_team_id;

            $row = MatchStatistic::query()->firstOrNew([
                'fixture_id' => $fixture->id,
                'team_id' => $teamId,
            ]);

            $values = array_filter([
                'is_home' => $isHome,
                'corners' => $this->intOrNull($stats['wonCorners'] ?? null),
                'yellow_cards' => $this->intOrNull($stats['yellowCards'] ?? null),
                'red_cards' => $this->intOrNull($stats['redCards'] ?? null),
                'possession' => $this->intOrNull($stats['possessionPct'] ?? null),
                'shots' => $this->intOrNull($stats['totalShots'] ?? null),
                'shots_on_target' => $this->intOrNull($stats['shotsOnTarget'] ?? null),
                'fouls' => $this->intOrNull($stats['foulsCommitted'] ?? null),
                'offsides' => $this->intOrNull($stats['offsides'] ?? null),
                'saves' => $this->intOrNull($stats['saves'] ?? null),
                'tackles' => $this->intOrNull($stats['totalTackles'] ?? null),
                'passes' => $this->intOrNull($stats['totalPasses'] ?? null),
                'pass_accuracy' => $this->percentage($stats['passPct'] ?? null),
            ], fn (mixed $value): bool => $value !== null);

            $row->fill($values);

            if ($row->isDirty()) {
                $row->save();
                $changed = true;
            }
        }

        return $changed;
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    private function percentage(mixed $value): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        return round($number <= 1 ? $number * 100 : $number, 2);
    }
}
