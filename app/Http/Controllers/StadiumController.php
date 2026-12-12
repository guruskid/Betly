<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\PredictionMarket;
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
            'parent_id' => ['nullable', 'integer'],
        ]);

        $post = $this->stadium->post(
            $request->user(),
            $fixture,
            isset($validated['parent_id']) ? (int) $validated['parent_id'] : null,
            (string) $validated['body'],
        );

        $post->load(['user:id,name,username,avatar_url']);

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
            $crowd = $this->stadium->pick(
                $request->user(),
                $fixture,
                $market,
                (string) $validated['outcome_code'],
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['outcome_code' => $exception->getMessage()]);
        }

        return $this->respond($request, [
            'community_html' => view('predictions.partials.stadium-crowd', [
                'crowd' => array_slice($crowd, 0, 4),
                'fixture' => $fixture,
            ])->render(),
        ], 'Crowd pick saved.');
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
