@php
    $user = auth()->user();
    $stats = $stadium['stats'];
    $crowdStats = $stadium['crowd_stats'];
    $crowd = collect($stadium['crowd'])->take(4);
    $modelPrompt = collect($stadium['crowd'])->firstWhere('market_code', 'match_result')
        ?? collect($stadium['crowd'])->first();
    $isLive = $fixture->status->isLive();
    $isFinished = $fixture->status->isFinished();
@endphp

<section class="stadium" id="stadium" data-stadium data-fixture="{{ $fixture->id }}" aria-labelledby="stadium-title">
    <div class="stadium-head">
        <div>
            <p class="stadium-eyebrow">
                The Stadium
                @if ($isLive)
                    <span class="stadium-live"><span class="stadium-live-dot"></span>Live now</span>
                @endif
            </p>
            <h2 class="stadium-title" id="stadium-title">Crowd vs model</h2>
            <p class="stadium-subtitle">One tap per market. See where the stand disagrees with the model, then defend your call in the debate.</p>
        </div>

        <div class="stadium-stats">
            <span class="stadium-chip"><b>{{ number_format($stats['picks']) }}</b> picks</span>
            <span class="stadium-chip"><b>{{ number_format($stats['members']) }}</b> members</span>
            @if ($crowdStats['accuracy'] !== null)
                <span class="stadium-chip"><b>{{ number_format($crowdStats['accuracy'], 1) }}%</b> called it</span>
            @endif
        </div>
    </div>

    <div class="stadium-grid">
        <div class="stadium-main">
            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Crowd numbers</p>
                    <span class="stadium-card-count">{{ $crowdStats['participants'] }} {{ \Illuminate\Support\Str::plural('member', $crowdStats['participants']) }}</span>
                </div>

                @include('predictions.partials.stadium-crowd', [
                    'crowd' => $crowd,
                    'fixture' => $fixture,
                ])
            </div>

            @if ($isFinished && $stadium['receipts'] !== [])
                <div class="stadium-card">
                    <div class="stadium-card-head">
                        <p class="stadium-card-title">Called it</p>
                        <span class="stadium-card-count">{{ $crowdStats['called_it'] }} of {{ $crowdStats['picks'] }} picks</span>
                    </div>

                    <div class="stadium-receipts">
                        @foreach ($stadium['receipts'] as $receipt)
                            <div class="stadium-receipt">
                                <div class="min-w-0">
                                    <p class="stadium-receipt-market">{{ $receipt['market_name'] }}</p>
                                    <p class="stadium-receipt-pick">{{ $receipt['outcome_label'] }}</p>
                                </div>
                                <div class="stadium-receipt-users">
                                    @foreach ($receipt['users'] as $winner)
                                        <span class="stadium-receipt-user">{{ $winner->initials() }}</span>
                                    @endforeach
                                    @if ($receipt['count'] > $receipt['users']->count())
                                        <span class="stadium-receipt-more">+{{ $receipt['count'] - $receipt['users']->count() }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">The debate</p>
                    <span class="stadium-card-count" data-stadium-post-count>{{ number_format($stats['posts']) }} {{ \Illuminate\Support\Str::plural('post', $stats['posts']) }}</span>
                </div>

                @if ($modelPrompt)
                    <div class="stadium-prompt">
                        <p class="stadium-prompt-label">The model says</p>
                        <p class="stadium-prompt-call">
                            {{ $modelPrompt['model_top_label'] }}
                            <b>{{ number_format((float) $modelPrompt['model_top_probability'], 1) }}%</b>
                        </p>
                        <p class="stadium-prompt-copy">Agree or fade? Tell the stand what you see.</p>
                    </div>
                @endif

                @auth
                    <form class="stadium-composer" data-stadium-post-form data-post-url="{{ route('stadium.posts.store', $fixture) }}">
                        <div class="stadium-composer-head">
                            <span class="stadium-avatar">{{ $user->initials() }}</span>
                            <textarea name="body" rows="3" maxlength="600" required placeholder="Make your case…"></textarea>
                        </div>
                        <div class="stadium-composer-actions">
                            <span class="stadium-hint-inline">Picks lock at kick-off. Posts stay open.</span>
                            <button type="submit" class="stadium-btn stadium-btn-primary" data-post-submit>Post to the debate</button>
                        </div>
                    </form>
                @else
                    <div class="stadium-signin">
                        <p><b>Join the stand.</b> Pick with one tap and argue your case.</p>
                        <div>
                            <a href="{{ route('login') }}" class="stadium-btn stadium-btn-primary">Sign in</a>
                            <a href="{{ route('register') }}" class="stadium-btn">Create account</a>
                        </div>
                    </div>
                @endauth

                <div class="stadium-posts" data-stadium-posts>
                    @forelse ($stadium['posts'] as $post)
                        @include('predictions.partials.stadium-post', [
                            'post' => $post,
                            'liked' => in_array($post->id, $stadium['liked_ids'], true),
                            'canModerate' => $user !== null && ($user->id === $post->user_id || $user->isAdmin()),
                            'isReply' => false,
                        ])
                    @empty
                        <p class="stadium-empty">No one has called it yet. Start the debate.</p>
                    @endforelse
                </div>
            </div>

            @if ($isLive)
                <div class="stadium-card">
                    <div class="stadium-card-head">
                        <p class="stadium-card-title">Live reactions</p>
                        <span class="stadium-card-count" data-stadium-reaction-total>{{ $stadium['reactions']['total'] }}</span>
                    </div>
                    @include('predictions.partials.stadium-reactions', [
                        'reactions' => $stadium['reactions'],
                        'emojis' => $stadium['reaction_emojis'],
                        'fixture' => $fixture,
                    ])
                </div>
            @endif
        </div>

        <aside class="stadium-side">
            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Leaderboard</p>
                    <span class="stadium-card-count">5+ settled</span>
                </div>

                @if ($stadium['leaderboard']['leaders'] !== [])
                    <div class="stadium-board">
                        @foreach ($stadium['leaderboard']['leaders'] as $index => $leader)
                            <div class="stadium-board-row {{ $stadium['leaderboard']['mine'] && $stadium['leaderboard']['mine']['user_id'] === $leader['user_id'] ? 'is-mine' : '' }}">
                                <span class="stadium-board-rank">{{ $index + 1 }}</span>
                                <span class="stadium-board-name">{{ $leader['name'] }}</span>
                                <span class="stadium-board-score">{{ number_format($leader['accuracy'], 1) }}%</span>
                                <span class="stadium-board-meta">{{ $leader['wins'] }}/{{ $leader['total'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="stadium-empty">The table opens when members have five settled picks.</p>
                @endif

                @if ($stadium['leaderboard']['mine'])
                    <div class="stadium-board-you">
                        <span>Your record</span>
                        <b>{{ number_format($stadium['leaderboard']['mine']['accuracy'], 1) }}%</b>
                        <i>{{ $stadium['leaderboard']['mine']['wins'] }}/{{ $stadium['leaderboard']['mine']['total'] }}</i>
                    </div>
                @endif
            </div>

            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">How it works</p>
                </div>
                <ul class="stadium-rules">
                    <li><b>One tap.</b> Pick an outcome per market before kick-off.</li>
                    <li><b>Crowd vs model.</b> The bar shows crowd share; the marker is the model's number.</li>
                    <li><b>Receipts.</b> Settled picks count toward your accuracy and the leaderboard.</li>
                    <li><b>No money.</b> This is reputation, not a wager.</li>
                </ul>
            </div>
        </aside>
    </div>
</section>
