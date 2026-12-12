<?php

namespace App\Services\Stadium;

use App\Models\Fixture;
use App\Models\Prediction;
use App\Models\PredictionMarket;
use App\Models\StadiumPost;
use App\Models\StadiumPostLike;
use App\Models\StadiumPrediction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Stadium is the crowd layer around the model: one tap per market shows
 * where the stand disagrees with the model, receipts record who called it,
 * and a single debate thread holds the conversation.
 */
class StadiumService
{
    /** @var array<int, string> */
    public const REACTIONS = ['🔥', '⚽', '😱', '👏', '😂', '💪', '😤', '🎯'];

    /**
     * @return array<string, mixed>
     */
    public function hub(Fixture $fixture, ?User $user): array
    {
        $fixture->loadMissing(['predictions.market', 'league', 'homeTeam', 'awayTeam']);

        $posts = StadiumPost::query()
            ->with([
                'user:id,name,username,avatar_url',
                'replies' => fn ($query) => $query
                    ->visible()
                    ->with('user:id,name,username,avatar_url')
                    ->oldest()
                    ->limit(3),
            ])
            ->where('fixture_id', $fixture->id)
            ->whereNull('parent_id')
            ->discussions()
            ->visible()
            ->withCount('replies')
            ->oldest()
            ->limit(60)
            ->get();

        $likedIds = $user === null
            ? []
            : StadiumPostLike::query()
                ->where('user_id', $user->id)
                ->whereIn('stadium_post_id', $posts->pluck('id'))
                ->pluck('stadium_post_id')
                ->all();

        return [
            'posts' => $posts,
            'liked_ids' => $likedIds,
            'crowd' => $this->community($fixture, $user),
            'crowd_stats' => $this->crowdStats($fixture),
            'leaderboard' => $this->leaderboard($user),
            'receipts' => $this->receipts($fixture),
            'reactions' => $this->reactions($fixture),
            'reaction_emojis' => self::REACTIONS,
            'stats' => $this->stats($fixture),
        ];
    }

    /**
     * Per-market crowd totals next to the model probability, so the page can
     * show agreement or divergence at a glance.
     *
     * @return array<int, array<string, mixed>>
     */
    public function community(Fixture $fixture, ?User $user): array
    {
        $tallies = StadiumPrediction::query()
            ->where('fixture_id', $fixture->id)
            ->selectRaw('prediction_market_id, outcome_code, count(*) as total')
            ->groupBy('prediction_market_id', 'outcome_code')
            ->get()
            ->groupBy('prediction_market_id');

        $mine = $user === null
            ? collect()
            : StadiumPrediction::query()
                ->where('fixture_id', $fixture->id)
                ->where('user_id', $user->id)
                ->pluck('outcome_code', 'prediction_market_id');

        return $fixture->predictions
            ->groupBy('prediction_market_id')
            ->map(function (Collection $predictions) use ($tallies, $mine): array {
                $market = $predictions->first()->market;
                $counts = $tallies->get($market->id, collect())->pluck('total', 'outcome_code');
                $total = (int) $counts->sum();

                $outcomes = $predictions
                    ->sortByDesc('probability')
                    ->unique('outcome_code')
                    ->map(fn (Prediction $prediction): array => [
                        'code' => $prediction->outcome_code,
                        'label' => $prediction->outcome_label,
                        'model' => (float) $prediction->probability,
                        'votes' => (int) ($counts[$prediction->outcome_code] ?? 0),
                        'share' => $total > 0
                            ? round(((float) ($counts[$prediction->outcome_code] ?? 0) / $total) * 100, 1)
                            : 0.0,
                    ])
                    ->values()
                    ->all();

                $modelTop = $outcomes[0] ?? null;
                $crowdTop = $total > 0
                    ? collect($outcomes)->sortByDesc('votes')->first()
                    : null;

                return [
                    'market_id' => $market->id,
                    'market_code' => $market->code,
                    'market_name' => $market->name,
                    'sort_order' => (int) $market->sort_order,
                    'total' => $total,
                    'outcomes' => $outcomes,
                    'mine' => $mine->get($market->id),
                    'agreement' => $crowdTop === null ? null : $crowdTop['code'] === ($modelTop['code'] ?? null),
                    'crowd_top_label' => $crowdTop['label'] ?? null,
                    'crowd_top_share' => $crowdTop['share'] ?? null,
                    'model_top_label' => $modelTop['label'] ?? null,
                    'model_top_probability' => $modelTop['model'] ?? null,
                ];
            })
            ->sortBy('sort_order')
            ->values()
            ->all();
    }

    /**
     * @return array{picks: int, participants: int, called_it: int, accuracy: float|null}
     */
    public function crowdStats(Fixture $fixture): array
    {
        $picks = StadiumPrediction::query()->where('fixture_id', $fixture->id)->count();
        $participants = StadiumPrediction::query()
            ->where('fixture_id', $fixture->id)
            ->distinct()
            ->count('user_id');

        $wins = $this->winningOutcomes($fixture);
        $called = 0;

        if ($wins !== []) {
            $called = $this->winningPickQuery($fixture, $wins)->count();
        }

        return [
            'picks' => $picks,
            'participants' => $participants,
            'called_it' => $called,
            'accuracy' => $picks > 0 && $wins !== []
                ? round(($called / $picks) * 100, 1)
                : null,
        ];
    }

    /**
     * Users who backed the settled outcome, grouped by market.
     *
     * @return array<int, array<string, mixed>>
     */
    public function receipts(Fixture $fixture): array
    {
        $wins = $this->winningOutcomes($fixture);

        if ($wins === []) {
            return [];
        }

        $labels = Prediction::query()
            ->where('fixture_id', $fixture->id)
            ->whereIn('prediction_market_id', array_keys($wins))
            ->get()
            ->keyBy(fn (Prediction $prediction): string => $prediction->prediction_market_id.'|'.$prediction->outcome_code);

        $markets = PredictionMarket::query()
            ->whereIn('id', array_keys($wins))
            ->get()
            ->keyBy('id');

        return $this->winningPickQuery($fixture, $wins)
            ->with('user:id,name,username,avatar_url')
            ->latest()
            ->get()
            ->groupBy('prediction_market_id')
            ->map(function (Collection $picks, int|string $marketId) use ($wins, $labels, $markets): array {
                $label = $labels->get($marketId.'|'.$wins[$marketId]);
                $users = $picks->pluck('user')->filter()->unique('id')->values();

                return [
                    'market_id' => (int) $marketId,
                    'market_name' => $markets->get($marketId)?->name,
                    'outcome_label' => $label?->outcome_label,
                    'count' => $users->count(),
                    'users' => $users->take(6)->values(),
                ];
            })
            ->filter(fn (array $row): bool => $row['outcome_label'] !== null)
            ->sortBy('market_id')
            ->values()
            ->all();
    }

    /**
     * Season leaderboard of settled crowd picks, cached for ten minutes.
     *
     * @return array{leaders: array<int, array<string, mixed>>, mine: array<string, mixed>|null}
     */
    public function leaderboard(?User $user): array
    {
        // Cache plain arrays, not collections: the database cache serialises
        // values, and a cached collection can unserialise as an incomplete
        // object on some PHP builds.
        $rows = Cache::remember('stadium.leaderboard.v2', now()->addMinutes(10), function (): array {
            return $this->settledPickQuery()
                ->selectRaw("sp.user_id, count(*) as total, sum(case when r.status = 'won' then 1 else 0 end) as wins")
                ->groupBy('sp.user_id')
                ->havingRaw('count(*) >= 5')
                ->orderByRaw("sum(case when r.status = 'won' then 1 else 0 end) / count(*) desc")
                ->orderByDesc('total')
                ->limit(10)
                ->get()
                ->map(fn ($row): array => [
                    'user_id' => (int) $row->user_id,
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                ])
                ->all();
        });

        $users = User::query()
            ->whereIn('id', array_column($rows, 'user_id'))
            ->get(['id', 'name', 'username'])
            ->keyBy('id');

        $leaders = collect($rows)->map(fn (array $row): array => [
            'user_id' => $row['user_id'],
            'name' => $users[$row['user_id']]->name ?? 'Member',
            'total' => $row['total'],
            'wins' => $row['wins'],
            'accuracy' => round(($row['wins'] / max(1, $row['total'])) * 100, 1),
        ])->values()->all();

        $mine = null;

        if ($user !== null) {
            $row = $this->settledPickQuery()
                ->where('sp.user_id', $user->id)
                ->selectRaw("count(*) as total, sum(case when r.status = 'won' then 1 else 0 end) as wins")
                ->first();

            if ($row !== null && (int) $row->total > 0) {
                $mine = [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'total' => (int) $row->total,
                    'wins' => (int) $row->wins,
                    'accuracy' => round(((int) $row->wins / max(1, (int) $row->total)) * 100, 1),
                ];
            }
        }

        return ['leaders' => $leaders, 'mine' => $mine];
    }

    /**
     * @return array<string, int>
     */
    public function stats(Fixture $fixture): array
    {
        $authors = StadiumPost::query()
            ->where('fixture_id', $fixture->id)
            ->whereNotNull('user_id')
            ->distinct()
            ->count('user_id');

        $pickers = StadiumPrediction::query()
            ->where('fixture_id', $fixture->id)
            ->distinct()
            ->count('user_id');

        return [
            'posts' => StadiumPost::query()
                ->where('fixture_id', $fixture->id)
                ->discussions()
                ->visible()
                ->count(),
            'members' => max($authors, $pickers),
            'picks' => StadiumPrediction::query()->where('fixture_id', $fixture->id)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reactions(Fixture $fixture): array
    {
        $recent = StadiumPost::query()
            ->with('user:id,name,username,avatar_url')
            ->where('fixture_id', $fixture->id)
            ->reactions()
            ->visible()
            ->where('created_at', '>=', now()->subHours(3))
            ->latest()
            ->limit(40)
            ->get();

        return [
            'counts' => $recent->countBy('emoji')->sortDesc()->all(),
            'total' => $recent->count(),
            'recent' => $recent->take(12)->values(),
        ];
    }

    public function post(User $user, Fixture $fixture, ?int $parentId, string $body): StadiumPost
    {
        $parent = null;

        if ($parentId !== null) {
            $parent = StadiumPost::query()
                ->where('id', $parentId)
                ->where('fixture_id', $fixture->id)
                ->whereNull('parent_id')
                ->visible()
                ->firstOrFail();
        }

        return StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $user->id,
            'parent_id' => $parent?->id,
            'kind' => StadiumPost::KIND_DISCUSSION,
            'body' => mb_substr(trim($body), 0, 600),
        ]);
    }

    /**
     * @return array{liked: bool, likes: int}
     */
    public function toggleLike(User $user, StadiumPost $post): array
    {
        return DB::transaction(function () use ($user, $post): array {
            $existing = StadiumPostLike::query()
                ->where('stadium_post_id', $post->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $post->decrement('likes_count');
                $liked = false;
            } else {
                StadiumPostLike::create([
                    'stadium_post_id' => $post->id,
                    'user_id' => $user->id,
                ]);
                $post->increment('likes_count');
                $liked = true;
            }

            return [
                'liked' => $liked,
                'likes' => max(0, (int) $post->fresh()->likes_count),
            ];
        });
    }

    public function react(User $user, Fixture $fixture, string $emoji): StadiumPost
    {
        return StadiumPost::create([
            'fixture_id' => $fixture->id,
            'user_id' => $user->id,
            'kind' => StadiumPost::KIND_REACTION,
            'emoji' => $emoji,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function pick(User $user, Fixture $fixture, PredictionMarket $market, string $outcomeCode): array
    {
        if (! $fixture->isPredictionOpen()) {
            throw new \InvalidArgumentException('Crowd picks close at kick-off.');
        }

        $valid = $fixture->predictions
            ->where('prediction_market_id', $market->id)
            ->contains(fn ($prediction): bool => $prediction->outcome_code === $outcomeCode);

        if (! $valid) {
            throw new \InvalidArgumentException('That outcome is not part of this market.');
        }

        StadiumPrediction::updateOrCreate(
            [
                'fixture_id' => $fixture->id,
                'prediction_market_id' => $market->id,
                'user_id' => $user->id,
            ],
            ['outcome_code' => $outcomeCode],
        );

        return $this->community($fixture, $user);
    }

    public function canModerate(?User $user, StadiumPost $post): bool
    {
        return $user !== null && ($user->id === $post->user_id || $user->isAdmin());
    }

    /**
     * Market id => settled winning outcome code for this fixture.
     *
     * @return array<int, string>
     */
    private function winningOutcomes(Fixture $fixture): array
    {
        return Prediction::query()
            ->with('result')
            ->where('fixture_id', $fixture->id)
            ->get()
            ->filter(fn (Prediction $prediction): bool => $prediction->result?->status?->value === 'won')
            ->mapWithKeys(fn (Prediction $prediction): array => [
                $prediction->prediction_market_id => $prediction->outcome_code,
            ])
            ->all();
    }

    /**
     * @param  array<int, string>  $wins
     */
    private function winningPickQuery(Fixture $fixture, array $wins): Builder
    {
        return StadiumPrediction::query()
            ->where('fixture_id', $fixture->id)
            ->where(function ($query) use ($wins): void {
                foreach ($wins as $marketId => $code) {
                    $query->orWhere(function ($inner) use ($marketId, $code): void {
                        $inner->where('prediction_market_id', $marketId)
                            ->where('outcome_code', $code);
                    });
                }
            });
    }

    private function settledPickQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('stadium_predictions as sp')
            ->join('fixtures as f', function ($join): void {
                $join->on('f.id', '=', 'sp.fixture_id')->where('f.status', 'finished');
            })
            ->join('predictions as p', function ($join): void {
                $join->on('p.fixture_id', '=', 'sp.fixture_id')
                    ->on('p.prediction_market_id', '=', 'sp.prediction_market_id')
                    ->on('p.outcome_code', '=', 'sp.outcome_code');
            })
            ->join('prediction_results as r', function ($join): void {
                $join->on('r.prediction_id', '=', 'p.id')->whereIn('r.status', ['won', 'lost']);
            });
    }
}
