<?php

namespace App\Console\Commands;

use App\Models\Fixture;
use App\Models\Team;
use App\Services\Football\TeamNameKey;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MergeDuplicateTeams extends Command
{
    protected $signature = 'teams:merge-duplicates {--dry-run : Print the merge plan without changing data}';

    protected $description = 'Merge duplicate club records created by different data providers.';

    /**
     * Provider name variants whose identity cannot be derived from tokens alone.
     *
     * @var array<string, array<int, string>>
     */
    private array $manualGroups = [
        'sporting-clube-de-portugal' => ['sp-lisbon'],
        'sporting-clube-de-braga' => ['sp-braga', 'braga'],
        'benfica' => ['sport-lisboa-e-benfica'],
        'vitoria-guimaraes' => ['guimaraes'],
        'borussia-monchengladbach' => ['m-gladbach'],
        'inter-milan' => ['fc-internazionale-milano'],
        'lyon' => ['olympique-lyonnais'],
        'brest' => ['stade-brestois-29'],
        'deportivo-alaves' => ['alaves'],
    ];

    /**
     * Identity keys that must never be merged automatically because the shorter
     * name belongs to a different club (Oxford vs Oxford City).
     *
     * @var array<int, string>
     */
    private array $excludedKeys = ['oxford'];

    /**
     * @var array<int, int>
     */
    private array $finishedCounts = [];

    /**
     * @var array<int, int>
     */
    private array $openCounts = [];

    public function handle(): int
    {
        $this->loadCounts();

        $teams = Team::query()->get(['id', 'name', 'slug', 'country', 'logo_url']);
        $groups = $this->groups($teams);

        if ($groups === []) {
            $this->info('No duplicate teams found.');

            return self::SUCCESS;
        }

        $merged = 0;

        foreach ($groups as $group) {
            $group = collect($group);

            if ($this->countriesConflict($group)) {
                $this->warn('Skipping mixed-country group: '.$group->pluck('name')->implode(', '));

                continue;
            }

            $keeper = $this->keeper($group);
            $duplicates = $group
                ->reject(fn (Team $team): bool => $team->id === $keeper->id)
                ->values();

            if ($duplicates->isEmpty()) {
                continue;
            }

            $this->line(sprintf(
                '%s #%d <- %s',
                $keeper->name,
                $keeper->id,
                $duplicates
                    ->map(fn (Team $team): string => sprintf('%s #%d (%d finished)', $team->name, $team->id, $this->finishedCounts[$team->id] ?? 0))
                    ->implode(', '),
            ));

            if (! $this->option('dry-run')) {
                $this->merge($keeper, $duplicates);
            }

            $merged++;
        }

        $this->newLine();
        $this->info($this->option('dry-run')
            ? $merged.' group(s) would be merged. Re-run without --dry-run to apply.'
            : $merged.' group(s) merged.');

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Team>  $teams
     * @return array<int, array<int, Team>>
     */
    private function groups(Collection $teams): array
    {
        $clusters = [];

        foreach ($teams as $team) {
            $key = TeamNameKey::for($team->name);

            if ($key === '' || in_array($key, $this->excludedKeys, true)) {
                continue;
            }

            $clusters[] = ['key' => $key, 'teams' => [$team]];
        }

        $clusters = $this->mergeMatchingClusters($clusters);

        $groups = array_values(array_filter($clusters, fn (array $cluster): bool => count($cluster['teams']) > 1));
        $groups = array_map(fn (array $cluster): array => $cluster['teams'], $groups);

        foreach ($this->manualGroups as $keeperSlug => $duplicateSlugs) {
            $keeper = $teams->firstWhere('slug', $keeperSlug);

            if (! $keeper) {
                continue;
            }

            $ids = [$keeper->id];

            foreach ($duplicateSlugs as $slug) {
                $duplicate = $teams->firstWhere('slug', $slug);

                if ($duplicate) {
                    $ids[] = $duplicate->id;
                }
            }

            $groups = $this->absorb($groups, $ids, $teams);
        }

        return $groups;
    }

    /**
     * @param  array<int, array{key: string, teams: array<int, Team>}>  $clusters
     * @return array<int, array{key: string, teams: array<int, Team>}>
     */
    private function mergeMatchingClusters(array $clusters): array
    {
        $changed = true;

        while ($changed) {
            $changed = false;

            for ($left = 0; $left < count($clusters); $left++) {
                for ($right = $left + 1; $right < count($clusters); $right++) {
                    if (! TeamNameKey::matchesKey($clusters[$left]['key'], $clusters[$right]['key'])) {
                        continue;
                    }

                    $clusters[$left]['teams'] = array_merge($clusters[$left]['teams'], $clusters[$right]['teams']);

                    if (strlen($clusters[$right]['key']) < strlen($clusters[$left]['key'])) {
                        $clusters[$left]['key'] = $clusters[$right]['key'];
                    }

                    array_splice($clusters, $right, 1);
                    $changed = true;

                    break 2;
                }
            }
        }

        return $clusters;
    }

    /**
     * @param  Collection<int, Team>  $group
     */
    private function countriesConflict(Collection $group): bool
    {
        $neutral = ['Europe', 'World', 'International'];

        return $group->pluck('country')
            ->filter(fn (?string $country): bool => filled($country) && ! in_array($country, $neutral, true))
            ->unique()
            ->count() > 1;
    }

    /**
     * Fold a manual group into any auto-detected group it overlaps.
     *
     * @param  array<int, array<int, Team>>  $groups
     * @param  array<int, int>  $ids
     * @param  Collection<int, Team>  $teams
     * @return array<int, array<int, Team>>
     */
    private function absorb(array $groups, array $ids, Collection $teams): array
    {
        $members = $teams->whereIn('id', $ids)->values();
        $remaining = [];

        foreach ($groups as $group) {
            $groupIds = array_map(fn (Team $team): int => $team->id, $group);

            if (array_intersect($groupIds, $ids) !== []) {
                $members = $members->merge($group)->unique('id')->values();
            } else {
                $remaining[] = $group;
            }
        }

        if ($members->count() > 1) {
            $remaining[] = $members->all();
        }

        return $remaining;
    }

    /**
     * Keep the record upcoming fixtures already reference, then the one with the
     * most history. This preserves the names bettors see and avoids re-imports.
     *
     * @param  Collection<int, Team>  $group
     */
    private function keeper(Collection $group): Team
    {
        return $group->sortByDesc(fn (Team $team): string => sprintf(
            '%08d-%08d-%08d',
            $this->openCounts[$team->id] ?? 0,
            $this->finishedCounts[$team->id] ?? 0,
            $team->id,
        ))->first();
    }

    /**
     * @param  Collection<int, Team>  $duplicates
     */
    private function merge(Team $keeper, Collection $duplicates): void
    {
        DB::transaction(function () use ($keeper, $duplicates): void {
            foreach ($duplicates as $duplicate) {
                Fixture::query()
                    ->where('home_team_id', $duplicate->id)
                    ->update(['home_team_id' => $keeper->id]);

                Fixture::query()
                    ->where('away_team_id', $duplicate->id)
                    ->update(['away_team_id' => $keeper->id]);

                $this->moveRows('match_statistics', $duplicate, $keeper, ['fixture_id']);
                $this->moveRows('team_form', $duplicate, $keeper, ['fixture_id']);
                $this->moveRows('league_standings', $duplicate, $keeper, ['league_id', 'season']);

                if (blank($keeper->logo_url) && filled($duplicate->logo_url)) {
                    $keeper->update(['logo_url' => $duplicate->logo_url]);
                }

                if (blank($keeper->country) || in_array($keeper->country, ['Europe', 'World', 'International'], true)) {
                    if (filled($duplicate->country)) {
                        $keeper->update(['country' => $duplicate->country]);
                    }
                }

                $duplicate->delete();
            }
        });
    }

    /**
     * Move dependent rows, dropping the duplicate when the keeper already has a
     * row for the same unique key.
     *
     * @param  array<int, string>  $conflictColumns
     */
    private function moveRows(string $table, Team $duplicate, Team $keeper, array $conflictColumns): void
    {
        $rows = DB::table($table)->where('team_id', $duplicate->id)->get();

        foreach ($rows as $row) {
            $conflict = DB::table($table)->where('team_id', $keeper->id);

            foreach ($conflictColumns as $column) {
                $conflict->where($column, $row->{$column});
            }

            if ($conflict->exists()) {
                DB::table($table)->where('id', $row->id)->delete();
            } else {
                DB::table($table)->where('id', $row->id)->update(['team_id' => $keeper->id]);
            }
        }
    }

    private function loadCounts(): void
    {
        DB::table('fixtures')
            ->selectRaw('home_team_id as team_id, status, count(*) as total')
            ->groupBy('home_team_id', 'status')
            ->get()
            ->each(function (object $row): void {
                $this->recordCount((int) $row->team_id, (string) $row->status, (int) $row->total);
            });

        DB::table('fixtures')
            ->selectRaw('away_team_id as team_id, status, count(*) as total')
            ->groupBy('away_team_id', 'status')
            ->get()
            ->each(function (object $row): void {
                $this->recordCount((int) $row->team_id, (string) $row->status, (int) $row->total);
            });
    }

    private function recordCount(int $teamId, string $status, int $total): void
    {
        if ($status === 'finished') {
            $this->finishedCounts[$teamId] = ($this->finishedCounts[$teamId] ?? 0) + $total;

            return;
        }

        if (in_array($status, ['scheduled', 'live'], true)) {
            $this->openCounts[$teamId] = ($this->openCounts[$teamId] ?? 0) + $total;
        }
    }
}
