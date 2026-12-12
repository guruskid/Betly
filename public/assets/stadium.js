/**
 * The Stadium: crowd picks, one debate thread, likes and live reactions.
 *
 * Server-rendered first; these handlers only replace the fragments each
 * action returns, so nothing needs a page reload.
 */
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function send(url, method = 'POST', body = null) {
  const response = await fetch(url, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': csrf,
    },
    body: body === null ? undefined : JSON.stringify(body),
    credentials: 'same-origin',
  });

  if (response.status === 419) {
    window.location.reload();
    return null;
  }

  const data = await response.json().catch(() => null);

  if (!response.ok) {
    const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new Error(firstError || data?.message || 'That action could not be completed.');
  }

  return data ?? {};
}

function replaceFragment(element, html) {
  if (!element || typeof html !== 'string') {
    return null;
  }

  const template = document.createElement('template');
  template.innerHTML = html.trim();
  const replacement = template.content.firstElementChild;

  if (!replacement) {
    return null;
  }

  element.replaceWith(replacement);
  return replacement;
}

function setPostCount(text) {
  document.querySelectorAll('[data-stadium-post-count]').forEach((node) => {
    node.textContent = text;
  });
}

document.addEventListener('click', async (event) => {
  const toggle = event.target.closest('[data-reply-toggle]');
  if (toggle) {
    const post = toggle.closest('[data-stadium-post]');
    post?.querySelector('.stadium-reply-form')?.classList.toggle('is-open');
    return;
  }

  const like = event.target.closest('[data-like-url]');
  if (like) {
    event.preventDefault();
    try {
      const data = await send(like.dataset.likeUrl);
      like.dataset.liked = data.liked ? 'true' : 'false';
      const counter = like.querySelector('[data-like-count]');
      if (counter) counter.textContent = data.likes;
      like.firstElementChild.textContent = data.liked ? '♥' : '♡';
    } catch (error) {
      window.alert(error.message);
    }
    return;
  }

  const remove = event.target.closest('[data-delete-url]');
  if (remove) {
    event.preventDefault();
    if (!window.confirm('Remove this post from the Stadium?')) return;
    try {
      await send(remove.dataset.deleteUrl, 'DELETE');
      remove.closest('[data-stadium-post]')?.remove();
    } catch (error) {
      window.alert(error.message);
    }
    return;
  }

  const reaction = event.target.closest('[data-react-emoji]');
  if (reaction) {
    event.preventDefault();
    try {
      const data = await send(reaction.dataset.reactUrl, 'POST', { emoji: reaction.dataset.reactEmoji });
      replaceFragment(document.querySelector('[data-stadium-reactions]'), data.stream_html);
      const total = document.querySelector('[data-stadium-reaction-total]');
      if (total) total.textContent = data.total;
    } catch (error) {
      window.alert(error.message);
    }
    return;
  }

  const pick = event.target.closest('[data-pick-url]');
  if (pick) {
    event.preventDefault();
    try {
      const data = await send(pick.dataset.pickUrl, 'POST', {
        market_id: Number(pick.dataset.marketId),
        outcome_code: pick.dataset.outcome,
      });
      replaceFragment(document.querySelector('[data-stadium-community]'), data.community_html);
    } catch (error) {
      window.alert(error.message);
    }
    return;
  }
});

document.addEventListener('submit', async (event) => {
  const form = event.target;

  if (form.matches('[data-stadium-post-form], [data-stadium-reply-form]')) {
    event.preventDefault();
    const body = form.querySelector('textarea[name="body"]')?.value.trim() ?? '';

    if (body.length < 2) {
      window.alert('Write at least a couple of characters.');
      return;
    }

    const payload = { body };
    const parent = form.querySelector('input[name="parent_id"]');
    if (parent?.value) payload.parent_id = Number(parent.value);

    const submit = form.querySelector('button[type="submit"]');
    if (submit) submit.disabled = true;

    try {
      const data = await send(form.dataset.postUrl, 'POST', payload);

      if (payload.parent_id) {
        const container = form.closest('[data-stadium-post]')?.querySelector('[data-stadium-replies]');
        if (container && data.post_html) container.insertAdjacentHTML('beforeend', data.post_html);
        form.reset();
        form.classList.remove('is-open');
      } else {
        const list = document.querySelector('[data-stadium-posts]');
        list?.querySelector('.stadium-empty')?.remove();
        if (list && data.post_html) list.insertAdjacentHTML('beforeend', data.post_html);
        form.reset();
        if (typeof data.count === 'number') {
          setPostCount(`${data.count} ${data.count === 1 ? 'post' : 'posts'}`);
        }
      }
    } catch (error) {
      window.alert(error.message);
    } finally {
      if (submit) submit.disabled = false;
    }
  }
});
