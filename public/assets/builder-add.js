/**
 * Add-to-builder without leaving the page.
 *
 * The analyzer keeps its parsed code and suggestions in the DOM, so adding a
 * model pick must not swap or reload the document. This posts the form as
 * JSON, updates the slip counter and marks the row in place.
 */
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

function toast(message, tone = 'success') {
  if (typeof window.betlyToast === 'function') {
    window.betlyToast(message, tone);
  }
}

function setBuilderCount(count) {
  document.querySelectorAll('[data-builder-link]').forEach((link) => {
    let badge = link.querySelector('[data-builder-count]');

    if (count > 0) {
      if (!badge) {
        badge = document.createElement('span');
        badge.dataset.builderCount = '';
        badge.className = 'absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-electric-400 px-1 text-[9px] font-bold text-ink-950';
        link.appendChild(badge);
      }

      badge.textContent = String(count);
    } else if (badge) {
      badge.remove();
    }
  });
}

function markAdded(form) {
  const button = form.querySelector('button[type="submit"]');

  if (!button) {
    return;
  }

  button.disabled = true;
  button.classList.add('cursor-default', 'opacity-60');
  button.innerHTML = '<i data-lucide="check" class="h-2.5 w-2.5"></i> Added';

  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  } else if (typeof window.betlyRefreshIcons === 'function') {
    // The bundled icon set is only exposed through betlyRefreshIcons.
    window.betlyRefreshIcons();
  }
}

document.addEventListener('submit', async (event) => {
  const form = event.target;

  if (!(form instanceof HTMLFormElement) || !form.matches('[data-builder-add]')) {
    return;
  }

  // Capture phase: stop the document-wide preloader and AJAX swap handlers.
  event.preventDefault();
  event.stopPropagation();

  const button = form.querySelector('button[type="submit"]');

  if (button) {
    button.disabled = true;
  }

  try {
    const response = await fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const data = await response.json().catch(() => null);

    if (data === null) {
      throw new Error('The server returned an unexpected response.');
    }

    if (response.status === 419) {
      window.location.reload();
      return;
    }

    if (response.ok && data.ok) {
      if (typeof data.count === 'number') {
        setBuilderCount(data.count);
      }

      markAdded(form);
      toast(data.message || 'Added to your slip.', data.already ? 'info' : 'success');

      return;
    }

    toast(data.message || 'That pick could not be added.', data.upgrade ? 'warning' : 'error');

    if (button) {
      button.disabled = false;
    }
  } catch (error) {
    toast(error.message || 'That pick could not be added.', 'error');

    if (button) {
      button.disabled = false;
    }
  }
}, true);

// Keep the counter in sync when the page is restored from bfcache.
window.addEventListener('pageshow', (event) => {
  if (!event.persisted) {
    return;
  }

  const badges = document.querySelectorAll('[data-builder-count]');

  if (!badges.length) {
    return;
  }

  setBuilderCount(Number(badges[0].textContent || 0));
});
