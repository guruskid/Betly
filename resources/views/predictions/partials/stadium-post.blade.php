@php
    $author = $post->user;
    $initial = $author?->initials() ?: '?';
    $likeUrl = route('stadium.posts.like', $post);
    $deleteUrl = route('stadium.posts.destroy', $post);
@endphp

<article class="stadium-post {{ $isReply ? 'stadium-post-reply' : '' }}" data-stadium-post="{{ $post->id }}">
    <div class="stadium-post-head">
        <span class="stadium-avatar">{{ $initial }}</span>
        <div class="stadium-post-meta">
            <p class="stadium-post-author">{{ $author?->name ?? 'Removed member' }}</p>
            <p class="stadium-post-time">
                {{ $post->created_at->diffForHumans() }}
                @if ($post->market)
                    · <span class="stadium-market-chip">{{ $post->market->name }}</span>
                @endif
            </p>
        </div>
    </div>

    <p class="stadium-post-body">{{ $post->body }}</p>

    <div class="stadium-post-foot">
        <button
            type="button"
            class="stadium-like"
            data-like-url="{{ $likeUrl }}"
            data-liked="{{ $liked ? 'true' : 'false' }}"
            aria-label="Like this post"
        >
            <span aria-hidden="true">♡</span>
            <span data-like-count>{{ (int) $post->likes_count }}</span>
        </button>

        @unless ($isReply)
            <button type="button" class="stadium-link" data-reply-toggle>Reply</button>
            <span class="stadium-link-muted">{{ (int) $post->replies_count }} {{ \Illuminate\Support\Str::plural('reply', (int) $post->replies_count) }}</span>
        @endunless

        @if ($canModerate)
            <button
                type="button"
                class="stadium-link stadium-link-danger"
                data-delete-url="{{ $deleteUrl }}"
            >Delete</button>
        @endif
    </div>

    @unless ($isReply)
        <div class="stadium-replies" data-stadium-replies>
            @foreach ($post->replies as $reply)
                @include('predictions.partials.stadium-post', [
                    'post' => $reply,
                    'liked' => false,
                    'canModerate' => $canModerate,
                    'isReply' => true,
                ])
            @endforeach
        </div>

        @auth
            <form
                class="stadium-reply-form"
                data-stadium-reply-form
                data-post-url="{{ route('stadium.posts.store', $post->fixture_id) }}"
            >
                <input type="hidden" name="parent_id" value="{{ $post->id }}">
                <textarea name="body" maxlength="600" rows="2" placeholder="Reply in the Stadium…" required></textarea>
                <div class="stadium-reply-actions">
                    <button type="submit" class="stadium-btn stadium-btn-primary">Reply</button>
                </div>
            </form>
        @endauth
    @endunless
</article>
