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

function refreshIcons() {
  if (window.lucide && typeof window.lucide.createIcons === 'function') {
    window.lucide.createIcons();
  } else if (typeof window.betlyRefreshIcons === 'function') {
    // The bundled icon set is only exposed through betlyRefreshIcons.
    window.betlyRefreshIcons();
  }
}

function markAdded(form) {
  const button = form.querySelector('button[type="submit"]');

  if (!button) {
    return;
  }

  const iconOnly = button.textContent.trim() === '';
  const existingIcon = button.querySelector('[data-lucide], svg');
  const iconClass = existingIcon?.getAttribute('class') || 'h-3 w-3';

  button.disabled = true;
  button.classList.add('cursor-default', 'opacity-60');

  if (iconOnly) {
    // Icon-only actions (for example the + buttons in the match list) must
    // keep their square footprint; writing the word "Added" into them burst
    // out of the card and off the sidebar.
    button.innerHTML = `<i data-lucide="check" class="${iconClass}"></i>`;
    button.setAttribute('title', 'Added to your slip');
    button.setAttribute('aria-label', 'Added to your slip');
  } else {
    button.innerHTML = `<i data-lucide="check" class="${iconClass}"></i> Added`;
  }

  refreshIcons();
}

/**
 * Pull the freshly rendered slip and only swap the pieces that changed.
 *
 * Replacing the whole prediction desk made the dashboard look like it had
 * reloaded: the match list and selected-match panel jumped back to the top
 * after every add. Swap the slip, affected fixture rows and action areas
 * instead so the user keeps their place while building a multi-match slip.
 */
async function refreshBuilderPanel() {
  const hasSyncedMarkup = document.querySelector('[data-builder-sync]');

  if (!document.querySelector('#bet-slip') && !hasSyncedMarkup) {
    return;
  }

  try {
    const response = await fetch(window.location.href, {
      credentials: 'same-origin',
      headers: { Accept: 'text/html,application/xhtml+xml' },
    });

    if (!response.ok) {
      return;
    }

    const doc = new DOMParser().parseFromString(
      await response.text(),
      'text/html',
    );

    const currentSlip = document.getElementById('bet-slip');
    const freshSlip = doc.getElementById('bet-slip');

    if (currentSlip && freshSlip) {
      const slipScroll = currentSlip.querySelector('.overflow-y-auto');
      const slipScrollTop = slipScroll ? slipScroll.scrollTop : 0;

      currentSlip.replaceWith(document.importNode(freshSlip, true));

      const refreshedScroll = document.querySelector('#bet-slip .overflow-y-auto');

      if (refreshedScroll) {
        refreshedScroll.scrollTop = slipScrollTop;
      }
    }

    const freshBySyncKey = new Map();

    doc.querySelectorAll('[data-builder-sync]').forEach((element) => {
      freshBySyncKey.set(element.getAttribute('data-builder-sync'), element);
    });

    document.querySelectorAll('[data-builder-sync]').forEach((element) => {
      const freshElement = freshBySyncKey.get(element.getAttribute('data-builder-sync'));

      if (freshElement) {
        element.replaceWith(document.importNode(freshElement, true));
      }
    });

    refreshIcons();

    if (typeof window.initCharts === 'function') {
      window.initCharts();
    }

    if (window.Alpine && typeof window.Alpine.initTree === 'function') {
      try {
        window.Alpine.initTree(document.querySelector('.prediction-desk') || document.body);
      } catch (error) {
        console.warn('Alpine could not reinitialise the refreshed slip', error);
      }
    }
  } catch (_) {
    // The pick was added on the server; the next navigation will show it.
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
      await refreshBuilderPanel();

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
