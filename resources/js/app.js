import './ux-global.js';
import './ux-products.js';
import './ux-inquiry.js';

function prepareQuoteForm(container) {
    container.querySelectorAll('[data-quote-destination]').forEach(updateQuoteDestination);
    container.querySelectorAll('[data-quote-turnstile]').forEach(renderQuoteChallenge);
    // Sort menus apply on change, so their submit button is only needed without JavaScript.
    container.querySelectorAll('[data-autosubmit-button]').forEach((button) => {
        button.hidden = true;
    });
}

async function openQuote(trigger, dialog) {
    const content = dialog.querySelector('#storefront-quote-dialog-content');
    const title = dialog.querySelector('#storefront-quote-dialog-title');
    const url = new URL(trigger.href);
    url.searchParams.set('dialog', '1');

    const loading = document.createElement('p');
    loading.className = 'px-5 py-6 text-sm text-slate-600';
    loading.role = 'status';
    loading.textContent = 'Loading quotation form…';
    content.replaceChildren(loading);
    dialog.showModal();
    title.focus();
    dialog.addEventListener('close', () => {
        removeQuoteChallenge(content);
        trigger.focus();
    }, {once: true});

    try {
        const response = await fetch(url, {headers: {Accept: 'text/html'}});
        if (!response.ok) {
            throw new Error('Unable to load quotation form');
        }

        const documentFragment = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fragment = documentFragment.querySelector('[data-quote-fragment]');

        if (!fragment) {
            throw new Error('Quotation form is missing');
        }

        if (dialog.open && content.firstChild === loading) {
            content.replaceChildren(fragment);
            prepareQuoteForm(content);
        }
    } catch {
        if (dialog.open && content.firstChild === loading) {
            window.location.assign(trigger.href);
        }
    }
}

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const dialogTrigger = event.target.closest('[data-dialog-open]');
    if (dialogTrigger) {
        const dialog = document.getElementById(dialogTrigger.dataset.dialogOpen);
        if (dialog instanceof HTMLDialogElement) {
            event.preventDefault();
            dialog.showModal();
            dialog.addEventListener('close', () => dialogTrigger.focus(), {once: true});
        }
        return;
    }

    const close = event.target.closest('[data-dialog-close]');
    if (close) {
        close.closest('dialog')?.close();
        return;
    }

    const trigger = event.target.closest('a[data-quote-trigger]');
    if (!trigger || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const dialog = document.getElementById('storefront-quote-dialog');
    if (dialog instanceof HTMLDialogElement && !dialog.open) {
        event.preventDefault();
        openQuote(trigger, dialog);
    }
});

document.addEventListener('change', (event) => {
    const field = event.target;
    if (field instanceof HTMLSelectElement && field.form?.hasAttribute('data-autosubmit')) {
        field.form.requestSubmit();
        return;
    }

    if (field instanceof HTMLSelectElement && field.matches('[data-quote-destination]')) {
        updateQuoteDestination(field);
    }

    // Choosing another sourcing type in the quote form updates its minimum order.
    if (field instanceof HTMLInputElement && field.type === 'radio' && field.dataset.moq) {
        const fragment = field.closest('[data-quote-fragment]');
        const quantity = fragment?.querySelector('[data-quote-quantity]');
        if (quantity) {
            quantity.min = field.dataset.moq;
            quantity.placeholder = `Minimum ${Number(field.dataset.moq).toLocaleString('en-IN')}`;
        }
        fragment?.querySelector('[data-quote-moq-label]')?.replaceChildren(field.dataset.moqText ?? '');
        fragment?.querySelector('[data-quote-offering-label]')?.replaceChildren(field.dataset.label ?? '');
    }
});

function updateQuoteDestination(destination) {
    const field = destination.form.querySelector('[data-quote-country-field]');
    const input = field.querySelector('input');
    field.hidden = destination.value !== 'international';
    input.disabled = field.hidden;
    input.required = !field.hidden;
}

let quoteChallengeScript;

function loadQuoteChallenge() {
    if (window.turnstile) {
        return Promise.resolve();
    }

    if (!quoteChallengeScript) {
        quoteChallengeScript = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.nonce = document.querySelector('script[nonce]')?.nonce ?? '';
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.async = true;
            script.onload = resolve;
            script.onerror = () => {
                script.remove();
                quoteChallengeScript = null;
                reject(new Error('Verification service unavailable'));
            };
            document.head.append(script);
        });
    }
    return quoteChallengeScript;
}

async function renderQuoteChallenge(container) {
    if (container.dataset.loading || container.dataset.widget) {
        return;
    }
    container.dataset.loading = '1';

    try {
        await loadQuoteChallenge();
        if (container.isConnected) {
            await new Promise((resolve) => window.turnstile.ready(resolve));
            if (container.isConnected) {
                container.replaceChildren();
                container.dataset.widget = window.turnstile.render(container, {
                    sitekey: container.dataset.sitekey,
                    action: 'quotation',
                    'response-field-name': 'challenge',
                });
            }
        }
    } catch {
        container.textContent = 'Could not load verification. Try submitting again to retry.';
    } finally {
        delete container.dataset.loading;
    }
}

function quoteError(form, message) {
    const feedback = form.querySelector('[data-quote-errors]');
    feedback.textContent = message;
    feedback.hidden = false;
    feedback.focus();
}

function removeQuoteChallenge(container) {
    const challenge = container.querySelector('[data-quote-turnstile]');
    if (challenge?.dataset.widget) {
        window.turnstile?.remove(challenge.dataset.widget);
        delete challenge.dataset.widget;
    }
}

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const dialog = form.closest('#storefront-quote-dialog');
    const isResend = form.matches('[data-quote-resend]');
    if (!dialog || (!isResend && !form.matches('[data-quote-submit]'))) {
        return;
    }
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) {
        return;
    }
    button.disabled = true;

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {Accept: 'application/json'},
            body: new FormData(form),
        });
        const result = await response.json();

        if (isResend) {
            form.querySelector('[data-quote-resend-status]').textContent = result.message;
            return;
        }

        if (!response.ok) {
            quoteError(form, Object.values(result.errors ?? {}).flat().join(' ') || result.message || 'Could not submit the request.');
            if (form.elements.code && response.status === 422) {
                form.elements.key.value = crypto.randomUUID();
                form.elements.code.select();
            }
            const challenge = form.querySelector('[data-quote-turnstile]');
            if (challenge?.dataset.widget) {
                window.turnstile.reset(challenge.dataset.widget);
            } else if (challenge) {
                renderQuoteChallenge(challenge);
            }
            return;
        }

        const step = await fetch(result.next, {headers: {Accept: 'text/html'}});
        const fragment = new DOMParser().parseFromString(await step.text(), 'text/html').querySelector('[data-quote-fragment]');
        if (!step.ok || !fragment) {
            const fallback = new URL(result.next, location.origin);
            fallback.searchParams.delete('dialog');
            location.assign(fallback);
            return;
        }

        const content = dialog.querySelector('#storefront-quote-dialog-content');
        removeQuoteChallenge(content);
        content.replaceChildren(fragment);
        fragment.querySelector('[data-quote-step-heading]')?.focus();
    } catch {
        const feedback = form.querySelector('[data-quote-resend-status]');
        if (feedback) {
            feedback.textContent = 'Could not send another code. Try again.';
        } else {
            quoteError(form, 'Could not submit the request. Try again.');
        }
    } finally {
        button.disabled = false;
    }
});

document.addEventListener('livewire:navigated', () => prepareQuoteForm(document));
prepareQuoteForm(document);

// Short confirmations, announced by the polite live region in the layout.
function toast(message) {
    const region = document.getElementById('storefront-toasts');
    if (!region || !message) {
        return;
    }

    const item = document.createElement('p');
    item.className = 'storefront-toast';
    item.textContent = message;
    region.append(item);
    window.setTimeout(() => item.remove(), 4000);
}

// Wishlist hearts save in place. Without JavaScript the form posts and the page reloads.
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-wishlist-form]')) {
        return;
    }

    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (!button || button.getAttribute('aria-busy') === 'true') {
        return;
    }

    button.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: new FormData(form),
        });
        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            const messages = {
                419: 'Your session has expired. Reload the page and try again.',
                429: 'Please wait a moment and try again.',
            };
            toast(messages[response.status] ?? body.message ?? 'Your wishlist could not be updated. Please try again.');
            return;
        }

        // Every heart for this product on the page shows the new state.
        document.querySelectorAll('form[data-wishlist-form]').forEach((other) => {
            if (other.action === form.action) {
                other.querySelector('button[aria-pressed]')?.setAttribute('aria-pressed', body.saved ? 'true' : 'false');
            }
        });
        toast(body.message);
    } catch {
        toast('Your wishlist could not be updated. Check your connection and try again.');
    } finally {
        button.removeAttribute('aria-busy');
    }
});

// The category menu is a <details> element: it also closes on Escape, on a click elsewhere and on navigation.
function closeMegaMenus(except = null) {
    document.querySelectorAll('details[data-mega-menu][open]').forEach((menu) => {
        if (menu !== except) {
            menu.open = false;
        }
    });
}

document.addEventListener('click', (event) => {
    const menu = event.target instanceof Element ? event.target.closest('details[data-mega-menu]') : null;
    // The backdrop is part of the panel itself, so a click on it (not on its content) closes the menu.
    closeMegaMenus(event.target instanceof Element && event.target.classList.contains('storefront-mega-menu-panel') ? null : menu);
});
document.addEventListener('livewire:navigate', () => closeMegaMenus());

// Search suggestions (an ARIA combobox): products, categories and suppliers while typing, within the chosen category.
const suggestions = {request: null, timer: 0};

function suggestionParts(input) {
    return {form: input.closest('[data-site-search]'), list: document.getElementById(input.getAttribute('aria-controls'))};
}

function closeSuggestions(input) {
    const {list} = suggestionParts(input);
    if (list) {
        list.hidden = true;
        list.replaceChildren();
    }
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
}

function suggestionOption(id, item, withImage) {
    const option = document.createElement('div');
    option.id = id;
    option.setAttribute('role', 'option');
    option.setAttribute('aria-selected', 'false');
    option.dataset.href = item.url;

    if (withImage) {
        const image = document.createElement(item.image_url ? 'img' : 'span');
        image.className = 'size-9 shrink-0 rounded-md bg-slate-100 object-cover';
        if (item.image_url) {
            image.src = item.image_url;
            image.alt = '';
            image.width = 36;
            image.height = 36;
        }
        option.append(image);
    }

    const name = document.createElement('span');
    name.className = 'min-w-0 flex-1 truncate';
    name.textContent = item.name;
    option.append(name);

    if (item.is_verified) {
        const badge = document.createElement('span');
        badge.className = 'shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800';
        badge.textContent = 'Verified';
        option.append(badge);
    }

    return option;
}

async function loadSuggestions(input) {
    const {form, list} = suggestionParts(input);
    const term = input.value.trim();
    if (!form || !list || term.length < 2) {
        closeSuggestions(input);
        return;
    }

    suggestions.request?.abort();
    const request = new AbortController();
    suggestions.request = request;
    const url = new URL(form.dataset.suggestUrl, window.location.origin);
    url.searchParams.set('q', term);
    const category = form.querySelector('select[name="category"]');
    if (category?.value) {
        url.searchParams.set('category', category.value);
    }

    let data;
    try {
        const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
        if (!response.ok) {
            return;
        }
        data = (await response.json()).data;
    } catch {
        return;
    }

    if (request.signal.aborted || input.value.trim() !== term || !form.contains(document.activeElement)) {
        return;
    }

    const groups = [['Products', data.products, true], ['Categories', data.categories, false], ['Suppliers', data.suppliers, false]]
        .filter(([, items]) => items.length > 0);
    if (groups.length === 0) {
        closeSuggestions(input);
        return;
    }

    list.replaceChildren(...groups.map(([label, items, withImage], groupIndex) => {
        const group = document.createElement('div');
        group.setAttribute('role', 'group');
        group.setAttribute('aria-labelledby', `site-search-group-${groupIndex}`);
        const heading = document.createElement('div');
        heading.id = `site-search-group-${groupIndex}`;
        heading.className = 'storefront-suggestion-heading';
        heading.setAttribute('role', 'presentation');
        heading.textContent = label;
        group.append(heading, ...items.map((item, index) => suggestionOption(`site-search-option-${groupIndex}-${index}`, item, withImage)));

        return group;
    }));
    input.removeAttribute('aria-activedescendant');
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
}

document.addEventListener('input', (event) => {
    const input = event.target;
    if (input instanceof HTMLInputElement && input.getAttribute('role') === 'combobox' && input.closest('[data-site-search]')) {
        window.clearTimeout(suggestions.timer);
        suggestions.timer = window.setTimeout(() => loadSuggestions(input), 180);
    }
});

document.addEventListener('change', (event) => {
    const category = event.target;
    if (!(category instanceof HTMLSelectElement) || category.name !== 'category' || !category.form?.matches('[data-site-search]')) {
        return;
    }

    const input = category.form.querySelector('input[role="combobox"]');
    if (input) {
        window.clearTimeout(suggestions.timer);
        closeSuggestions(input);
        loadSuggestions(input);
    }
});

document.addEventListener('keydown', (event) => {
    const target = event.target;
    if (event.key === 'Escape' && !(target instanceof HTMLInputElement && target.getAttribute('aria-expanded') === 'true')) {
        const menu = document.querySelector('details[data-mega-menu][open]');
        if (menu) {
            menu.open = false;
            menu.querySelector('summary')?.focus();
        }
        return;
    }

    if (!(target instanceof HTMLInputElement) || target.getAttribute('role') !== 'combobox' || !target.closest('[data-site-search]')) {
        return;
    }

    const {list} = suggestionParts(target);
    const options = list && !list.hidden ? [...list.querySelectorAll('[role="option"]')] : [];
    const current = options.findIndex((option) => option.id === target.getAttribute('aria-activedescendant'));

    if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && options.length > 0) {
        event.preventDefault();
        const next = event.key === 'ArrowDown'
            ? (current + 1) % options.length
            : (current <= 0 ? options.length : current) - 1;
        options.forEach((option, index) => option.setAttribute('aria-selected', index === next ? 'true' : 'false'));
        target.setAttribute('aria-activedescendant', options[next].id);
        options[next].scrollIntoView({block: 'nearest'});
    } else if (event.key === 'Enter' && current >= 0) {
        event.preventDefault();
        window.location.assign(options[current].dataset.href);
    } else if (event.key === 'Escape' && options.length > 0) {
        event.preventDefault();
        closeSuggestions(target);
    }
});

// Choosing a suggestion with the pointer: keep focus in the search box, then follow the suggestion.
document.addEventListener('mousedown', (event) => {
    if (event.target instanceof Element && event.target.closest('.storefront-suggestions')) {
        event.preventDefault();
    }
});
document.addEventListener('click', (event) => {
    const option = event.target instanceof Element ? event.target.closest('.storefront-suggestions [role="option"]') : null;
    if (option?.dataset.href) {
        window.location.assign(option.dataset.href);
    }
});
document.addEventListener('focusout', (event) => {
    const form = event.target instanceof Element ? event.target.closest('[data-site-search]') : null;
    if (!form || form.contains(event.relatedTarget)) {
        return;
    }

    const input = form.querySelector('input[role="combobox"]');
    if (input) {
        closeSuggestions(input);
    }
});

// Keep the selected category on mobile even though the desktop selector is hidden.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-site-search]')) {
        return;
    }

    form.querySelectorAll('input[name="q"], select[name="category"]').forEach((field) => {
        if (field.value.trim() === '') {
            field.disabled = true;
        }
    });
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-site-search] [disabled]').forEach((field) => {
        field.disabled = false;
    });
});

// Supplier videos: the player is only loaded when a play button is pressed, and removed again on close.
document.addEventListener('click', (event) => {
    const play = event.target instanceof Element ? event.target.closest('[data-supplier-video]') : null;
    const dialog = document.getElementById('supplier-video-dialog');
    if (!play || !(dialog instanceof HTMLDialogElement)) {
        return;
    }

    const file = play.dataset.supplierVideoFile ?? '';
    const id = play.dataset.supplierVideo ?? '';
    const frame = dialog.querySelector('iframe');
    const video = dialog.querySelector('video');
    if (!(frame instanceof HTMLIFrameElement) || !(video instanceof HTMLVideoElement)) {
        return;
    }

    // An uploaded clip is played from our own storage; the YouTube id is the fallback.
    const useFile = file !== '';
    if (!useFile && !/^[\w-]{6,20}$/.test(id)) {
        return;
    }

    event.preventDefault();
    const title = play.dataset.videoTitle ?? 'Company video';
    dialog.querySelector('h2').textContent = title;

    if (useFile) {
        frame.hidden = true;
        video.hidden = false;
        video.src = file;
        video.play().catch(() => {});
    } else {
        video.hidden = true;
        frame.hidden = false;
        frame.src = `https://www.youtube-nocookie.com/embed/${id}?rel=0&autoplay=1`;
    }

    dialog.showModal();
    dialog.addEventListener('close', () => {
        frame.removeAttribute('src');
        video.pause();
        video.removeAttribute('src');
        video.load();
        play.focus();
    }, {once: true});
});

// Supplier cards play their video while they are on screen: muted, looping, no controls, and removed again when the
// card scrolls away, so a long list never holds many players. Visitors who prefer reduced motion or a data saver get
// the photo and the play button only.
function cardVideos() {
    const holders = document.querySelectorAll('[data-card-video]:not([data-card-video-ready])');
    if (holders.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.connection?.saveData) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const holder = entry.target;
            const id = holder.dataset.cardVideo;
            const file = holder.dataset.cardVideoFile ?? '';
            if (!entry.isIntersecting || (file === '' && !/^[\w-]{6,20}$/.test(id ?? ''))) {
                holder.replaceChildren();
                return;
            }
            if (holder.firstChild) {
                return;
            }

            // An uploaded clip plays straight from our storage: no third party, and no autoplay restrictions beyond
            // the muted attribute.
            if (file !== '') {
                const video = document.createElement('video');
                video.src = file;
                video.muted = true;
                video.loop = true;
                video.autoplay = true;
                video.playsInline = true;
                video.tabIndex = -1;
                video.setAttribute('aria-hidden', 'true');
                video.className = 'absolute inset-0 h-full w-full object-cover opacity-0 transition-opacity duration-500';
                video.addEventListener('loadeddata', () => video.classList.replace('opacity-0', 'opacity-100'), {once: true});
                holder.append(video);
                video.play().catch(() => {});
                return;
            }

            const frame = document.createElement('iframe');
            frame.src = `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&mute=1&controls=0&loop=1&playlist=${id}&playsinline=1&rel=0&disablekb=1&iv_load_policy=3&modestbranding=1`;
            frame.title = '';
            frame.tabIndex = -1;
            frame.allow = 'autoplay';
            frame.referrerPolicy = 'strict-origin-when-cross-origin';
            // The player is 16:9; sized by the card's height it fills the 16:10 card and the sides are cropped.
            frame.className = 'absolute top-0 left-1/2 aspect-video h-full max-w-none -translate-x-1/2 scale-[1.75] border-0 opacity-0 transition-opacity duration-700';
            // Scaled up so the player's own title bar and logo fall outside the card, and shown a moment after it loads so
            // the photo stays until playback has really started.
            frame.addEventListener('load', () => setTimeout(() => frame.classList.replace('opacity-0', 'opacity-100'), 1400), {once: true});
            holder.append(frame);
        });
    }, {rootMargin: '120px 0px'});

    holders.forEach((holder) => {
        holder.dataset.cardVideoReady = '1';
        observer.observe(holder);
    });
}

document.addEventListener('livewire:navigated', cardVideos);
cardVideos();

function updateShowroomCarousel(track) {
    const carousel = track.closest('[data-showroom-carousel]');
    const previous = carousel?.querySelector('[data-showroom-prev]');
    const next = carousel?.querySelector('[data-showroom-next]');
    if (previous && next) {
        previous.disabled = track.scrollLeft <= 2;
        next.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
    }
}

function updateShowroomCarousels() {
    document.querySelectorAll('[data-showroom-track]').forEach(updateShowroomCarousel);
}

document.addEventListener('click', (event) => {
    const control = event.target instanceof Element ? event.target.closest('[data-showroom-prev], [data-showroom-next]') : null;
    const track = control?.closest('[data-showroom-carousel]')?.querySelector('[data-showroom-track]');
    if (track) {
        track.scrollBy({
            left: (control.hasAttribute('data-showroom-prev') ? -1 : 1) * track.clientWidth * 0.8,
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
        });
    }
});

document.addEventListener('scroll', ({target}) => {
    if (target instanceof HTMLElement && target.matches('[data-showroom-track]')) {
        updateShowroomCarousel(target);
    }
}, {capture: true, passive: true});
window.addEventListener('resize', updateShowroomCarousels);
document.addEventListener('livewire:navigated', updateShowroomCarousels);
updateShowroomCarousels();


// The header shrinks and turns glassy once the page has scrolled a little.
function trackHeaderScroll() {
    const header = document.querySelector('[data-site-header]');
    if (!header) {
        return;
    }
    const update = () => header.toggleAttribute('data-scrolled', window.scrollY > 24);
    window.addEventListener('scroll', update, {passive: true});
    update();
}

document.addEventListener('livewire:navigated', trackHeaderScroll);
trackHeaderScroll();

// The search box types out example searches while it is idle: not while focused, filled in, or with reduced motion.
let placeholderTimer = 0;
function typePlaceholders() {
    window.clearTimeout(placeholderTimer);
    const input = document.getElementById('site-search');
    const form = input?.closest('[data-site-search]');
    if (!input || !form || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    let phrases;
    try {
        phrases = JSON.parse(form.dataset.placeholders ?? '[]');
    } catch {
        return;
    }
    if (!Array.isArray(phrases) || phrases.length === 0) {
        return;
    }

    const original = input.placeholder;
    let phrase = 0;
    let length = 0;
    let erasing = false;

    const step = () => {
        if (document.activeElement === input || input.value !== '' || !document.body.contains(input)) {
            input.placeholder = original;
            placeholderTimer = window.setTimeout(step, 1500);
            return;
        }

        const text = phrases[phrase];
        length += erasing ? -1 : 1;
        input.placeholder = text.slice(0, length) || original;
        let delay = erasing ? 28 : 55;
        if (!erasing && length === text.length) {
            erasing = true;
            delay = 1800;
        } else if (erasing && length === 0) {
            erasing = false;
            phrase = (phrase + 1) % phrases.length;
            delay = 350;
        }
        placeholderTimer = window.setTimeout(step, delay);
    };

    placeholderTimer = window.setTimeout(step, 2200);
}

document.addEventListener('livewire:navigated', typePlaceholders);
typePlaceholders();


// The category picker in the search bar. The plain select stays in the page (and is the form's real field, so
// suggestions and the search itself read its value); this adds a picture panel in front of it, with keyboard support.
function initCategoryScopes() {
    document.querySelectorAll('[data-scope]:not([data-enhanced])').forEach((scope) => {
        const select = scope.querySelector('select');
        const button = scope.querySelector('[data-scope-button]');
        const panel = scope.querySelector('[data-scope-panel]');
        if (!select || !button || !panel) {
            return;
        }

        const options = [...panel.querySelectorAll('[role="option"]')];
        scope.dataset.enhanced = '1';
        button.hidden = false;

        const close = (returnFocus = false) => {
            panel.hidden = true;
            button.setAttribute('aria-expanded', 'false');
            if (returnFocus) {
                button.focus();
            }
        };
        const open = () => {
            panel.hidden = false;
            // The pictures stay unloaded until the panel is first opened, then load straight away.
            panel.querySelectorAll('img[loading="lazy"]').forEach((image) => {
                image.loading = 'eager';
            });
            button.setAttribute('aria-expanded', 'true');
            (options.find((option) => option.getAttribute('aria-selected') === 'true') ?? options[0])?.focus();
        };
        const choose = (option) => {
            select.value = option.dataset.value ?? '';
            options.forEach((other) => other.setAttribute('aria-selected', other === option ? 'true' : 'false'));
            button.querySelector('[data-scope-label]').textContent = option.dataset.label ?? 'All categories';
            button.querySelector('[data-scope-thumb]').replaceChildren(...[...option.querySelector('[data-thumb]').cloneNode(true).childNodes].map((node) => {
                if (node instanceof Element && node.tagName === 'svg') {
                    node.setAttribute('class', 'size-4 text-slate-500');
                }
                return node;
            }));
            select.dispatchEvent(new Event('change', {bubbles: true}));
            close();
            document.getElementById('site-search')?.focus();
        };

        // Show the thumbnail of the current scope on the button.
        const current = options.find((option) => option.getAttribute('aria-selected') === 'true');
        if (current) {
            button.querySelector('[data-scope-thumb]').replaceChildren(...[...current.querySelector('[data-thumb]').cloneNode(true).childNodes]);
        }

        button.addEventListener('click', () => (panel.hidden ? open() : close()));
        button.addEventListener('keydown', (event) => {
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault();
                open();
            }
        });
        options.forEach((option) => option.addEventListener('click', () => choose(option)));
        panel.addEventListener('keydown', (event) => {
            const index = options.indexOf(document.activeElement);
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                options[(index + 1) % options.length].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                options[(index - 1 + options.length) % options.length].focus();
            } else if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                options[event.key === 'Home' ? 0 : options.length - 1].focus();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            } else if (event.key === 'Tab') {
                close();
            }
        });
        document.addEventListener('click', (event) => {
            if (!panel.hidden && event.target instanceof Node && !scope.contains(event.target)) {
                close();
            }
        });
    });
}

document.addEventListener('livewire:navigated', initCategoryScopes);
initCategoryScopes();


// The home banner: plays the showroom video where that is welcome, tilts the floating cards toward the pointer and
// counts the stats up. Skipped for reduced motion; the video is also skipped on small screens and data savers, and it
// pauses while off screen. A visible button lets anyone pause it.
function initHero() {
    const hero = document.querySelector('[data-hero]:not([data-hero-ready])');
    if (!hero) {
        return;
    }
    hero.dataset.heroReady = '1';

    const motionOk = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!motionOk) {
        return;
    }

    const video = hero.querySelector('[data-hero-video]');
    const toggle = hero.querySelector('[data-hero-toggle]');
    if (video && window.innerWidth >= 640 && !navigator.connection?.saveData) {
        let userPaused = false;
        video.src = video.dataset.src;
        video.addEventListener('playing', () => hero.setAttribute('data-playing', ''), {once: true});
        video.play?.().catch(() => {});

        if (toggle) {
            toggle.hidden = false;
            toggle.addEventListener('click', () => {
                userPaused = !video.paused;
                if (userPaused) {
                    video.pause();
                } else {
                    video.play().catch(() => {});
                }
                toggle.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
                toggle.querySelector('[data-hero-toggle-label]').textContent = userPaused ? 'Play video' : 'Pause video';
                toggle.querySelector('[data-icon-pause]').classList.toggle('hidden', userPaused);
                toggle.querySelector('[data-icon-play]').classList.toggle('hidden', !userPaused);
            });
        }

        new IntersectionObserver(([entry]) => {
            if (entry.isIntersecting) {
                if (!userPaused) {
                    video.play().catch(() => {});
                }
            } else {
                video.pause();
            }
        }).observe(hero);
    }

    // Counts up from zero to the real number (the page already contains the final number).
    hero.querySelectorAll('[data-count]').forEach((element) => {
        const target = Number(element.dataset.count);
        const final = element.textContent;
        if (!Number.isFinite(target) || target <= 0) {
            return;
        }
        const start = performance.now();
        const step = (now) => {
            const progress = Math.min(1, (now - start) / 1100);
            element.textContent = progress < 1
                ? Math.round(target * (1 - Math.pow(1 - progress, 3))).toLocaleString('en-IN')
                : final;
            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };
        requestAnimationFrame(step);
    });

    if (window.matchMedia('(pointer: fine)').matches) {
        let frame = 0;
        hero.addEventListener('pointermove', (event) => {
            if (frame) {
                return;
            }
            frame = requestAnimationFrame(() => {
                frame = 0;
                const box = hero.getBoundingClientRect();
                hero.style.setProperty('--hx', (((event.clientX - box.left) / box.width) * 2 - 1).toFixed(3));
                hero.style.setProperty('--hy', (((event.clientY - box.top) / box.height) * 2 - 1).toFixed(3));
            });
        });
        hero.addEventListener('pointerleave', () => {
            hero.style.setProperty('--hx', '0');
            hero.style.setProperty('--hy', '0');
        });
    }
}

document.addEventListener('livewire:navigated', initHero);
initHero();


// Groups marked data-reveal rise in (tile by tile) as they scroll into view. With reduced motion they are just shown.
function initReveal() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.setAttribute('data-in', '');
                observer.unobserve(entry.target);
            }
        });
    }, {threshold: 0.12});

    document.querySelectorAll('[data-reveal]:not([data-reveal-ready])').forEach((group) => {
        group.setAttribute('data-reveal-ready', '');
        observer.observe(group);
    });
}

document.addEventListener('livewire:navigated', initReveal);
initReveal();

// Showroom cards on the home page lean towards the pointer. Mouse and pen only, never for reduced motion, and the
// tilt is reset when the pointer leaves so touch scrolling is untouched.
function initShowroomTilt() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !window.matchMedia('(hover: hover)').matches) {
        return;
    }
    document.querySelectorAll('[data-showroom-tilt]:not([data-tilt-ready])').forEach((card) => {
        card.setAttribute('data-tilt-ready', '');
        let frame = 0;
        card.addEventListener('pointermove', (event) => {
            if (event.pointerType === 'touch') {
                return;
            }
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(() => {
                const box = card.getBoundingClientRect();
                const x = (event.clientX - box.left) / box.width - 0.5;
                const y = (event.clientY - box.top) / box.height - 0.5;
                card.setAttribute('data-tilting', '');
                card.style.setProperty('--mx', `${((x + 0.5) * 100).toFixed(1)}%`);
                card.style.setProperty('--my', `${((y + 0.5) * 100).toFixed(1)}%`);
                card.style.setProperty('--ry', `${(x * 7).toFixed(2)}deg`);
                card.style.setProperty('--rx', `${(-y * 7).toFixed(2)}deg`);
            });
        });
        card.addEventListener('pointerleave', () => {
            cancelAnimationFrame(frame);
            card.removeAttribute('data-tilting');
            card.style.removeProperty('--rx');
            card.style.removeProperty('--mx');
            card.style.removeProperty('--my');
            card.style.removeProperty('--ry');
        });
    });
}

document.addEventListener('livewire:navigated', initShowroomTilt);
initShowroomTilt();
