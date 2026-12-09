/**
 * Betly AJAX interactions.
 *
 * Opt-in only:
 *   - forms with data-ajax="true"  (analyzer, search/filters, builder actions)
 *   - links with data-ajax="true"  (home match list)
 *
 * Everything else navigates normally, so the page preloader still shows when
 * moving between pages.
 */
(() => {
    let controller = null;
    let lastUrl = window.location.pathname + window.location.search;

    const progressBar = () => document.getElementById('betly-route-progress');

    function progressStart() {
        const bar = progressBar();

        if (!bar) {
            return;
        }

        bar.style.transition = 'none';
        bar.style.opacity = '1';
        bar.style.width = '8%';

        requestAnimationFrame(() => {
            bar.style.transition = 'width 1.4s cubic-bezier(0.2, 0.7, 0.2, 1), opacity 250ms ease';
            bar.style.width = '82%';
        });
    }

    function progressEnd() {
        const bar = progressBar();

        if (!bar) {
            return;
        }

        bar.style.transition = 'width 180ms ease, opacity 300ms ease 160ms';
        bar.style.width = '100%';
        bar.style.opacity = '0';

        setTimeout(() => {
            bar.style.transition = 'none';
            bar.style.width = '0';
        }, 500);
    }

    function isSameOrigin(url) {
        try {
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch {
            return false;
        }
    }

    function formUrl(form, data) {
        const url = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        url.search = '';

        for (const [key, value] of data.entries()) {
            if (typeof value === 'string' && value.trim() === '') {
                continue;
            }

            url.searchParams.append(key, value);
        }

        return url;
    }

    function applyDocument(doc) {
        if (!doc.querySelector('main')) {
            return false;
        }

        // Replace everything inside <body>: the shell changes with auth state,
        // so swapping only <main> would leave a stale header behind.
        [...document.body.attributes].forEach((attribute) => document.body.removeAttribute(attribute.name));
        [...doc.body.attributes].forEach((attribute) => document.body.setAttribute(attribute.name, attribute.value));
        document.body.innerHTML = doc.body.innerHTML;

        const preloader = document.getElementById('betly-preloader');

        if (preloader) {
            preloader.style.display = 'none';
        }

        if (doc.title) {
            document.title = doc.title;
        }

        const description = doc.querySelector('meta[name="description"]');
        const currentDescription = document.querySelector('meta[name="description"]');

        if (description && currentDescription) {
            currentDescription.setAttribute('content', description.getAttribute('content') || '');
        }

        return true;
    }

    function refresh() {
        if (typeof window.betlyRefreshIcons === 'function') {
            window.betlyRefreshIcons();
        }

        if (typeof window.initCharts === 'function') {
            window.initCharts();
        }

        if (window.Alpine && typeof window.Alpine.initTree === 'function') {
            try {
                window.Alpine.initTree(document.body);
            } catch (error) {
                console.warn('Alpine could not initialise the swapped content', error);
            }
        }
    }

    /**
     * Fetch a URL and swap the page in place.
     *
     * @returns {Promise<{url: string}|null>} null when the browser should load it.
     */
    async function swap(url, options = {}) {
        if (!isSameOrigin(url)) {
            return null;
        }

        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        progressStart();

        try {
            const response = await fetch(url, {
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { Accept: 'text/html,application/xhtml+xml' },
                redirect: 'follow',
            });

            const contentType = response.headers.get('content-type') || '';
            const target = new URL(response.url || url);

            if (!response.ok || !contentType.includes('text/html') || !isSameOrigin(target)) {
                return { url: target.href, failed: true };
            }

            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');

            if (!applyDocument(doc)) {
                return { url: target.href, failed: true };
            }

            if (options.push) {
                history.replaceState({ ...history.state, scrollY: window.scrollY }, '', window.location.href);
                history.pushState({ scrollY: 0 }, '', target.href);
            } else {
                history.replaceState(history.state, '', target.href);
            }

            lastUrl = target.pathname + target.search;
            refresh();

            if (typeof options.afterSwap === 'function') {
                options.afterSwap();
            }

            return { url: target.href };
        } catch (error) {
            if (error.name === 'AbortError') {
                return { url, aborted: true };
            }

            return { url, failed: true };
        } finally {
            progressEnd();
        }
    }

    function wantsAjax(element) {
        const value = element.getAttribute('data-ajax');

        return value !== null && value !== 'false';
    }

    function shouldHandleLink(anchor) {
        if (!anchor || !anchor.getAttribute('href') || !wantsAjax(anchor)) {
            return false;
        }

        if (anchor.target && anchor.target !== '_self' || anchor.hasAttribute('download')) {
            return false;
        }

        const href = anchor.getAttribute('href');

        if (!href || href.startsWith('#') || /^(mailto|tel|javascript):/i.test(href)) {
            return false;
        }

        const url = new URL(anchor.href, window.location.href);

        if (!isSameOrigin(url)) {
            return false;
        }

        // Same page + hash only: let the browser scroll.
        return !(url.pathname === window.location.pathname && url.search === window.location.search && url.hash);
    }

    async function submit(form) {
        const method = (form.getAttribute('method') || 'get').toUpperCase();
        const action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
        const data = new FormData(form);
        const url = method === 'GET' ? formUrl(form, data) : action;
        const submitter = form.querySelector('button[type="submit"], [type="submit"]');

        if (!isSameOrigin(action)) {
            return;
        }

        if (submitter && typeof window.setButtonLoading === 'function') {
            window.setButtonLoading(submitter);
        }

        // Swapping replaces the DOM, so remember where we were for panel updates.
        const scrollY = window.scrollY;
        let result = null;

        if (controller) {
            controller.abort();
        }

        controller = new AbortController();
        progressStart();

        try {
            const response = await fetch(url.href, {
                method,
                body: method === 'GET' ? undefined : data,
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { Accept: 'text/html,application/xhtml+xml' },
                redirect: 'follow',
            });

            const contentType = response.headers.get('content-type') || '';
            const target = new URL(response.url || url.href);

            if (!response.ok || !contentType.includes('text/html') || !isSameOrigin(target)) {
                result = { url: target.href, failed: true };
            } else {
                const doc = new DOMParser().parseFromString(await response.text(), 'text/html');

                if (!applyDocument(doc)) {
                    result = { url: target.href, failed: true };
                } else {
                    const sameUrl = target.pathname === window.location.pathname && target.search === window.location.search;

                    if (sameUrl) {
                        history.replaceState(history.state, '', target.href);
                    } else {
                        history.pushState(history.state, '', target.href);
                    }

                    lastUrl = target.pathname + target.search;
                    refresh();
                    window.scrollTo({ top: sameUrl ? scrollY : 0, behavior: 'instant' });

                    result = { url: target.href };
                }
            }
        } catch (error) {
            result = { url: url.href, failed: error.name !== 'AbortError' };
        } finally {
            progressEnd();

            if (submitter) {
                submitter.disabled = false;
                delete submitter.dataset.betlyLoading;

                if (submitter.dataset.originalHtml) {
                    submitter.innerHTML = submitter.dataset.originalHtml;
                }
            }
        }

        if (result && result.failed) {
            // Reload the current page rather than GET the action URL (which is
            // POST-only and would answer 405).
            window.location.reload();
        }
    }

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const anchor = event.target.closest ? event.target.closest('a[href]') : null;

        if (!shouldHandleLink(anchor)) {
            return;
        }

        event.preventDefault();

        const scrollY = window.scrollY;
        const keepScroll = anchor.getAttribute('data-ajax-scroll') !== 'top';

        swap(anchor.href, {
            push: true,
            afterSwap: () => {
                window.scrollTo({ top: keepScroll ? scrollY : 0, behavior: 'instant' });

                // Keep the active item visible in filtered lists (home match list).
                document.querySelector('[data-current="1"]')?.scrollIntoView({ block: 'nearest' });
            },
        }).then((result) => {
            if (result && result.failed) {
                window.location.assign(result.url);
            }
        });
    }, true);

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !wantsAjax(form)) {
            return;
        }

        event.preventDefault();
        submit(form);
    }, true);

    window.addEventListener('popstate', () => {
        const target = window.location.pathname + window.location.search;

        if (target === lastUrl) {
            return;
        }

        const restore = history.state && typeof history.state.scrollY === 'number' ? history.state.scrollY : 0;

        swap(window.location.href, {
            push: false,
            afterSwap: () => window.scrollTo({ top: restore, behavior: 'instant' }),
        }).then((result) => {
            if (result && result.failed) {
                window.location.reload();
            }
        });
    });
})();
