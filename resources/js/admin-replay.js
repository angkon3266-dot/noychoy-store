// Admin → Session recordings → Watch: plays back one shopper's visit with
// rrweb-player. Loaded only on that page (admin/recordings/show).
import Player from 'rrweb-player';
import 'rrweb-player/dist/style.css';

const mount = document.getElementById('replay');

if (mount) {
    const status = document.getElementById('replay-status');
    const say = (text) => { if (status) status.textContent = text; };

    fetch(mount.dataset.events, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`HTTP ${r.status}`))))
        .then((events) => {
            // A replay needs a full snapshot to start from; chunks from before
            // the first one (rare: a lost upload) cannot be drawn.
            const firstFull = events.findIndex((e) => e.type === 2);
            if (firstFull < 0) {
                say('This recording has no complete page snapshot, so it cannot be played.');
                return;
            }
            // Keep the meta event (page size) that precedes the snapshot.
            const start = firstFull > 0 && events[firstFull - 1].type === 4 ? firstFull - 1 : firstFull;
            events = events.slice(start);
            if (events.length < 2) {
                say('Too little was recorded to play back.');
                return;
            }

            const width = Math.min(mount.clientWidth || 900, 1100);
            const player = new Player({
                target: mount,
                props: {
                    events,
                    width,
                    height: Math.round(Math.min(window.innerHeight * 0.68, 720)),
                    autoPlay: true,
                    skipInactive: true,
                    showController: true,
                    speedOption: [1, 2, 4, 8],
                    tags: { nav: '#b6863a' },
                    mouseTail: { strokeStyle: 'rgba(225, 29, 72, .55)', lineWidth: 3 },
                    // The storefront fades sections in as they scroll into view
                    // (.reveal-init starts at opacity 0, .reveal-in animates it
                    // up). The replay never runs that animation, so whole pages
                    // played back blank under the header (owner, 2026-12-01).
                    // Show them as the shopper saw them once revealed.
                    insertStyleRules: [
                        '.reveal-init { opacity: 1 !important; }',
                        '.reveal-in, .rise-in, .pop-in { animation: none !important; opacity: 1 !important; transform: none !important; filter: none !important; }',
                    ],
                },
            });
            say('');

            // The page list beside the player jumps to the moment each page opened.
            const t0 = events[0].timestamp;
            document.querySelectorAll('[data-jump]').forEach((el) => {
                el.addEventListener('click', (e) => {
                    e.preventDefault();
                    const at = Number(el.dataset.jump) * 1000;
                    const offset = Math.max(0, (mount.dataset.firstMs ? Number(mount.dataset.firstMs) + at : t0 + at) - t0);
                    player.goto(offset, true);
                });
            });
        })
        .catch((e) => say(`Could not load this recording (${e.message}).`));
}
