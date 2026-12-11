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
