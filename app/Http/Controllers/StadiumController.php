<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\PredictionMarket;
use App\Models\StadiumPoll;
use App\Models\StadiumPollOption;
use App\Models\StadiumPost;
use App\Services\Stadium\StadiumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StadiumController extends Controller
{
    public function __construct(private readonly StadiumService $stadium) {}

    public function storePost(Request $request, Fixture $fixture): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:600'],
            'market_id' => ['nullable', 'integer', Rule::exists('prediction_markets', 'id')->where('is_active', true)],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $post = $this->stadium->post(
            $request->user(),
            $fixture,
            isset($validated['market_id']) ? (int) $validated['market_id'] : null,
            isset($validated['parent_id']) ? (int) $validated['parent_id'] : null,
            (string) $validated['body'],
        );

        $post->load(['user:id,name,username,avatar_url', 'market:id,code,name']);

        return $this->respond($request, [
            'post_html' => view('predictions.partials.stadium-post', [
                'post' => $post,
                'liked' => false,
                'canModerate' => true,
                'isReply' => false,
            ])->render(),
            'count' => $this->stadium->stats($fixture)['posts'],
        ], 'Posted to the Stadium.');
    }

    public function destroyPost(Request $request, StadiumPost $post): JsonResponse|RedirectResponse
    {
        if (! $this->stadium->canModerate($request->user(), $post)) {
            abort(403);
        }

        $post->update(['is_hidden' => true]);

        return $this->respond($request, [
            'deleted' => true,
            'id' => $post->id,
        ], 'Post removed.');
    }

    public function likePost(Request $request, StadiumPost $post): JsonResponse|RedirectResponse
    {
        $result = $this->stadium->toggleLike($request->user(), $post);

        return $this->respond($request, $result, $result['liked'] ? 'Liked.' : 'Like removed.');
    }

    public function react(Request $request, Fixture $fixture): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'emoji' => ['required', 'string', Rule::in(StadiumService::REACTIONS)],
        ]);

        $this->stadium->react($request->user(), $fixture, (string) $validated['emoji']);

        $reactions = $this->stadium->reactions($fixture);

        return $this->respond($request, [
            'counts' => $reactions['counts'],
            'total' => $reactions['total'],
            'stream_html' => view('predictions.partials.stadium-reactions', [
                'reactions' => $reactions,
                'emojis' => StadiumService::REACTIONS,
                'fixture' => $fixture,
            ])->render(),
        ], 'Reaction sent.');
    }

    public function pick(Request $request, Fixture $fixture): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'market_id' => ['required', 'integer', Rule::exists('prediction_markets', 'id')->where('is_active', true)],
            'outcome_code' => ['required', 'string', 'max:40'],
        ]);

        $fixture->loadMissing('predictions.market');
        $market = PredictionMarket::findOrFail((int) $validated['market_id']);

        try {
            $community = $this->stadium->pick(
                $request->user(),
                $fixture,
                $market,
                (string) $validated['outcome_code'],
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['outcome_code' => $exception->getMessage()]);
        }

        return $this->respond($request, [
            'community_html' => view('predictions.partials.stadium-community', [
                'community' => $community,
                'fixture' => $fixture,
            ])->render(),
        ], 'Community pick saved.');
    }

    public function storePoll(Request $request, Fixture $fixture): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:5', 'max:140'],
            'options' => ['required', 'array', 'min:2', 'max:4'],
            'options.*' => ['required', 'string', 'min:1', 'max:80'],
        ]);

        try {
            $poll = $this->stadium->createPoll(
                $request->user(),
                $fixture,
                (string) $validated['question'],
                (array) $validated['options'],
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['question' => $exception->getMessage()]);
        }

        $poll->load('options');

        return $this->respond($request, [
            'poll_html' => view('predictions.partials.stadium-poll', [
                'poll' => [
                    'id' => $poll->id,
                    'question' => $poll->question,
                    'is_open' => $poll->isOpen(),
                    'total' => 0,
                    'mine' => null,
                    'options' => $poll->options->map(fn (StadiumPollOption $option): array => [
                        'id' => $option->id,
                        'label' => $option->label,
                        'votes' => 0,
                        'share' => 0.0,
                        'mine' => false,
                    ])->all(),
                ],
                'fixture' => $fixture,
            ])->render(),
        ], 'Poll created.');
    }

    public function vote(Request $request, StadiumPoll $poll): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'option_id' => ['required', 'integer', Rule::exists('stadium_poll_options', 'id')->where('stadium_poll_id', $poll->id)],
        ]);

        $option = StadiumPollOption::findOrFail((int) $validated['option_id']);

        try {
            $poll = $this->stadium->vote($request->user(), $poll, $option);
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['option_id' => $exception->getMessage()]);
        }

        $total = (int) $poll->options->sum('votes_count');
        $mine = $poll->votes()->where('user_id', $request->user()->id)->value('stadium_poll_option_id');

        return $this->respond($request, [
            'poll_html' => view('predictions.partials.stadium-poll', [
                'poll' => [
                    'id' => $poll->id,
                    'question' => $poll->question,
                    'is_open' => $poll->isOpen(),
                    'total' => $total,
                    'mine' => $mine,
                    'options' => $poll->options->map(fn (StadiumPollOption $item): array => [
                        'id' => $item->id,
                        'label' => $item->label,
                        'votes' => (int) $item->votes_count,
                        'share' => $total > 0 ? round((((int) $item->votes_count) / $total) * 100, 1) : 0.0,
                        'mine' => (int) $mine === $item->id,
                    ])->all(),
                ],
                'fixture' => $poll->fixture,
            ])->render(),
        ], 'Vote recorded.');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(Request $request, array $payload, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($payload + ['message' => $message]);
        }

        return back()->with('success', $message);
    }
}
