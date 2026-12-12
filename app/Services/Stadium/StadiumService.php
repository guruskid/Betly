<?php

namespace App\Services\Stadium;

use App\Models\Fixture;
use App\Models\PredictionMarket;
use App\Models\StadiumPoll;
use App\Models\StadiumPollOption;
use App\Models\StadiumPollVote;
use App\Models\StadiumPost;
use App\Models\StadiumPostLike;
use App\Models\StadiumPrediction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StadiumService
{
    /** @var array<int, string> */
    public const REACTIONS = ['🔥', '⚽', '😱', '👏', '😂', '💪', '😤', '🎯'];

    /**
     * Everything the match hub renders in one payload.
     *
     * @return array<string, mixed>
     */
    public function hub(Fixture $fixture, ?User $user): array
    {
        $fixture->loadMissing(['predictions.market', 'league', 'homeTeam', 'awayTeam']);

        $posts = StadiumPost::query()
            ->with([
                'user:id,name,username,avatar_url',
                'market:id,code,name',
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
            ->latest()
            ->limit(40)
            ->get();

        $likedIds = $user === null
            ? []
            : StadiumPostLike::query()
                ->where('user_id', $user->id)
                ->whereIn('stadium_post_id', $posts->pluck('id'))
                ->pluck('stadium_post_id')
                ->all();

        $community = $this->community($fixture, $user);

        return [
            'posts' => $posts,
            'liked_ids' => $likedIds,
            'community' => $community,
            'market_threads' => $this->marketThreads($fixture),
            'polls' => $this->polls($fixture, $user),
            'reactions' => $this->reactions($fixture),
            'stats' => $this->stats($fixture),
            'trending' => $this->trending($fixture),
            'reaction_emojis' => self::REACTIONS,
        ];
    }

    /**
     * Per-market community picks, with the model probability alongside.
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
                    ->map(fn ($prediction): array => [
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

                return [
                    'market_id' => $market->id,
                    'market_code' => $market->code,
                    'market_name' => $market->name,
                    'total' => $total,
                    'outcomes' => $outcomes,
                    'mine' => $mine->get($market->id),
                ];
            })
            ->sortBy(fn (array $item): int => (int) ($item['total'] === 0 ? 1 : 0))
            ->values()
            ->all();
    }

    /**
     * Discussion activity attached to each market for the thread list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function marketThreads(Fixture $fixture): array
    {
        $activity = StadiumPost::query()
            ->where('fixture_id', $fixture->id)
            ->whereNotNull('prediction_market_id')
            ->discussions()
            ->visible()
            ->selectRaw('prediction_market_id, count(*) as posts, max(created_at) as last_at, sum(likes_count) as likes')
            ->groupBy('prediction_market_id')
            ->get()
            ->keyBy('prediction_market_id');

        return PredictionMarket::query()
            ->where('is_active', true)
            ->whereIn('id', $fixture->predictions->pluck('prediction_market_id')->unique())
            ->get()
            ->map(fn (PredictionMarket $market): array => [
                'market_id' => $market->id,
                'code' => $market->code,
                'name' => $market->name,
                'posts' => (int) ($activity[$market->id]->posts ?? 0),
                'likes' => (int) ($activity[$market->id]->likes ?? 0),
                'last_at' => $activity[$market->id]->last_at ?? null,
            ])
            ->sortByDesc('posts')
            ->values()
            ->all();
    }

    /**
     * Top market conversations in this match, weighted by posts and likes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function trending(Fixture $fixture): array
    {
        return collect($this->marketThreads($fixture))
            ->map(fn (array $thread): array => $thread + [
                'score' => ($thread['posts'] * 3) + $thread['likes'],
            ])
            ->filter(fn (array $thread): bool => $thread['posts'] > 0)
            ->sortByDesc('score')
            ->take(3)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function polls(Fixture $fixture, ?User $user): array
    {
        $polls = StadiumPoll::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_hidden', false)
            ->with('options')
            ->latest()
            ->limit(6)
            ->get();

        $votes = $user === null
            ? collect()
            : StadiumPollVote::query()
                ->where('user_id', $user->id)
                ->whereIn('stadium_poll_id', $polls->pluck('id'))
                ->pluck('stadium_poll_option_id', 'stadium_poll_id');

        return $polls->map(function (StadiumPoll $poll) use ($votes): array {
            $total = (int) $poll->options->sum('votes_count');

            return [
                'id' => $poll->id,
                'question' => $poll->question,
                'is_open' => $poll->isOpen(),
                'total' => $total,
                'mine' => $votes->get($poll->id),
                'options' => $poll->options->map(fn (StadiumPollOption $option): array => [
                    'id' => $option->id,
                    'label' => $option->label,
                    'votes' => (int) $option->votes_count,
                    'share' => $total > 0
                        ? round((((int) $option->votes_count) / $total) * 100, 1)
                        : 0.0,
                    'mine' => (int) $votes->get($poll->id) === $option->id,
                ])->all(),
            ];
        })->all();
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

        $counts = $recent->countBy('emoji')->sortDesc()->all();

        return [
            'counts' => $counts,
            'total' => $recent->count(),
            'recent' => $recent->take(12)->values(),
        ];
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
            'polls' => StadiumPoll::query()
                ->where('fixture_id', $fixture->id)
                ->where('is_hidden', false)
                ->count(),
        ];
    }

    public function post(User $user, Fixture $fixture, ?int $marketId, ?int $parentId, string $body): StadiumPost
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
            'prediction_market_id' => $parent?->prediction_market_id ?? $marketId,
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
            throw new \InvalidArgumentException('Community picks close at kick-off.');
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

    public function createPoll(User $user, Fixture $fixture, string $question, array $labels): StadiumPoll
    {
        $active = StadiumPoll::query()
            ->where('fixture_id', $fixture->id)
            ->where('is_hidden', false)
            ->count();

        if ($active >= 6) {
            throw new \InvalidArgumentException('This match already has the maximum number of polls.');
        }

        return DB::transaction(function () use ($user, $fixture, $question, $labels): StadiumPoll {
            $poll = StadiumPoll::create([
                'fixture_id' => $fixture->id,
                'user_id' => $user->id,
                'question' => mb_substr(trim($question), 0, 140),
                'closes_at' => $fixture->kickoff_at,
            ]);

            foreach (array_values($labels) as $index => $label) {
                $poll->options()->create([
                    'label' => mb_substr(trim($label), 0, 80),
                    'sort_order' => $index,
                ]);
            }

            return $poll->load('options');
        });
    }

    public function vote(User $user, StadiumPoll $poll, StadiumPollOption $option): StadiumPoll
    {
        if ($option->stadium_poll_id !== $poll->id) {
            throw new \InvalidArgumentException('That option does not belong to this poll.');
        }

        if (! $poll->isOpen()) {
            throw new \InvalidArgumentException('This poll is closed.');
        }

        DB::transaction(function () use ($user, $poll, $option): void {
            $existing = StadiumPollVote::query()
                ->where('stadium_poll_id', $poll->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing && $existing->stadium_poll_option_id === $option->id) {
                return;
            }

            if ($existing) {
                StadiumPollOption::query()
                    ->whereKey($existing->stadium_poll_option_id)
                    ->where('votes_count', '>', 0)
                    ->decrement('votes_count');

                $existing->update(['stadium_poll_option_id' => $option->id]);
            } else {
                StadiumPollVote::create([
                    'stadium_poll_id' => $poll->id,
                    'stadium_poll_option_id' => $option->id,
                    'user_id' => $user->id,
                ]);
            }

            $option->increment('votes_count');
        });

        return $poll->fresh('options');
    }

    public function canModerate(?User $user, StadiumPost $post): bool
    {
        return $user !== null && ($user->id === $post->user_id || $user->isAdmin());
    }
}
