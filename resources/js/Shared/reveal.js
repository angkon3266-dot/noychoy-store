// Scroll-reveal for the React storefront — a port of the [data-shop] block at
// the bottom of app.js. Sections fade up as they enter the viewport; cards
// stagger. Skipped for reduced-motion users; content stays visible without it.
let observer = null;

export function initReveal() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    if (!('IntersectionObserver' in window)) return;

    const armed = performance.now();
    observer?.disconnect();
    observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            // On the screen this soon is where Back put her, not a scroll.
            if (performance.now() - armed < 500) {
                entry.target.classList.remove('reveal-init');
                entry.target.dataset.seen = '1';
            } else {
                entry.target.classList.add('reveal-in');
            }
            observer.unobserve(entry.target);
        });
    }, { threshold: 0, rootMargin: '0px 0px 60px 0px' });

    const activate = (el, delay) => {
        // Only what has already been shown is finished with. A card armed but
        // still hidden must be taken on again: the disconnect() above just
        // dropped it, and a filter or sort keeps the same card elements on the
        // page (preserveState), so skipping it left it at opacity 0 for good —
        // blank gaps in the grid (2026-12-23).
        if (el.classList.contains('reveal-in') || el.dataset.seen) return;
        // Already on the screen: it is simply there. Hiding it to fade it in
        // again was a blank flash on every page she opened (27 Dec 2026).
        if (!el.classList.contains('reveal-init') && el.getBoundingClientRect().top < window.innerHeight) {
            el.dataset.seen = '1';
            return;
        }
        if (delay) el.style.setProperty('--reveal-delay', delay);
        el.classList.add('reveal-init');
        if (el.getBoundingClientRect().top < window.innerHeight - 20) {
            el.classList.add('reveal-in');
        } else {
            observer.observe(el);
        }
    };

    document.querySelectorAll('main section').forEach((el) => activate(el, ''));
    document.querySelectorAll('main .group.relative.block, main .card')
        .forEach((el, i) => activate(el, `${(i % 4) * 0.08}s`));
}
