<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Services\Football\TeamNameKey;
use App\Services\MultiSport\MultiSportFixtureImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('betly:import-table-tennis-history {--pages=300 : Matchup pages to read from the public sitemap} {--sleep=60 : Milliseconds between page requests} {--sitemap=matches-1.xml : Sitemap file to read} {--active : Also read recent matchup pages for players in upcoming fixtures} {--active-limit=150 : Maximum active-player pages to read} {--pairs= : Comma separated surname token pairs (a:b) for targeted matchup pages}')]
#[Description('Import finished table-tennis results and set scores from Table Tennis Totals for model training and settlement.')]
class ImportTableTennisHistory extends Command
{
    private const BASE_URL = 'https://tabletennistotals.com';

    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    public function handle(MultiSportFixtureImporter $importer): int
    {
        @set_time_limit(0);

        $pages = max(1, min(500, (int) $this->option('pages')));
        $sleepMs = max(0, min(2000, (int) $this->option('sleep')));
        $sitemap = preg_replace('/[^a-z0-9._-]/i', '', (string) $this->option('sitemap')) ?: 'matches-1.xml';
        $allUrls = $this->sitemapUrls($sitemap);
        $urls = array_slice($allUrls, 0, $pages);

        if ((bool) $this->option('active')) {
            $activeLimit = max(1, min(400, (int) $this->option('active-limit')));
            $urls = array_values(array_unique(array_merge(
                $urls,
                $this->activePlayerUrls($allUrls, $activeLimit),
            )));
        }

        $pairOption = trim((string) $this->option('pairs'));

        if ($pairOption !== '') {
            $urls = array_values(array_unique(array_merge(
                $urls,
                $this->pairUrls($allUrls, $pairOption),
            )));
        }

        if ($urls === []) {
            $this->error('No table-tennis matchup URLs were found in the sitemap.');

            return self::FAILURE;
        }

        $created = $updated = $skipped = 0;
        $rowsRead = 0;

        foreach ($urls as $url) {
            $slug = basename((string) parse_url($url, PHP_URL_PATH));
            $html = $this->fetchPage($url);

            if ($html === null) {
                $skipped++;

                continue;
            }

            $rows = $this->parsePage($html, $slug);
            $rowsRead += count($rows);
            $result = $importer->importRows($rows);
            $created += $result['created'];
            $updated += $result['updated'];
            $skipped += $result['skipped'];

            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }

        $this->table(
            ['Pages', 'Rows read', 'Created', 'Updated', 'Skipped'],
            [[count($urls), $rowsRead, $created, $updated, $skipped]],
        );

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function sitemapUrls(string $sitemap): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(30)
                ->get(self::BASE_URL.'/sitemaps/'.$sitemap);

            preg_match_all('/<loc>([^<]+)<\/loc>/', (string) $response->body(), $matches);

            return array_values(array_unique($matches[1] ?? []));
        } catch (Throwable $exception) {
            Log::warning('Table Tennis Totals sitemap request failed', ['error' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * Matchup pages matching explicit surname token pairs ("boura:stejskal").
     *
     * @param  array<int, string>  $urls
     * @return array<int, string>
     */
    private function pairUrls(array $urls, string $pairs): array
    {
        $selected = [];

        foreach (explode(',', $pairs) as $pair) {
            $tokens = array_values(array_filter(array_map(
                fn (string $token): string => strtolower(trim($token)),
                explode(':', $pair),
            ), fn (string $token): bool => strlen($token) >= 3));

            if (count($tokens) < 2) {
                continue;
            }

            $found = 0;

            foreach ($urls as $url) {
                $slug = strtolower(basename((string) parse_url($url, PHP_URL_PATH)));

                foreach ($tokens as $token) {
                    if (! preg_match('/(^|-)'.preg_quote($token, '/').'(-|$)/', $slug)) {
                        continue 2;
                    }
                }

                $selected[$url] = true;
                $found++;

                if ($found >= 2) {
                    break;
                }
            }
        }

        return array_keys($selected);
    }

    /**
     * Recent matchup pages that include players from upcoming fixtures.
     *
     * @param  array<int, string>  $urls
     * @return array<int, string>
     */
    private function activePlayerUrls(array $urls, int $limit): array
    {
        $fixtures = Fixture::query()
            ->where('sport', 'table_tennis')
            ->where('status', 'scheduled')
            ->where('kickoff_at', '>=', now()->subDay())
            ->with(['homeTeam', 'awayTeam'])
            ->get();

        if ($fixtures->isEmpty() || $urls === []) {
            return [];
        }

        $tokens = [];

        foreach ($fixtures as $fixture) {
            foreach ([$fixture->homeTeam?->name, $fixture->awayTeam?->name] as $name) {
                if (! is_string($name) || trim($name) === '') {
                    continue;
                }

                $nameTokens = array_values(array_filter(
                    TeamNameKey::tokens($name),
                    fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, ['sr', 'snr', 'jr', 'jnr'], true),
                ));

                if ($nameTokens === []) {
                    continue;
                }

                usort($nameTokens, fn (string $left, string $right): int => strlen($right) <=> strlen($left));
                $tokens[$nameTokens[0]] = true;
            }
        }

        $selected = [];

        foreach (array_keys($tokens) as $token) {
            $pattern = '/(^|-)'.preg_quote((string) $token, '/').'(-|$)/';
            $foundForPlayer = 0;

            foreach ($urls as $url) {
                $slug = strtolower(basename((string) parse_url($url, PHP_URL_PATH)));

                if (! preg_match($pattern, $slug)) {
                    continue;
                }

                $selected[$url] = true;
                $foundForPlayer++;

                if ($foundForPlayer >= 1 || count($selected) >= $limit) {
                    break;
                }
            }

            if (count($selected) >= $limit) {
                break;
            }
        }

        return array_slice(array_keys($selected), 0, $limit);
    }

    private function fetchPage(string $url): ?string
    {
        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(20)
                ->get($url);

            return $response->successful() ? $response->body() : null;
        } catch (Throwable $exception) {
            Log::warning('Table Tennis Totals match page request failed', [
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parsePage(string $html, string $slug): array
    {
        $leagueSlug = 'table-tennis';
        $leagueName = 'Table Tennis';

        if (preg_match('/href="\/leagues\/([^"]+)"[^>]*>([^<]+)<\/a>/', $html, $leagueMatch)) {
            $leagueSlug = trim($leagueMatch[1]) ?: $leagueSlug;
            $leagueName = trim(html_entity_decode($leagueMatch[2])) ?: $leagueName;
        }

        $rowMarker = 'border-b border-gray-100 dark:border-gray-700 last:border-0 py-3';
        $parts = explode($rowMarker, $html);

        if (count($parts) <= 1) {
            return [];
        }

        array_shift($parts);
        $rows = [];

        foreach ($parts as $segment) {
            $row = $this->parseRow($segment, $slug, $leagueSlug, $leagueName);

            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseRow(string $segment, string $slug, string $leagueSlug, string $leagueName): ?array
    {
        if (! preg_match('/<p class="text-sm font-medium[^"]*">(\d)-(\d)<\/p>/', $segment, $scoreMatch)
            || ! preg_match('/>(\d+)<!-- --> pts</', $segment, $pointsMatch)
            || ! preg_match('/>(\d{1,2}\/\d{1,2}\/\d{2}, [^<]+)</', $segment, $dateMatch)) {
            return null;
        }

        $playerParts = preg_split(
            '/<div class="bg-white dark:bg-gray-900 px-3 py-1\.5 text-xs truncate[^"]*">/',
            $segment,
        ) ?: [];

        if (count($playerParts) < 3) {
            return null;
        }

        $players = [];

        foreach ([1, 2] as $index) {
            $part = $playerParts[$index] ?? '';
            $name = trim(html_entity_decode((string) strtok($part, '<')));

            if ($name === '') {
                return null;
            }

            preg_match_all('/tabular-nums[^"]*">(\d+)<\/div>/', $part, $pointMatch);
            $points = array_map('intval', $pointMatch[1] ?? []);

            if (count($points) < 3) {
                return null;
            }

            $players[] = ['name' => $name, 'points' => array_slice($points, 0, 5)];
        }

        $homePoints = array_sum($players[0]['points']);
        $awayPoints = array_sum($players[1]['points']);
        $totalPoints = $homePoints + $awayPoints;

        if ($totalPoints !== (int) $pointsMatch[1]) {
            $totalPoints = (int) $pointsMatch[1];
        }

        try {
            $kickoff = Carbon::createFromFormat(
                'm/d/y, g:i A',
                trim(html_entity_decode($dateMatch[1])),
                'America/New_York',
            )->utc();
        } catch (Throwable) {
            return null;
        }

        $homeSets = (int) $scoreMatch[1];
        $awaySets = (int) $scoreMatch[2];
        $homeName = $players[0]['name'];
        $awayName = $players[1]['name'];
        $hash = substr(sha1(implode('|', [
            $slug, $kickoff->toIso8601String(), $homeName, $awayName, "{$homeSets}-{$awaySets}", $totalPoints,
        ])), 0, 24);

        $homeKey = $this->playerKey($homeName) ?: $slug;
        $awayKey = $this->playerKey($awayName) ?: $slug;

        return [
            'provider_id' => "tttotals:table_tennis:{$hash}",
            'sport' => 'table_tennis',
            'kickoff_at' => $kickoff->toIso8601String(),
            'status' => 'finished',
            'minute' => null,
            'venue' => null,
            'league' => [
                'provider_id' => 'tttotals:league:'.$leagueSlug,
                'name' => $leagueName,
                'short_name' => $leagueName,
                'country' => $this->leagueCountry($leagueSlug),
                'logo' => null,
                'season' => $kickoff->year,
                'priority' => str_contains($leagueSlug, 'setka') ? 2 : 5,
                'round' => null,
            ],
            'home' => [
                'provider_id' => 'tttotals:player:'.$homeKey,
                'name' => $homeName,
                'short_name' => $homeName,
                'logo' => null,
            ],
            'away' => [
                'provider_id' => 'tttotals:player:'.$awayKey,
                'name' => $awayName,
                'short_name' => $awayName,
                'logo' => null,
            ],
            'home_score' => $homeSets,
            'away_score' => $awaySets,
            'raw' => [
                'source' => 'tabletennistotals',
                'sport' => 'table_tennis',
                'matchup' => $slug,
                'table_tennis_stats' => [
                    'total_points' => $totalPoints,
                    'home_points' => $homePoints,
                    'away_points' => $awayPoints,
                    'point_margin' => $homePoints - $awayPoints,
                    'home_sets' => $homeSets,
                    'away_sets' => $awaySets,
                    'home_set_points' => $players[0]['points'],
                    'away_set_points' => $players[1]['points'],
                ],
            ],
        ];
    }

    private function playerKey(string $name): string
    {
        $tokens = array_values(array_filter(
            TeamNameKey::tokens($name),
            fn (string $token): bool => ! in_array($token, ['sr', 'snr', 'jr', 'jnr'], true),
        ));
        sort($tokens);

        return implode('-', $tokens);
    }

    private function leagueCountry(string $leagueSlug): ?string
    {
        return match (true) {
            str_contains($leagueSlug, 'setka') => 'Ukraine',
            str_contains($leagueSlug, 'czech') => 'Czech Republic',
            str_contains($leagueSlug, 'tt-elite'), str_contains($leagueSlug, 'tt-cup') => 'Poland',
            default => null,
        };
    }
}
