<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Football\TeamNameMatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('betly:sync-team-logos {--limit=60} {--sleep=2} {--upcoming : Only sync teams with upcoming fixtures}')]
#[Description('Find missing club crests through TheSportsDB and store the badge URL.')]
class SyncTeamLogos extends Command
{
    public function handle(): int
    {
        $limit = max(1, min(300, (int) $this->option('limit')));
        $sleep = max(1, min(10, (int) $this->option('sleep')));

        $teams = Team::query()
            ->when($this->option('upcoming'), function ($query): void {
                $query->where(function ($query): void {
                    $query->whereHas('homeFixtures', fn ($fixture) => $fixture->upcoming()->real())
                        ->orWhereHas('awayFixtures', fn ($fixture) => $fixture->upcoming()->real());
                });
            })
            ->orderBy('id')
            ->limit(1000)
            ->get()
            ->filter(function (Team $team): bool {
                if (blank($team->logo_url)) {
                    return true;
                }

                if (! str_starts_with((string) $team->logo_url, '/')) {
                    return false;
                }

                return ! is_file(public_path(ltrim((string) $team->logo_url, '/')));
            })
            ->take($limit);

        if ($teams->isEmpty()) {
            $this->info('All active teams already have a crest.');

            return self::SUCCESS;
        }

        $updated = 0;
        $missed = 0;

        foreach ($teams as $team) {
            try {
                $key = (string) config('football.sportsdb_key');
                $base = rtrim((string) config('football.sportsdb_base_url', 'https://www.thesportsdb.com/api/v1/json'), '/');

                if ($key === '') {
                    $this->warn('THESPORTSDB_API_KEY is not configured.');

                    return self::FAILURE;
                }

                $response = Http::timeout(20)
                    ->acceptJson()
                    ->get($base.'/'.$key.'/searchteams.php', [
                        't' => $team->name,
                    ]);

                $candidates = $response->successful() ? (array) $response->json('teams', []) : [];

                $match = collect($candidates)->first(function (array $candidate) use ($team): bool {
                    $sport = strtolower((string) ($candidate['strSport'] ?? ''));

                    return ($sport === '' || $sport === 'soccer')
                        && TeamNameMatcher::matches((string) ($candidate['strTeam'] ?? ''), $team->name);
                });

                $badge = is_array($match)
                    ? trim((string) ($match['strBadge'] ?? $match['strLogo'] ?? ''))
                    : '';

                if ($badge === '') {
                    $missed++;
                    $this->line("No crest match: {$team->name}");

                    continue;
                }

                $team->update(['logo_url' => $badge]);
                $updated++;
                $this->line("Crest found: {$team->name}");
            } catch (Throwable $exception) {
                $missed++;
                $this->warn("Could not fetch {$team->name}: {$exception->getMessage()}");
            }

            usleep($sleep * 1_000_000);
        }

        $this->info("Team logo sync complete: {$updated} updated, {$missed} without a match.");

        return self::SUCCESS;
    }
}
