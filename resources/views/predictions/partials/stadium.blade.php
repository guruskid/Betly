@php
    $user = auth()->user();
    $stats = $stadium['stats'];
    $isLive = $fixture->status->isLive();
    $polls = $stadium['polls'];
    $marketThreads = $stadium['market_threads'];
    $trending = $stadium['trending'];
    $community = $stadium['community'];
    $postEndpoint = route('stadium.posts.store', $fixture);
@endphp

<section
    class="stadium"
    id="stadium"
    data-stadium
    data-fixture="{{ $fixture->id }}"
    aria-labelledby="stadium-title"
>
    <div class="stadium-head">
        <div>
            <p class="stadium-eyebrow">
                The Stadium
                @if ($isLive)
                    <span class="stadium-live"><span class="stadium-live-dot"></span>Live now</span>
                @endif
            </p>
            <h2 class="stadium-title" id="stadium-title">{{ $fixture->fixtureLabel() }}</h2>
            <p class="stadium-subtitle">Match talk, market calls, community picks and live reactions — all in one place.</p>
        </div>

        <div class="stadium-stats">
            <span class="stadium-chip"><b>{{ number_format($stats['members']) }}</b> members</span>
            <span class="stadium-chip"><b>{{ number_format($stats['posts']) }}</b> posts</span>
            <span class="stadium-chip"><b>{{ number_format($stats['polls']) }}</b> polls</span>
        </div>
    </div>

    <div class="stadium-grid">
        <div class="stadium-main">
            <div class="stadium-card">
                @auth
                    <form class="stadium-composer" data-stadium-post-form data-post-url="{{ $postEndpoint }}">
                        <div class="stadium-composer-head">
                            <span class="stadium-avatar">{{ $user->initials() }}</span>
                            <textarea
                                name="body"
                                rows="3"
                                maxlength="600"
                                required
                                placeholder="What are you seeing in this match?"
                            ></textarea>
                        </div>

                        <div class="stadium-composer-actions">
                            <label class="stadium-select-wrap">
                                <span>Post in</span>
                                <select name="market_id" class="stadium-select">
                                    <option value="">Match discussion</option>
                                    @foreach ($marketThreads as $thread)
                                        <option value="{{ $thread['market_id'] }}">{{ $thread['name'] }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <button type="submit" class="stadium-btn stadium-btn-primary" data-post-submit>Post to Stadium</button>
                        </div>
                    </form>
                @else
                    <div class="stadium-signin">
                        <p><b>Join the Stadium.</b> Discuss the match, call your markets and see how the crowd splits.</p>
                        <div>
                            <a href="{{ route('login') }}" class="stadium-btn stadium-btn-primary">Sign in</a>
                            <a href="{{ route('register') }}" class="stadium-btn">Create account</a>
                        </div>
                    </div>
                @endauth
            </div>

            @if ($trending !== [])
                <div class="stadium-card stadium-trending">
                    <p class="stadium-card-title">Trending discussions</p>
                    <div class="stadium-trending-list">
                        @foreach ($trending as $thread)
                            <span class="stadium-trending-item">
                                <b>{{ $thread['name'] }}</b>
                                <span>{{ $thread['posts'] }} {{ \Illuminate\Support\Str::plural('post', $thread['posts']) }} · {{ $thread['likes'] }} likes</span>
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Match discussion</p>
                    <span class="stadium-card-count" data-stadium-post-count>{{ number_format($stats['posts']) }} posts</span>
                </div>

                <div class="stadium-posts" data-stadium-posts>
                    @forelse ($stadium['posts'] as $post)
                        @include('predictions.partials.stadium-post', [
                            'post' => $post,
                            'liked' => in_array($post->id, $stadium['liked_ids'], true),
                            'canModerate' => $user !== null && ($user->id === $post->user_id || $user->isAdmin()),
                            'isReply' => false,
                        ])
                    @empty
                        <p class="stadium-empty">No posts yet. Start the conversation.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <aside class="stadium-side">
            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Community predictions</p>
                    <span class="stadium-card-count">{{ collect($community)->sum('total') }} picks</span>
                </div>
                @include('predictions.partials.stadium-community', [
                    'community' => $community,
                    'fixture' => $fixture,
                ])
            </div>

            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Market discussions</p>
                    <span class="stadium-card-count">{{ count($marketThreads) }} markets</span>
                </div>
                <div class="stadium-market-list">
                    @forelse ($marketThreads as $thread)
                        <a class="stadium-market-row" href="#stadium" data-market-filter="{{ $thread['market_id'] }}">
                            <span>{{ $thread['name'] }}</span>
                            <b>{{ $thread['posts'] }}</b>
                        </a>
                    @empty
                        <p class="stadium-empty">Market threads open with the first post.</p>
                    @endforelse
                </div>
            </div>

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

            <div class="stadium-card">
                <div class="stadium-card-head">
                    <p class="stadium-card-title">Polls</p>
                    @auth
                        <button type="button" class="stadium-link" data-poll-toggle>New poll</button>
                    @endauth
                </div>

                @auth
                    <form class="stadium-poll-form" data-stadium-poll-form data-poll-url="{{ route('stadium.polls.store', $fixture) }}" hidden>
                        <input type="text" name="question" maxlength="140" placeholder="Ask the Stadium…" required>
                        <div class="stadium-poll-fields">
                            <input type="text" name="options[]" maxlength="80" placeholder="Option 1" required>
                            <input type="text" name="options[]" maxlength="80" placeholder="Option 2" required>
                            <input type="text" name="options[]" maxlength="80" placeholder="Option 3 (optional)">
                            <input type="text" name="options[]" maxlength="80" placeholder="Option 4 (optional)">
                        </div>
                        <button type="submit" class="stadium-btn stadium-btn-primary">Create poll</button>
                    </form>
                @endauth

                <div class="stadium-polls" data-stadium-polls>
                    @forelse ($polls as $poll)
                        @include('predictions.partials.stadium-poll', [
                            'poll' => $poll,
                            'fixture' => $fixture,
                        ])
                    @empty
                        <p class="stadium-empty">No polls yet. Ask the first question.</p>
                    @endforelse
                </div>
            </div>
        </aside>
    </div>
</section>
