import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { writeFileSync } from 'node:fs';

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

/**
 * public/build/.htaccess: a year's cache for the build's scripts.
 *
 * The host answers a script with seven days unless told otherwise, and on this
 * LiteSpeed the telling only works as a plain ExpiresByType line: the same line
 * inside <FilesMatch> in public/.htaccess was ignored (tried 27 Dec 2026), and
 * so are that file's Header rules. A plain line there would also cover sw.js,
 * whose address never changes. Here it covers this folder alone, where every
 * file name carries a hash of its contents. Written by the build because the
 * build empties this folder first.
 */
function longLivedScripts() {
    return {
        name: 'nc-long-lived-scripts',
        apply: 'build',
        closeBundle() {
            writeFileSync('public/build/.htaccess', [
                '# Written by vite.config.js (longLivedScripts). Do not edit: the build replaces it.',
                '# Every file in this folder is named by a hash of its contents.',
                '<IfModule mod_expires.c>',
                '    ExpiresActive On',
                '    ExpiresByType text/javascript "access plus 1 year"',
                '    ExpiresByType application/javascript "access plus 1 year"',
                '</IfModule>',
                '',
            ].join('\n'));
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
                // The storefront's own four families (Instrument Sans, Playfair
                // Display, Inter, Plus Jakarta Sans) are no longer fetched here.
                // Since 27 Dec 2026 each is one variable file in public/fonts,
                // cut by scripts/build-fonts.mjs and printed by
                // brand_font_css(): about 107 KB for every weight of all four,
                // where this list shipped twelve files and over 200 KB.
                //
                // Inter stays in this list for the ADMIN only: its Blade layouts
                // load it with @fonts(['inter']), which reads this build's
                // manifest. No shopper page asks for these files any more.
                bunny('Inter', { weights: [400, 500, 600, 700], subsets: ['latin'] }),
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
        longLivedScripts(),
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
