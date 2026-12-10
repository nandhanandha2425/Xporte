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

document.addEventListener('livewire:navigated', prepareProducts);
prepareProducts();
