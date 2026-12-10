// Site-wide UX polish. Owned by the global-UX workstream. Must stay CSP-safe: no inline styles or handlers.
// Per-element values go through element.style.setProperty (allowed by the policy); motion respects reduced motion.
// Window and document listeners are bound once here; per-page elements are looked up again after wire:navigate.

const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
const wideScreen = window.matchMedia('(min-width: 64rem)');

const ui = {header: null, progress: null, backToTop: null};

function refreshElements() {
    ui.header = document.querySelector('[data-site-header]');
    ui.progress = document.querySelector('[data-ux-scroll-progress]');
    ui.backToTop = document.querySelector('[data-ux-back-to-top]');
}

// ---------------------------------------------------------------------------------------------------------------
// Reading progress line and back-to-top button: one passive scroll listener, at most one update per frame.
// ---------------------------------------------------------------------------------------------------------------
let scrollFrame = 0;

function updateScroll() {
    scrollFrame = 0;
    const {progress, backToTop, header} = ui;
    if (!progress && !backToTop) {
        return;
    }

    const y = window.scrollY;
    const room = document.documentElement.scrollHeight - window.innerHeight;
    const ratio = room > 0 ? Math.min(1, Math.max(0, y / room)) : 0;
    const value = ratio.toFixed(4);

    if (progress) {
        progress.style.setProperty('--ux-progress', value);
        progress.toggleAttribute('data-active', y > 8 && room > 240);
        // On wide screens the header sticks, so the line sits right under it.
        const offset = wideScreen.matches && header ? Math.max(0, Math.round(header.getBoundingClientRect().bottom)) : 0;
        progress.style.setProperty('--ux-bar-y', `${offset}px`);
    }

    if (backToTop) {
        backToTop.style.setProperty('--ux-progress', value);
        const show = y > Math.max(640, window.innerHeight * 0.9);
        if (!show && backToTop.hasAttribute('data-visible') && backToTop.contains(document.activeElement)) {
            backToTop.blur();
        }
        backToTop.toggleAttribute('data-visible', show);
    }
}

function requestScrollUpdate() {
    if (!scrollFrame) {
        scrollFrame = window.requestAnimationFrame(updateScroll);
    }
}

window.addEventListener('scroll', requestScrollUpdate, {passive: true});
window.addEventListener('resize', requestScrollUpdate, {passive: true});

document.addEventListener('click', (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-ux-back-to-top]') : null;
    if (!button) {
        return;
    }

    window.scrollTo({top: 0, behavior: reducedMotion.matches ? 'auto' : 'smooth'});
    // Keyboard users continue from the top of the page rather than from a button that is about to hide.
    if (event.detail === 0) {
        document.querySelector('.storefront-logo')?.focus({preventScroll: true});
    }
});

// ---------------------------------------------------------------------------------------------------------------
// Sticky header offset for in-page anchors, and smooth scrolling for the jump itself.
// ---------------------------------------------------------------------------------------------------------------
let headerObserver = null;

function applyHeaderOffset() {
    const root = document.documentElement;
    if (wideScreen.matches && ui.header) {
        root.style.setProperty('scroll-padding-top', `${Math.round(ui.header.offsetHeight)}px`);
    } else {
        root.style.removeProperty('scroll-padding-top');
    }
}

function watchHeader() {
    headerObserver?.disconnect();
    if (ui.header && 'ResizeObserver' in window) {
        headerObserver = new ResizeObserver(() => {
            applyHeaderOffset();
            requestScrollUpdate();
        });
        headerObserver.observe(ui.header);
    }
    applyHeaderOffset();
}

wideScreen.addEventListener('change', () => {
    applyHeaderOffset();
    requestScrollUpdate();
});

let smoothTimer = 0;

function smoothNextJump() {
    if (reducedMotion.matches) {
        return;
    }
    const root = document.documentElement;
    root.setAttribute('data-ux-smooth-scroll', '');
    window.clearTimeout(smoothTimer);
    const stop = () => {
        window.clearTimeout(smoothTimer);
        root.removeAttribute('data-ux-smooth-scroll');
        window.removeEventListener('scrollend', stop);
    };
    window.addEventListener('scrollend', stop, {once: true});
    smoothTimer = window.setTimeout(stop, 1600);
}

// ---------------------------------------------------------------------------------------------------------------
// Page loading line: shown during full page loads started from a link or form, and during wire:navigate.
// ---------------------------------------------------------------------------------------------------------------
const loader = {el: null, value: 0, showTimer: 0, trickleTimer: 0, safetyTimer: 0, hideTimer: 0, active: false};

function loaderElement() {
    if (!loader.el || !loader.el.isConnected) {
        loader.el = document.createElement('div');
        loader.el.className = 'ux-page-loader';
        loader.el.setAttribute('aria-hidden', 'true');
        loader.el.append(document.createElement('span'));
        document.body.append(loader.el);
    }
    return loader.el;
}

function setLoad(value) {
    loader.value = value;
    loader.el?.style.setProperty('--ux-load', value.toFixed(3));
}

function clearLoaderTimers() {
    window.clearTimeout(loader.showTimer);
    window.clearInterval(loader.trickleTimer);
    window.clearTimeout(loader.safetyTimer);
    window.clearTimeout(loader.hideTimer);
}

function startLoading() {
    clearLoaderTimers();
    loader.active = true;
    // Fast (cached) loads finish before the line ever shows.
    loader.showTimer = window.setTimeout(() => {
        const el = loaderElement();
        setLoad(0);
        el.setAttribute('data-loading', '');
        // Commit the empty line first so the first step animates (frames can be paused while a page is loading).
        void el.offsetWidth;
        setLoad(0.25);
        loader.trickleTimer = window.setInterval(() => setLoad(loader.value + (0.9 - loader.value) * 0.12), 350);
    }, 140);
    // If nothing replaces the page (a download, a cancelled load), tidy up.
    loader.safetyTimer = window.setTimeout(finishLoading, 12000);
}

function finishLoading() {
    if (!loader.active) {
        return;
    }
    loader.active = false;
    clearLoaderTimers();
    const el = loader.el;
    if (!el || !el.hasAttribute('data-loading')) {
        return;
    }
    setLoad(1);
    loader.hideTimer = window.setTimeout(() => {
        el.removeAttribute('data-loading');
        loader.hideTimer = window.setTimeout(() => setLoad(0), 450);
    }, 260);
}

function resetLoading() {
    loader.active = false;
    clearLoaderTimers();
    loader.el?.removeAttribute('data-loading');
    setLoad(0);
}

function isPlainClick(event) {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
}

document.addEventListener('click', (event) => {
    if (!isPlainClick(event) || !(event.target instanceof Element)) {
        return;
    }
    const link = event.target.closest('a[href]');
    if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download')) {
        return;
    }

    let url;
    try {
        url = new URL(link.href, window.location.href);
    } catch {
        return;
    }
    if (url.origin !== window.location.origin) {
        return;
    }

    // A link to a section of this same page: scroll there smoothly (the browser keeps its own focus and history).
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
        if (url.hash.length > 1 && !link.matches('[data-quote-trigger], [role="tab"], [aria-controls], [data-no-smooth]')) {
            smoothNextJump();
        }
        return;
    }

    // Other handlers (the quotation dialog, wire:navigate) may take the click over; check once they have run.
    window.setTimeout(() => {
        if (!event.defaultPrevented) {
            startLoading();
        }
    }, 0);
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.target === '_blank' || form.matches('[data-wishlist-form]')) {
        return;
    }
    window.setTimeout(() => {
        if (!event.defaultPrevented) {
            startLoading();
        }
    }, 0);
});

document.addEventListener('livewire:navigate', startLoading);
document.addEventListener('livewire:navigated', finishLoading);
// Coming back through the history cache shows the page as it was left: clear the line.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        resetLoading();
    }
});

// ---------------------------------------------------------------------------------------------------------------
// Mobile tab bar: a pill slides to the current tab, and to a tab as soon as it is tapped.
// ---------------------------------------------------------------------------------------------------------------
let tabObserver = null;

function placeTabIndicator(nav, link) {
    const indicator = nav.querySelector('.ux-tab-indicator');
    if (!indicator) {
        return;
    }
    // The bar is hidden from small tablets up (display: none), and then there is nothing to place.
    if (!link || link.offsetWidth === 0) {
        indicator.removeAttribute('data-visible');
        return;
    }
    const x = link.offsetLeft + link.offsetWidth / 2 - indicator.offsetWidth / 2;
    indicator.style.setProperty('--ux-tab-x', `${Math.round(x)}px`);
    indicator.setAttribute('data-visible', '');
}

function initTabBar() {
    tabObserver?.disconnect();
    const nav = document.querySelector('.storefront-mobile-nav');
    if (!nav) {
        return;
    }

    let indicator = nav.querySelector('.ux-tab-indicator');
    if (!indicator) {
        indicator = document.createElement('span');
        indicator.className = 'ux-tab-indicator';
        indicator.setAttribute('aria-hidden', 'true');
        nav.prepend(indicator);
    }
    indicator.removeAttribute('data-ready');
    nav.querySelectorAll('[data-ux-pending]').forEach((link) => link.removeAttribute('data-ux-pending'));

    const current = () => nav.querySelector('a[aria-current="page"]');
    placeTabIndicator(nav, current());
    // Only animate once it is in place, so a fresh page does not slide in from the left.
    window.requestAnimationFrame(() => window.requestAnimationFrame(() => indicator.setAttribute('data-ready', '')));

    if ('ResizeObserver' in window) {
        tabObserver = new ResizeObserver(() => placeTabIndicator(nav, nav.querySelector('[data-ux-pending]') ?? current()));
        tabObserver.observe(nav);
    }

    if (!nav.hasAttribute('data-ux-tabs')) {
        nav.setAttribute('data-ux-tabs', '');
        nav.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!link || !isPlainClick(event) || link.matches('[data-quote-trigger]')) {
                return;
            }
            nav.querySelectorAll('[data-ux-pending]').forEach((other) => other.removeAttribute('data-ux-pending'));
            link.setAttribute('data-ux-pending', '');
            placeTabIndicator(nav, link);
        });
    }
}

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        initTabBar();
    }
});

// ---------------------------------------------------------------------------------------------------------------
// Magnetic hover on the main call to action (mouse and trackpad only, never with reduced motion).
// ---------------------------------------------------------------------------------------------------------------
const magnetBound = new WeakSet();

function initMagnets() {
    document.querySelectorAll('.storefront-cta, [data-magnetic]').forEach((el) => {
        if (magnetBound.has(el)) {
            return;
        }
        magnetBound.add(el);

        let rect = null;
        let frame = 0;
        let point = null;

        const apply = () => {
            frame = 0;
            if (!rect || !point) {
                return;
            }
            const dx = (point.x - (rect.left + rect.width / 2)) / (rect.width / 2);
            const dy = (point.y - (rect.top + rect.height / 2)) / (rect.height / 2);
            el.style.setProperty('--ux-mx', `${(Math.max(-1, Math.min(1, dx)) * 6).toFixed(2)}px`);
            el.style.setProperty('--ux-my', `${(Math.max(-1, Math.min(1, dy)) * 4).toFixed(2)}px`);
        };

        el.addEventListener('pointerenter', (event) => {
            if (event.pointerType === 'mouse' && finePointer.matches && !reducedMotion.matches) {
                rect = el.getBoundingClientRect();
            }
        });
        el.addEventListener('pointermove', (event) => {
            if (!rect) {
                return;
            }
            point = {x: event.clientX, y: event.clientY};
            if (!frame) {
                frame = window.requestAnimationFrame(apply);
            }
        });
        el.addEventListener('pointerleave', () => {
            rect = null;
            point = null;
            window.cancelAnimationFrame(frame);
            frame = 0;
            el.style.removeProperty('--ux-mx');
            el.style.removeProperty('--ux-my');
        });
    });
}

// ---------------------------------------------------------------------------------------------------------------
// Sections rise in as they scroll into view: only top-level sections below the fold that have no reveal of their
// own, so nothing already on screen (or the largest paint) is ever hidden.
// ---------------------------------------------------------------------------------------------------------------
let revealObserver = null;

function initSectionReveal() {
    const main = document.getElementById('main');
    if (!main || reducedMotion.matches || !('IntersectionObserver' in window)) {
        return;
    }

    const fold = window.innerHeight;
    const sections = [...main.querySelectorAll('section')].filter((section) =>
        !section.classList.contains('ux-reveal')
        && !section.parentElement?.closest('section')
        && !section.matches('[data-reveal], [data-ux-no-reveal], .storefront-reveal')
        && !section.querySelector('[data-reveal], .storefront-reveal, [data-ux-no-reveal]')
        && section.getBoundingClientRect().top > fold,
    );
    if (sections.length === 0) {
        return;
    }

    revealObserver ??= new IntersectionObserver((entries, observer) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.setAttribute('data-ux-in', '');
                observer.unobserve(entry.target);
            }
        });
    }, {rootMargin: '0px 0px -8% 0px', threshold: 0.08});

    sections.forEach((section) => {
        section.classList.add('ux-reveal');
        revealObserver.observe(section);
    });
}

// A jump to a section (a #link, find in page) shows hidden sections at once.
window.addEventListener('hashchange', () => {
    const target = window.location.hash.length > 1 ? document.getElementById(decodeURIComponent(window.location.hash.slice(1))) : null;
    target?.closest('.ux-reveal')?.setAttribute('data-ux-in', '');
});

// ---------------------------------------------------------------------------------------------------------------
// Start, and start again after every wire:navigate page swap.
// ---------------------------------------------------------------------------------------------------------------
function init() {
    refreshElements();
    watchHeader();
    initTabBar();
    initMagnets();
    initSectionReveal();
    requestScrollUpdate();
}

document.addEventListener('livewire:navigated', init);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, {once: true});
} else {
    init();
}
