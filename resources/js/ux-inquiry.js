let inquirySection;
let inquiryCleanup;

function isInquiryFieldComplete(field) {
    const value = field.value.trim();

    if (!value || !field.validity.valid) {
        return false;
    }

    if (field.name === 'phone') {
        return /^\+?[0-9\s().-]{7,20}$/.test(value);
    }

    return field.name !== 'message' || [...value].length >= field.minLength;
}

function bindInquiryForm(section, signal) {
    const form = section.querySelector('[data-inquiry-form]');
    const button = section.querySelector('[data-inquiry-submit]');
    const status = section.querySelector('[data-inquiry-submit-status]');
    const progress = section.querySelector('[data-inquiry-progress]');
    const progressTrack = section.querySelector('[data-inquiry-progress-track]');
    const progressCount = section.querySelector('[data-inquiry-progress-count]');
    const counter = section.querySelector('[data-inquiry-counter]');
    const message = form.elements.namedItem('message');
    const required = [...form.querySelectorAll('[required]')];
    const rejectedValues = new Map(required
        .filter((field) => field.getAttribute('aria-invalid') === 'true')
        .map((field) => [field, field.value]));

    let refreshFrame = 0;

    function refresh() {
        refreshFrame = 0;
        let completed = 0;

        for (const field of required) {
            const complete = isInquiryFieldComplete(field) && field.value !== rejectedValues.get(field);
            field.toggleAttribute('data-inquiry-valid', complete);
            completed += Number(complete);
        }

        progressCount.textContent = completed + ' / ' + required.length;
        progressTrack.setAttribute('aria-valuenow', completed);
        progressTrack.style.setProperty('--inquiry-progress-value', completed / required.length);
        counter.textContent = message.value.length.toLocaleString('en') + ' / ' + message.maxLength.toLocaleString('en');
    }

    function scheduleRefresh() {
        if (!refreshFrame) {
            refreshFrame = requestAnimationFrame(refresh);
        }
    }

    function restore(event) {
        if (event.persisted) {
            button.disabled = false;
            status.textContent = '';
        }

        scheduleRefresh();
    }

    form.addEventListener('input', scheduleRefresh, { passive: true, signal });
    form.addEventListener('change', scheduleRefresh, { passive: true, signal });
    form.addEventListener('focusin', scheduleRefresh, { passive: true, signal });
    form.addEventListener('animationstart', (event) => {
        if (event.animationName === 'inquiry-autofill') {
            scheduleRefresh();
        }
    }, { passive: true, signal });

    form.addEventListener('submit', (event) => {
        if (button.disabled) {
            event.preventDefault();
            return;
        }

        if (!event.defaultPrevented) {
            button.disabled = true;
            status.textContent = 'Sending inquiry…';
        }
    }, { signal });

    window.addEventListener('pageshow', restore, { signal });
    signal.addEventListener('abort', () => cancelAnimationFrame(refreshFrame), { once: true });

    button.disabled = false;
    status.textContent = '';
    progressTrack.setAttribute('aria-valuemax', required.length);
    refresh();
    progress.removeAttribute('aria-hidden');
    counter.removeAttribute('aria-hidden');
    scheduleRefresh();
}

function bindInquiryMotion(section, signal) {
    const card = section.querySelector('[data-inquiry-card]');
    const motion = matchMedia('(prefers-reduced-motion: no-preference)');

    let inView = false;
    let scrollFrame = 0;
    let lightFrame = 0;
    let pointerX;
    let pointerY;

    function scheduleParallax() {
        if (!inView || !motion.matches || scrollFrame) {
            return;
        }

        scrollFrame = requestAnimationFrame(() => {
            scrollFrame = 0;
            const bounds = section.getBoundingClientRect();
            const viewport = window.innerHeight;
            const travel = (viewport - bounds.top) / (viewport + bounds.height);
            const offset = Math.max(-30, Math.min(30, (travel - .5) * 60));
            section.style.setProperty('--inquiry-photo-y', offset + 'px');
        });
    }

    const observer = new IntersectionObserver(([entry]) => {
        inView = entry.isIntersecting;
        section.style.setProperty('--inquiry-aura-state', inView ? 'running' : 'paused');

        if (inView) {
            section.setAttribute('data-inquiry-visible', '');
            scheduleParallax();
        }
    });

    observer.observe(section);
    window.addEventListener('scroll', scheduleParallax, { passive: true, signal });
    window.addEventListener('resize', scheduleParallax, { passive: true, signal });

    function clearLight() {
        cancelAnimationFrame(lightFrame);
        lightFrame = 0;
        card.removeAttribute('data-inquiry-lit');
    }

    motion.addEventListener('change', () => {
        if (motion.matches) {
            scheduleParallax();
        } else {
            clearLight();
            section.style.removeProperty('--inquiry-photo-y');
        }
    }, { signal });

    card.addEventListener('pointermove', (event) => {
        if (!motion.matches || event.pointerType === 'touch') {
            return;
        }

        pointerX = event.clientX;
        pointerY = event.clientY;

        if (!lightFrame) {
            lightFrame = requestAnimationFrame(() => {
                lightFrame = 0;
                const bounds = card.getBoundingClientRect();
                card.style.setProperty('--inquiry-light-x', (pointerX - bounds.left) + 'px');
                card.style.setProperty('--inquiry-light-y', (pointerY - bounds.top) + 'px');
                card.setAttribute('data-inquiry-lit', '');
            });
        }
    }, { passive: true, signal });

    card.addEventListener('pointerleave', clearLight, { passive: true, signal });

    signal.addEventListener('abort', () => {
        observer.disconnect();
        cancelAnimationFrame(scrollFrame);
        clearLight();
    }, { once: true });
}


// The category <select> stays in the form as the real field. With JavaScript it is replaced on screen by a grouped
// picker (a picture and name for each main category, its subcategories as chips) that writes back to the select.
function bindCategoryPicker(section, signal) {
    const select = section.querySelector('select[name="category"]');
    const control = select?.closest('.inquiry-control');

    if (!select || !control || control.querySelector('.inquiry-picker-button')) {
        return;
    }

    const label = control.querySelector('label');
    const groups = [];
    let other = null;

    [...select.options].forEach((option) => {
        if (option.value === '') {
            return;
        }
        if (option.dataset.child) {
            groups.at(-1)?.children.push(option);
        } else if (option.dataset.group) {
            groups.push({parent: option, children: []});
        } else {
            other = option;
        }
    });

    if (groups.length === 0) {
        return;
    }

    const placeholder = select.options[0]?.textContent?.trim() || 'Select a product category';
    const panelId = `${select.id}-panel`;

    const button = document.createElement('button');
    button.type = 'button';
    button.id = `${select.id}-button`;
    button.className = 'inquiry-input inquiry-picker-button';
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', panelId);
    const thumb = document.createElement('span');
    thumb.className = 'inquiry-picker-thumb';
    thumb.hidden = true;
    const value = document.createElement('span');
    value.className = 'inquiry-picker-value';
    value.id = `${select.id}-value`;
    button.append(thumb, value);
    if (label) {
        label.setAttribute('for', button.id);
        button.setAttribute('aria-labelledby', `${label.id || (label.id = `${select.id}-label`)} ${value.id}`);
    }
    ['aria-describedby'].forEach((name) => select.hasAttribute(name) && button.setAttribute(name, select.getAttribute(name)));

    const panel = document.createElement('div');
    panel.id = panelId;
    panel.className = 'inquiry-picker-panel';
    panel.setAttribute('role', 'listbox');
    panel.setAttribute('aria-labelledby', label?.id ?? button.id);
    panel.hidden = true;

    const items = [];
    const makeItem = (option, className) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = className;
        item.tabIndex = -1;
        item.setAttribute('role', 'option');
        item.dataset.value = option.value;
        items.push(item);
        return item;
    };
    const makeThumb = (src) => {
        const box = document.createElement('span');
        box.className = 'inquiry-picker-photo';
        if (src) {
            const image = document.createElement('img');
            image.src = src;
            image.alt = '';
            image.width = 44;
            image.height = 44;
            image.loading = 'lazy';
            image.decoding = 'async';
            box.append(image);
        }
        return box;
    };

    groups.forEach(({parent, children}) => {
        const group = document.createElement('div');
        group.className = 'inquiry-picker-group';
        group.setAttribute('role', 'presentation');

        const head = makeItem(parent, 'inquiry-picker-head');
        const text = document.createElement('span');
        text.className = 'inquiry-picker-head-text';
        const name = document.createElement('strong');
        name.textContent = parent.dataset.group;
        const meta = document.createElement('small');
        meta.textContent = children.length > 0 ? `All ${parent.dataset.group.toLowerCase()} · ${children.length} types` : `All ${parent.dataset.group.toLowerCase()}`;
        text.append(name, meta);
        head.append(makeThumb(parent.dataset.thumb), text);
        group.append(head);

        if (children.length > 0) {
            const chips = document.createElement('div');
            chips.className = 'inquiry-picker-chips';
            chips.setAttribute('role', 'presentation');
            children.forEach((child) => {
                const chip = makeItem(child, 'inquiry-picker-chip');
                chip.textContent = child.dataset.child;
                chips.append(chip);
            });
            group.append(chips);
        }
        panel.append(group);
    });

    if (other) {
        const item = makeItem(other, 'inquiry-picker-other');
        item.textContent = other.textContent.trim();
        panel.append(item);
    }

    control.append(button, panel);
    control.classList.add('inquiry-picker-on');
    select.classList.add('inquiry-picker-native');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    const sync = () => {
        const option = select.selectedOptions[0];
        const chosen = option && option.value !== '' ? option : null;
        value.textContent = chosen ? chosen.textContent.trim() : placeholder;
        control.classList.toggle('inquiry-picker-empty', !chosen);
        const source = chosen ? (chosen.dataset.thumb || groups.find((group) => group.children.includes(chosen))?.parent.dataset.thumb) : null;
        thumb.hidden = !source;
        thumb.replaceChildren(...(source ? [makeThumb(source)] : []));
        items.forEach((item) => item.setAttribute('aria-selected', String(chosen !== null && item.dataset.value === chosen.value)));
        select.getAttribute('aria-invalid') === 'true' ? button.setAttribute('aria-invalid', 'true') : button.removeAttribute('aria-invalid');
    };

    const isOpen = () => !panel.hidden;
    const close = (restoreFocus = false) => {
        if (!isOpen()) {
            return;
        }
        panel.hidden = true;
        panel.classList.remove('inquiry-picker-up');
        control.removeAttribute('data-picker-open');
        button.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            button.focus();
        }
    };
    const open = () => {
        if (isOpen()) {
            return;
        }
        panel.hidden = false;
        control.setAttribute('data-picker-open', '');
        button.setAttribute('aria-expanded', 'true');
        // The card clips overflow, so size the panel to the room inside the card and the viewport, below or above.
        const anchor = control.getBoundingClientRect();
        const bounds = control.closest('.inquiry-card')?.getBoundingClientRect();
        const top = Math.max(bounds?.top ?? 0, 0);
        const bottom = Math.min(bounds?.bottom ?? window.innerHeight, window.innerHeight);
        const below = bottom - anchor.bottom - 16;
        const above = anchor.top - top - 16;
        const wanted = Math.min(panel.scrollHeight, 384);
        const up = wanted > below && above > below;
        panel.classList.toggle('inquiry-picker-up', up);
        panel.style.setProperty('--picker-max', `${Math.max(Math.min(up ? above : below, 384), 160)}px`);
        const target = items.find((item) => item.getAttribute('aria-selected') === 'true') ?? items[0];
        target.focus({preventScroll: true});
        target.scrollIntoView({block: 'nearest'});
    };
    const choose = (item) => {
        select.value = item.dataset.value;
        select.dispatchEvent(new Event('input', {bubbles: true}));
        select.dispatchEvent(new Event('change', {bubbles: true}));
        sync();
        close(true);
    };

    button.addEventListener('click', () => (isOpen() ? close() : open()), {signal});
    button.addEventListener('keydown', (event) => {
        if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            open();
        }
    }, {signal});
    panel.addEventListener('click', (event) => {
        const item = event.target instanceof Element ? event.target.closest('[role="option"]') : null;
        if (item) {
            choose(item);
        }
    }, {signal});
    panel.addEventListener('keydown', (event) => {
        const index = items.indexOf(document.activeElement);
        const move = (next) => {
            event.preventDefault();
            items[(next + items.length) % items.length].focus({preventScroll: true});
            document.activeElement.scrollIntoView({block: 'nearest'});
        };
        if (event.key === 'ArrowDown' || event.key === 'ArrowRight') {
            move(index + 1);
        } else if (event.key === 'ArrowUp' || event.key === 'ArrowLeft') {
            move(index - 1);
        } else if (event.key === 'Home') {
            move(0);
        } else if (event.key === 'End') {
            move(items.length - 1);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close(true);
        } else if (event.key === 'Tab') {
            close();
        }
    }, {signal});
    document.addEventListener('pointerdown', (event) => {
        if (isOpen() && !control.contains(event.target)) {
            close();
        }
    }, {signal});
    select.addEventListener('change', sync, {signal});
    new MutationObserver(sync).observe(select, {attributes: true, attributeFilter: ['aria-invalid']});
    signal.addEventListener('abort', () => close(), {once: true});
    sync();
}

function initializeInquiry() {
    const section = document.querySelector('[data-inquiry-section]');

    if (section === inquirySection) {
        return;
    }

    inquiryCleanup?.abort();
    inquiryCleanup = null;
    inquirySection = section;

    if (section) {
        inquiryCleanup = new AbortController();
        bindCategoryPicker(section, inquiryCleanup.signal);
        bindInquiryForm(section, inquiryCleanup.signal);
        bindInquiryMotion(section, inquiryCleanup.signal);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeInquiry, { once: true });
} else {
    initializeInquiry();
}

document.addEventListener('livewire:navigated', initializeInquiry);
