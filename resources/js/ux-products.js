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


// Filter dropdowns: select[data-picker] keeps submitting the form, but is replaced on screen by a styled, searchable list.
const pickerInputs = new WeakSet();
let pickerSequence = 0;
const CHECK_SVG = '<svg class="fpick-check" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
const CHEVRON_SVG = '<svg class="fpick-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.2 7.7a1 1 0 0 1 1.4 0L10 11l3.4-3.3a1 1 0 1 1 1.4 1.4l-4.1 4a1 1 0 0 1-1.4 0l-4.1-4a1 1 0 0 1 0-1.4Z" clip-rule="evenodd"/></svg>';
const SEARCH_SVG = '<svg width="16" height="16" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3a6 6 0 1 0 3.7 10.7l3.3 3.3a1 1 0 0 0 1.4-1.4l-3.3-3.3A6 6 0 0 0 9 3Zm-4 6a4 4 0 1 1 8 0 4 4 0 0 1-8 0Z" clip-rule="evenodd"/></svg>';

function closePickers(except = null) {
    document.querySelectorAll('.fpick[data-open]').forEach((picker) => {
        if (picker !== except) {
            picker.dispatchEvent(new CustomEvent('fpick:close'));
        }
    });
}

function buildPicker(select) {
    pickerInputs.add(select);
    pickerSequence += 1;
    const label = select.id ? document.querySelector(`label[for="${select.id}"]`) : null;
    const searchable = select.options.length > 7;
    const wrapper = document.createElement('div');
    wrapper.className = select.dataset.pickerPrefix ? 'fpick fpick-compact' : 'fpick';
    select.before(wrapper);
    wrapper.append(select);
    select.classList.add('fpick-native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'fpick-button';
    button.id = `fpick-${pickerSequence}`;
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    if (select.dataset.pickerPrefix) {
        const prefix = document.createElement('span');
        prefix.className = 'fpick-prefix';
        prefix.textContent = select.dataset.pickerPrefix;
        button.append(prefix);
    }
    const value = document.createElement('span');
    value.className = 'fpick-value';
    value.id = `fpick-${pickerSequence}-value`;
    button.append(value);
    button.insertAdjacentHTML('beforeend', CHEVRON_SVG);
    if (label) {
        label.setAttribute('for', button.id);
        label.id ||= `fpick-${pickerSequence}-label`;
        button.setAttribute('aria-labelledby', `${label.id} ${value.id}`);
    }

    const panel = document.createElement('div');
    panel.className = 'fpick-panel';
    panel.hidden = true;
    let search = null;
    if (searchable) {
        const bar = document.createElement('div');
        bar.className = 'fpick-search';
        bar.insertAdjacentHTML('beforeend', SEARCH_SVG);
        search = document.createElement('input');
        search.type = 'text';
        search.autocomplete = 'off';
        search.placeholder = select.dataset.pickerSearch || 'Search';
        search.setAttribute('aria-label', select.dataset.pickerSearch || 'Search options');
        bar.append(search);
        panel.append(bar);
    }
    const list = document.createElement('div');
    list.className = 'fpick-list';
    list.setAttribute('role', 'listbox');
    panel.append(list);
    const empty = document.createElement('p');
    empty.className = 'fpick-empty';
    empty.textContent = 'No matches';
    empty.hidden = true;
    panel.append(empty);

    const items = [];
    [...select.options].forEach((option) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'fpick-option';
        item.tabIndex = -1;
        item.setAttribute('role', 'option');
        item.dataset.value = option.value;
        const text = option.textContent.trim();
        const split = text.split(' / ');
        const isChild = split.length === 2;
        const nextIsChild = select.options[option.index + 1]?.textContent.includes(' / ') && select.options[option.index + 1].textContent.startsWith(`${text} / `);
        if (isChild) {
            item.dataset.child = '';
        } else if (nextIsChild) {
            item.dataset.parent = '';
        }
        const span = document.createElement('span');
        span.className = 'fpick-option-text';
        span.textContent = isChild ? split[1] : text;
        item.append(span);
        item.insertAdjacentHTML('beforeend', CHECK_SVG);
        item.dataset.search = text.toLowerCase();
        list.append(item);
        items.push(item);
    });

    wrapper.append(button, panel);

    const visible = () => items.filter((item) => !item.hidden);
    const sync = () => {
        const option = select.selectedOptions[0];
        value.textContent = option ? option.textContent.trim() : '';
        wrapper.toggleAttribute('data-empty', !option || option.value === '');
        items.forEach((item) => item.setAttribute('aria-selected', String(option !== undefined && item.dataset.value === option.value)));
    };
    const close = (restore = false) => {
        if (panel.hidden) {
            return;
        }
        panel.hidden = true;
        panel.classList.remove('fpick-up');
        wrapper.removeAttribute('data-open');
        button.setAttribute('aria-expanded', 'false');
        if (restore) {
            button.focus();
        }
    };
    const open = () => {
        closePickers(wrapper);
        panel.hidden = false;
        wrapper.setAttribute('data-open', '');
        button.setAttribute('aria-expanded', 'true');
        if (search) {
            search.value = '';
            items.forEach((item) => { item.hidden = false; });
            empty.hidden = true;
        }
        const anchor = wrapper.getBoundingClientRect();
        const below = window.innerHeight - anchor.bottom - 24;
        const above = anchor.top - 24;
        const inSheet = wrapper.closest('dialog') !== null;
        const up = !inSheet && below < 200 && above > below;
        panel.classList.toggle('fpick-up', up);
        panel.style.setProperty('--fpick-max', `${inSheet ? 224 : Math.max(Math.min(up ? above - 56 : below - 56, 260), 120)}px`);
        const selected = items.find((item) => item.getAttribute('aria-selected') === 'true');
        if (search && !inSheet) {
            search.focus({preventScroll: true});
        } else {
            (selected ?? items[0])?.focus({preventScroll: true});
        }
        selected?.scrollIntoView({block: 'center'});
    };
    const choose = (item) => {
        select.value = item.dataset.value;
        select.dispatchEvent(new Event('input', {bubbles: true}));
        select.dispatchEvent(new Event('change', {bubbles: true}));
        sync();
        close(true);
    };

    button.addEventListener('click', () => (panel.hidden ? open() : close()));
    button.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            open();
        }
    });
    list.addEventListener('click', (event) => {
        const item = event.target instanceof Element ? event.target.closest('[role="option"]') : null;
        if (item) {
            choose(item);
        }
    });
    search?.addEventListener('input', () => {
        const term = search.value.trim().toLowerCase();
        items.forEach((item) => { item.hidden = term !== '' && !item.dataset.search.includes(term); });
        empty.hidden = visible().length > 0;
    });
    panel.addEventListener('keydown', (event) => {
        const shown = visible();
        const index = shown.indexOf(document.activeElement);
        const go = (next) => {
            event.preventDefault();
            const target = shown[Math.max(0, Math.min(shown.length - 1, next))];
            target?.focus({preventScroll: true});
            target?.scrollIntoView({block: 'nearest'});
        };
        if (event.key === 'ArrowDown') {
            go(index + 1);
        } else if (event.key === 'ArrowUp') {
            if (index <= 0 && search) {
                event.preventDefault();
                search.focus();
            } else {
                go(index - 1);
            }
        } else if (event.key === 'Home' && event.target !== search) {
            go(0);
        } else if (event.key === 'End' && event.target !== search) {
            go(shown.length - 1);
        } else if (event.key === 'Enter' && event.target === search) {
            event.preventDefault();
            shown[0]?.click();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            close(true);
        } else if (event.key === 'Tab') {
            close();
        }
    });
    wrapper.addEventListener('fpick:close', () => close());
    select.addEventListener('change', sync);
    sync();
}

function preparePickers() {
    document.querySelectorAll('select[data-picker]').forEach((select) => {
        if (!pickerInputs.has(select)) {
            buildPicker(select);
        }
    });
}

document.addEventListener('pointerdown', (event) => {
    if (event.target instanceof Element && !event.target.closest('.fpick')) {
        closePickers();
    }
});
document.addEventListener('livewire:navigating', () => closePickers());

document.addEventListener('livewire:navigated', () => {
    prepareProducts();
    initFeatured();
    preparePickers();
});
prepareProducts();
initFeatured();
preparePickers();
