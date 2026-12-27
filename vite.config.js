import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

/**
 * Online store → Text size (App\Support\Storefront\TextSizes): every absolute
 * font-size and line-height in the built app.css becomes
 * calc(<size> * var(--nc-fs, 1)), so one custom property scales text whether it
 * was written in px, rem or as a Tailwind class. Sizes relative to their parent
 * (em, %, inherit) are left alone: scaling those would count the parent twice.
 * With the property unset the fallback is 1 and nothing changes.
 */
function scalableText() {
    const absolute = /^(?:-?\d*\.?\d+(?:px|rem)|var\(--text-[\w-]+\)|calc\(var\(--spacing\) ?\* ?[\d.]+\))$/;
    const scale = (css) => css.replace(
        /((?:^|[;{])(?:font-size|line-height|--tw-leading)):([^;}]+?)(\s*!important)?(?=[;}])/g,
        (whole, prop, value, important = '') => (absolute.test(value.trim())
            ? `${prop}:calc(${value.trim()}*var(--nc-fs,1))${important}`
            : whole),
    );

    return {
        name: 'nc-scalable-text',
        apply: 'build',
        enforce: 'post',
        generateBundle(_, bundle) {
            for (const file of Object.values(bundle)) {
                if (file.type === 'asset' && /(^|\/)app-[^/]*\.css$/.test(file.fileName)) {
                    file.source = scale(String(file.source));
                }
            }
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            // app.js = Alpine (Blade pages + admin) · inertia.jsx = React storefront
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/inertia.jsx', 'resources/js/admin-replay.js'],
            refresh: true,
            fonts: [
                // latin only. Without this the build also ships Cyrillic,
                // Vietnamese and latin-ext cuts of every weight — 18 preloaded
                // files for a shop that sells in English and Bengali, all
                // competing with the hero image on a phone connection.
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                    subsets: ['latin'],
                }),
                bunny('Playfair Display', {
                    weights: [500, 600, 700],
                    subsets: ['latin'],
                }),
                // The menu, product page, cart and checkout (27 Dec 2026, owner:
                // "follow that font"): Inter for reading, Plus Jakarta Sans
                // for titles. Playfair stays the homepage's.
                bunny('Inter', { weights: [400, 500, 600, 700], subsets: ['latin'] }),
                bunny('Plus Jakarta Sans', { weights: [600, 700, 800], subsets: ['latin'] }),
                // The printed thank-you card's typefaces (App\Support\ThankYouCard).
                // Never preloaded, and kept out of the storefront's inline
                // font CSS by brand_font_css() — only the card sheet loads them.
                bunny('Great Vibes', { weights: [400], subsets: ['latin'], preload: false, optimizedFallbacks: false }),
                bunny('Cormorant Garamond', { weights: [500, 600], styles: ['normal', 'italic'], subsets: ['latin'], preload: false, optimizedFallbacks: false }),
                bunny('Montserrat', { weights: [500, 600, 700], subsets: ['latin'], preload: false, optimizedFallbacks: false }),
                // Real 600/700 weights for bold Bangla (Tiro Bangla has only a regular).
                bunny('Noto Serif Bengali', { weights: [400, 600, 700], subsets: ['bengali'], preload: false, optimizedFallbacks: false }),
                bunny('Galada', { weights: [400], subsets: ['bengali', 'latin'], preload: false, optimizedFallbacks: false }),
            ],
        }),
        tailwindcss(),
        react(),
        scalableText(),
    ],
    build: {
        rollupOptions: {
            output: {
                // React + Inertia in their own chunk: it keeps its hash across
                // deploys, so returning visitors re-use the cached copy instead
                // of re-downloading the framework after every content change.
                // (Rolldown — Vite 8's bundler — only accepts the function form.)
                manualChunks: (id) =>
                    /node_modules[\/](react|react-dom|scheduler|@inertiajs)[\/]/.test(id)
                        ? 'vendor'
                        : undefined,
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
