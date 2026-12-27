// The storefront's four typefaces, cut down and kept in the repository.
//
//   node scripts/build-fonts.mjs      (or: npm run fonts)
//
// Why this exists (27 Dec 2026). The shop's fonts used to be fetched from
// Bunny at build time as one file per weight: Inter 400/500/600/700, Plus
// Jakarta Sans 600/700/800, Playfair Display 500/600/700 and Instrument Sans
// 400/500/600. A phone downloaded nine to twelve of them, a little over
// 200 KB, and every page carried 116 @font-face rules in its HTML to describe
// alphabets the shop never prints (Cyrillic, Greek, Vietnamese).
//
// Each family is now ONE variable file holding every weight in between,
// trimmed to the characters an English shop page uses and to the range of
// weights the design asks for. The source files come from the Fontsource
// packages in devDependencies (the same Google Fonts releases Bunny serves);
// the results are written to public/fonts under a name that changes with
// their content, and listed in resources/fonts/storefront.json, which
// brand_font_css() turns into the page's @font-face rules.
//
// Run it again only when a family, a weight range or the character list
// below changes, and commit what it writes. Nothing runs on the server.

import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import subsetFont from 'subset-font';

const WORDMARK = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789 .&\'-';

const require = createRequire(import.meta.url);
const root = process.cwd();
const outDir = join(root, 'public', 'fonts');
const listPath = join(root, 'resources', 'fonts', 'storefront.json');

// Weight ranges mirror the static weights the build used to ship, so a
// weight the design asks for outside the range lands on the same nearest
// weight it always did.
const FAMILIES = [
    { family: 'Inter', pkg: '@fontsource-variable/inter', file: 'inter-latin-wght-normal.woff2', slug: 'inter', wght: [400, 700] },
    { family: 'Plus Jakarta Sans', pkg: '@fontsource-variable/plus-jakarta-sans', file: 'plus-jakarta-sans-latin-wght-normal.woff2', slug: 'plus-jakarta-sans', wght: [600, 800] },
    { family: 'Playfair Display', pkg: '@fontsource-variable/playfair-display', file: 'playfair-display-latin-wght-normal.woff2', slug: 'playfair-display', wght: [500, 700] },
    { family: 'Instrument Sans', pkg: '@fontsource-variable/instrument-sans', file: 'instrument-sans-latin-wght-normal.woff2', slug: 'instrument-sans', wght: [400, 600] },
    // The shop's name in the header is set in Playfair on every page, and on
    // every page but the homepage it was the only thing that was: a product
    // page fetched the whole family to draw eleven letters. This cut is one
    // weight and just letters and digits; .wordmark asks for it first and
    // falls through to the full family for anything it lacks.
    { family: 'Playfair Wordmark', pkg: '@fontsource-variable/playfair-display', file: 'playfair-display-latin-wght-normal.woff2', slug: 'playfair-wordmark', wght: 500, text: WORDMARK },
];

// Basic Latin and Latin-1 (every accented letter of western Europe), then the
// punctuation and signs shop copy uses: dashes, curly quotes, bullet,
// ellipsis, prime marks, guillemets, euro, trade mark, arrows, minus, check.
// Bengali (and the taka sign) is not in any of these typefaces: the phone's
// own Bengali font draws it, exactly as before.
const ranges = [[0x20, 0x7e], [0xa0, 0xff]];
const extras = [0x0131, 0x0152, 0x0153, 0x02c6, 0x02dc, 0x2013, 0x2014, 0x2018, 0x2019, 0x201a, 0x201c, 0x201d, 0x201e,
    0x2022, 0x2026, 0x2032, 0x2033, 0x2039, 0x203a, 0x2044, 0x20ac, 0x2122, 0x2190, 0x2191, 0x2192, 0x2193, 0x2212, 0x2713];
const text = [
    ...ranges.flatMap(([a, b]) => Array.from({ length: b - a + 1 }, (_, i) => a + i)),
    ...extras,
].map((c) => String.fromCodePoint(c)).join('');

// Kerning, ligatures and the figure styles the pages switch between
// (tabular-nums on prices). The dozens of stylistic sets and character
// variants a typeface ships are what is dropped.
const keepFeatures = ['kern', 'liga', 'clig', 'calt', 'ccmp', 'locl', 'mark', 'mkmk', 'rlig',
    'tnum', 'pnum', 'lnum', 'onum', 'frac', 'numr', 'dnom', 'sups', 'subs', 'ordn', 'case'];

mkdirSync(outDir, { recursive: true });
mkdirSync(dirname(listPath), { recursive: true });

const list = [];
let before = 0;
let after = 0;

for (const f of FAMILIES) {
    const source = readFileSync(join(dirname(require.resolve(`${f.pkg}/package.json`)), 'files', f.file));
    const pinned = typeof f.wght === 'number';
    const out = await subsetFont(source, f.text || text, {
        targetFormat: 'woff2',
        keepFeatures,
        variationAxes: { wght: pinned ? f.wght : { min: f.wght[0], max: f.wght[1] } },
    });

    const hash = createHash('sha256').update(out).digest('hex').slice(0, 10);
    const name = `${f.slug}-${hash}.woff2`;

    // One file per family: drop the cut it replaces.
    for (const old of readdirSync(outDir)) {
        if (old !== name && new RegExp(`^${f.slug}-[0-9a-f]{10}\\.woff2$`).test(old)) rmSync(join(outDir, old));
    }
    writeFileSync(join(outDir, name), out);

    list.push({ family: f.family, file: `fonts/${name}`, weight: pinned ? String(f.wght) : `${f.wght[0]} ${f.wght[1]}`, bytes: out.length });
    before += source.length;
    after += out.length;
    console.log(`[fonts] ${f.family.padEnd(18)} ${String(source.length).padStart(6)} -> ${String(out.length).padStart(6)} bytes  ${name}`);
}

writeFileSync(listPath, JSON.stringify(list, null, 4) + '\n');
console.log(`[fonts] total ${before} -> ${after} bytes; wrote ${listPath.replace(root, '.')}`);
