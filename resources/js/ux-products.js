const motion = window.matchMedia('(prefers-reduced-motion: no-preference)');
const hover = window.matchMedia('(hover: hover) and (pointer: fine)');
const preparedImages = new WeakSet();
const preparedCards = new WeakSet();
const revealedItems = new WeakSet();
const galleryHistory = new WeakMap();

const revealObserver = 'IntersectionObserver' in window
    ? new IntersectionObserver((entries, observer) => {
        for (const {target, isIntersecting} of entries) {
            if (target.isConnected && isIntersecting) {
                revealedItems.add(target);
                if (motion.matches) {
                    target.setAttribute('data-product-revealed', '');
                }
                observer.unobserve(target);
            }
        }
    }, {threshold: 0.15})
    : null;

function prepareCardImages() {
    document.querySelectorAll('[data-product-blur-up]').forEach((image) => {
        if (preparedImages.has(image)) {
            return;
        }
        preparedImages.add(image);

        if (image.complete) {
            image.toggleAttribute('data-product-image-pending', image.naturalWidth === 0);
            return;
        }

        image.setAttribute('data-product-image-pending', '');
        image.addEventListener('load', () => image.removeAttribute('data-product-image-pending'), {once: true});
    });

    document.querySelectorAll('[data-product-card]').forEach((card) => {
        const template = card.querySelector('template[data-product-alternate]');
        if (!template || preparedCards.has(card)) {
            return;
        }
        preparedCards.add(card);

        const loadAlternate = async (event) => {
            if (!hover.matches || event.pointerType === 'touch' || navigator.connection?.saveData) {
                return;
            }

            // Only request the second photo once the pointer reaches this card.
            card.removeEventListener('pointerenter', loadAlternate);
            const image = document.importNode(template.content.firstElementChild, true);
            try {
                await image.decode();
                if (template.isConnected) {
                    template.replaceWith(image);
                }
            } catch {
                // The current photo stays on screen if the alternate cannot load.
            }
        };
        card.addEventListener('pointerenter', loadAlternate);
    });
}

let previousGallery;

function prepareGallery(gallery) {
    let currentPhoto = gallery.querySelector('[data-product-gallery-image]');
    const thumbnails = [...gallery.querySelectorAll('[data-product-gallery-thumb]')];
    if (!currentPhoto || !thumbnails.length || galleryHistory.has(gallery)) {
        return;
    }

    const offeringLinks = gallery.closest('article').querySelectorAll('[data-product-offering]');
    let selection = 0;

    async function selectPhoto(link, push) {
        const request = ++selection;
        const thumbnail = link.querySelector('img');
        if (!link.hasAttribute('aria-current')) {
            const next = new Image();
            next.className = currentPhoto.className;
            next.dataset.productGalleryImage = '';
            next.alt = link.dataset.productGalleryAlt;
            next.decoding = 'async';
            for (const dimension of ['width', 'height']) {
                if (thumbnail.hasAttribute(dimension)) {
                    next.setAttribute(dimension, thumbnail.getAttribute(dimension));
                }
            }
            next.src = thumbnail.src;
            try {
                await next.decode();
            } catch {
                if (request === selection && gallery.isConnected) {
                    if (push) {
                        window.location.assign(link.href);
                    } else {
                        window.location.reload();
                    }
                }
                return;
            }
            if (request !== selection || !gallery.isConnected) {
                return;
            }

            gallery.querySelector('[data-product-gallery-thumb][aria-current]')?.removeAttribute('aria-current');
            link.setAttribute('aria-current', 'true');
            if (motion.matches) {
                next.setAttribute('data-product-gallery-image-changed', '');
            }
            currentPhoto.replaceWith(next);
            currentPhoto = next;
        }

        for (const offering of offeringLinks) {
            const url = new URL(offering.href);
            url.searchParams.set('image', link.dataset.productGalleryThumb);
            offering.href = url;
        }
        if (push && window.location.href !== link.href) {
            window.history.pushState(window.history.state, '', link.href);
        }
    }

    // Public pages also work when the layout does not load Livewire.
    gallery.addEventListener('click', (event) => {
        if (window.Livewire || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = event.target instanceof Element ? event.target.closest('[data-product-gallery-thumb]') : null;
        if (link) {
            event.preventDefault();
            selectPhoto(link, true);
        }
    });

    galleryHistory.set(gallery, () => {
        const index = new URL(window.location.href).searchParams.get('image');
        const link = thumbnails.find((thumbnail) => thumbnail.dataset.productGalleryThumb === index) ?? thumbnails[0];
        selectPhoto(link, false);
    });
}

window.addEventListener('popstate', () => {
    if (!window.Livewire) {
        galleryHistory.get(document.querySelector('[data-product-gallery]'))?.();
    }
});

document.addEventListener('livewire:navigating', () => {
    revealObserver?.disconnect();
    const gallery = document.querySelector('[data-product-gallery]');
    previousGallery = gallery && {
        product: gallery.dataset.productGallery,
        image: gallery.querySelector('[data-product-gallery-image]')?.src,
        focusedThumb: document.activeElement?.matches('[data-product-gallery-thumb]')
            ? document.activeElement.href
            : null,
    };
});

function prepareProducts() {
    prepareCardImages();

    if (motion.matches && revealObserver) {
        document.querySelectorAll('[data-product-grid] > *').forEach((item) => {
            if (!revealedItems.has(item)) {
                revealObserver.observe(item);
            }
        });
    }

    const gallery = document.querySelector('[data-product-gallery]');
    if (gallery) {
        prepareGallery(gallery);
    }
    if (gallery && previousGallery?.product === gallery.dataset.productGallery) {
        const image = gallery.querySelector('[data-product-gallery-image]');
        if (image && image.src !== previousGallery.image && motion.matches) {
            image.setAttribute('data-product-gallery-image-changed', '');
        }
        const current = gallery.querySelector('[data-product-gallery-thumb][aria-current="true"]');
        if (current && current.href === previousGallery.focusedThumb) {
            current.focus({preventScroll: true});
        }
    }
    previousGallery = null;
}

// The existing wishlist submit handler sets aria-pressed after a successful response.
new MutationObserver((records) => {
    for (const {target, oldValue} of records) {
        if (target.matches('[data-product-wishlist]')) {
            const saved = target.getAttribute('aria-pressed') === 'true';
            if (!saved) {
                target.removeAttribute('data-product-wishlist-saved');
            } else if (oldValue === 'false' && motion.matches) {
                target.setAttribute('data-product-wishlist-saved', '');
            }
        }
    }
}).observe(document.documentElement, {
    subtree: true,
    attributes: true,
    attributeFilter: ['aria-pressed'],
    attributeOldValue: true,
});

document.addEventListener('animationend', ({target, animationName}) => {
    if (animationName === 'product-reveal') {
        target.removeAttribute('data-product-revealed');
    } else if (animationName === 'product-gallery-fade') {
        target.removeAttribute('data-product-gallery-image-changed');
    } else if (animationName === 'product-heart-pop') {
        target.closest('[data-product-wishlist]')?.removeAttribute('data-product-wishlist-saved');
    }
});

// Home "Featured products". The sort tabs are plain links (they reload the page without JavaScript); here a single
// underline slides to the chosen tab, the new cards are fetched and swapped in place (old ones fade out, new ones rise
// in one after another), and the row gets arrows, edge fades and a progress line while it can scroll.
const featuredSections = new WeakSet();
let stopFeatured = null;

const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));

function initFeatured() {
    const section = document.querySelector('[data-featured]');
    if (!section || featuredSections.has(section)) {
        return;
    }
    featuredSections.add(section);
    stopFeatured?.();

    const tabs = section.querySelector('[data-featured-tabs]');
    const indicator = section.querySelector('[data-featured-indicator]');
    const track = section.querySelector('[data-featured-track]');
    const controls = section.querySelector('[data-featured-controls]');
    const prev = section.querySelector('[data-featured-prev]');
    const next = section.querySelector('[data-featured-next]');
    const progress = section.querySelector('[data-featured-progress]');
    const progressBar = section.querySelector('[data-featured-progress-bar]');
    const status = section.querySelector('[data-featured-status]');
    const heading = section.querySelector('[data-featured-heading]');
    const pages = new Map();
    let request = 0;
    let frame = 0;

    const currentTab = () => tabs?.querySelector('[data-featured-tab][aria-current="true"]');

    function moveIndicator(link) {
        if (!indicator || !link) {
            return;
        }
        const style = window.getComputedStyle(link);
        const start = parseFloat(style.paddingLeft) || 0;
        const end = parseFloat(style.paddingRight) || 0;
        indicator.style.setProperty('--featured-tab-x', `${link.offsetLeft + start}px`);
        indicator.style.setProperty('--featured-tab-w', `${Math.max(link.offsetWidth - start - end, 0)}`);
        if (link.offsetLeft < tabs.scrollLeft || link.offsetLeft + link.offsetWidth > tabs.scrollLeft + tabs.clientWidth) {
            tabs.scrollTo({left: link.offsetLeft - 16, behavior: motion.matches ? 'smooth' : 'auto'});
        }
    }

    function updateRow() {
        if (!track) {
            return;
        }
        const max = track.scrollWidth - track.clientWidth;
        const overflowing = max > 2;
        const position = Math.abs(track.scrollLeft);
        track.toggleAttribute('data-overflowing', overflowing);
        track.toggleAttribute('data-fade-start', overflowing && position > 2);
        track.toggleAttribute('data-fade-end', overflowing && position < max - 2);
        controls?.toggleAttribute('data-active', overflowing);
        progress?.toggleAttribute('data-active', overflowing);
        if (prev) {
            prev.disabled = !overflowing || position <= 2;
        }
        if (next) {
            next.disabled = !overflowing || position >= max - 2;
        }
        progressBar?.style.setProperty('--featured-progress', overflowing
            ? ((position + track.clientWidth) / track.scrollWidth).toFixed(4)
            : '1');
    }

    function scheduleRow() {
        window.cancelAnimationFrame(frame);
        frame = window.requestAnimationFrame(updateRow);
    }

    function scrollRow(direction) {
        const item = track.querySelector('.featured-item');
        const gap = parseFloat(window.getComputedStyle(track).columnGap) || 0;
        const step = item ? item.offsetWidth + gap : track.clientWidth * 0.8;
        const perView = Math.max(1, Math.floor((track.clientWidth + gap) / step));
        track.scrollBy({left: direction * step * perView, behavior: motion.matches ? 'smooth' : 'auto'});
    }

    function load(href) {
        if (!pages.has(href)) {
            const page = fetch(href, {credentials: 'same-origin', headers: {Accept: 'text/html'}})
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(`HTTP ${response.status}`);
                    }
                    return response.text();
                })
                .then((html) => new DOMParser().parseFromString(html, 'text/html'));
            page.catch(() => pages.delete(href));
            pages.set(href, page);
        }
        return pages.get(href);
    }

    function pageUrl(link) {
        const url = new URL(link.href, window.location.href);
        url.hash = '';
        return url.href;
    }

    async function switchTo(link) {
        const id = ++request;
        const href = pageUrl(link);
        const animate = motion.matches;

        currentTab()?.removeAttribute('aria-current');
        link.setAttribute('aria-current', 'true');
        moveIndicator(link);

        track.removeAttribute('data-entering');
        track.setAttribute('aria-busy', 'true');
        track.style.setProperty('min-height', `${track.offsetHeight}px`);
        if (animate) {
            track.setAttribute('data-leaving', '');
        }

        let page;
        try {
            [page] = await Promise.all([load(href), animate ? wait(260) : null]);
        } catch {
            if (id === request) {
                window.location.assign(link.href);
            }
            return;
        }
        if (id !== request || !track.isConnected) {
            return;
        }

        const fresh = page.querySelector('[data-featured-track]');
        if (!fresh) {
            window.location.assign(link.href);
            return;
        }
        const items = [...fresh.children].map((node) => document.importNode(node, true));
        track.removeAttribute('data-leaving');
        track.replaceChildren(...items);
        track.scrollLeft = 0;
        if (animate) {
            track.setAttribute('data-entering', '');
            // animationend normally clears this; the timer covers a tab that was hidden mid-animation.
            window.setTimeout(() => {
                if (id === request) {
                    track.removeAttribute('data-entering');
                }
            }, 700 + items.length * 75 + 200);
        }
        track.style.removeProperty('min-height');
        track.removeAttribute('aria-busy');

        const freshHeading = page.querySelector('[data-featured-heading]');
        if (heading && freshHeading && heading.textContent !== freshHeading.textContent) {
            heading.textContent = freshHeading.textContent;
        }
        if (status) {
            status.textContent = `${link.textContent.trim()}: showing ${items.length} products`;
        }
        if (window.location.href !== href) {
            window.history.replaceState(window.history.state, '', href);
        }

        prepareCardImages();
        updateRow();
    }

    tabs?.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-featured-tab]') : null;
        if (!link || !track || event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        if (link.getAttribute('aria-current') !== 'true') {
            switchTo(link);
        }
    });

    // Warm the next tab's cards while the pointer or focus is on it.
    const warm = (event) => {
        const link = event.target instanceof Element ? event.target.closest('[data-featured-tab]') : null;
        if (link && link.getAttribute('aria-current') !== 'true' && !navigator.connection?.saveData) {
            load(pageUrl(link)).catch(() => {});
        }
    };
    tabs?.addEventListener('pointerover', warm);
    tabs?.addEventListener('focusin', warm);

    // A saved product changes the cards, so fetched tabs are no longer current.
    section.addEventListener('submit', () => pages.clear());

    prev?.addEventListener('click', () => scrollRow(-1));
    next?.addEventListener('click', () => scrollRow(1));
    track?.addEventListener('scroll', scheduleRow, {passive: true});
    track?.addEventListener('animationend', (event) => {
        if (event.animationName === 'featured-in' && event.target === track.lastElementChild) {
            track.removeAttribute('data-entering');
        }
    });

    const resize = 'ResizeObserver' in window
        ? new ResizeObserver(() => {
            moveIndicator(currentTab());
            scheduleRow();
        })
        : null;
    if (tabs) {
        resize?.observe(tabs);
    }
    if (track) {
        resize?.observe(track);
    }

    moveIndicator(currentTab());
    document.fonts?.ready.then(() => section.isConnected && moveIndicator(currentTab()));
    tabs?.setAttribute('data-ready', '');
    window.requestAnimationFrame(() => tabs?.setAttribute('data-animate', ''));
    updateRow();

    stopFeatured = () => {
        resize?.disconnect();
        window.cancelAnimationFrame(frame);
        request++;
        stopFeatured = null;
    };
}

document.addEventListener('livewire:navigating', () => stopFeatured?.());

document.addEventListener('livewire:navigated', () => {
    prepareProducts();
    initFeatured();
});
prepareProducts();
initFeatured();
