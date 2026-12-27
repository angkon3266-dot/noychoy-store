<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Facades\Cache;

/**
 * What the owner has taught the girl to say, and how much she talks.
 *
 * First (27 Dec 2026): "teach her a little more … on the moissanite page she
 * can talk about moissanite, on a necklace about the stones; she can say
 * different things product by product". The same evening: "what she says on
 * each page and each product, how long she waits between two lines, how many
 * times she speaks in a visit: I want to control all of it".
 *
 * What she knows out of the box is in Mascot/Stage.jsx (KNOWS); this is the
 * owner's own list on top of it, kept in Appearance → Animated characters as
 * rows: where it is said, the line, and how many times a visit may hear it.
 *
 * The first version was a text box, one "words: line" a row (`mascot_lines`).
 * Those still work and show up as rows; saving the rows empties the box.
 */
class MascotLines
{
    /** Where a line can belong, as the editor names it. */
    public const WHERE = [
        'all' => 'Every page',
        'home' => 'Homepage',
        'list' => 'Shop and category pages',
        'product' => 'Every product page',
        'cart' => 'Cart page',
        'cat' => 'One category…',
        'prod' => 'One product…',
        'word' => 'Pages with these words…',
    ];

    public const MAX = 80;

    /**
     * The owner's rows as the editor shows them: [on, ref, say, times]. `ref`
     * is a category's or a product's id, or the words to look for.
     *
     * @return array<int, array{on: string, ref: string, say: string, times: int}>
     */
    public static function rows(): array
    {
        $rows = self::clean((array) theme('mascot_script', []));

        foreach (self::parse((string) theme('mascot_lines')) as $old) {
            $any = in_array('*', $old['keys'], true);
            $rows[] = ['on' => $any ? 'all' : 'word', 'ref' => $any ? '' : implode(', ', $old['keys']), 'say' => $old['say'], 'times' => 1];
        }

        return array_slice($rows, 0, self::MAX);
    }

    /**
     * Rows fit to keep: a known place, a line, something to match where one
     * is needed.
     *
     * @return array<int, array{on: string, ref: string, say: string, times: int}>
     */
    public static function clean(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $on = (string) ($row['on'] ?? '');
            $say = trim(preg_replace('/\s+/u', ' ', (string) ($row['say'] ?? '')) ?? '');
            $ref = trim((string) ($row['ref'] ?? ''));
            if (! isset(self::WHERE[$on]) || $say === '') {
                continue;
            }
            if (in_array($on, ['cat', 'prod'], true)) {
                if ((int) $ref < 1) {
                    continue;
                }
                $ref = (string) (int) $ref;
            } elseif ($on === 'word') {
                $ref = implode(', ', array_slice(self::words($ref), 0, 8));
                if ($ref === '') {
                    continue;
                }
            } else {
                $ref = '';
            }
            $out[] = ['on' => $on, 'ref' => $ref, 'say' => mb_substr($say, 0, 160), 'times' => max(1, min(20, (int) ($row['times'] ?? 1)))];
            if (count($out) >= self::MAX) {
                break;
            }
        }

        return $out;
    }

    /**
     * The rows as her script reads them (chrome.mascot.lines). A category is
     * sent as its slug: that is what a category page and a product's own
     * category link both carry.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function taught(): array
    {
        $rows = self::rows();
        if (! $rows) {
            return [];
        }

        $ids = collect($rows)->where('on', 'cat')->pluck('ref')->map(fn ($id) => (int) $id)->unique()->values()->all();
        // Not a query on every page of the shop: the slugs are kept ten minutes.
        $slugs = $ids
            ? (array) Cache::remember('mascot.lines.slugs.'.md5(implode(',', $ids)), 600, fn () => Category::whereIn('id', $ids)->pluck('slug', 'id')->all())
            : [];

        $out = [];
        foreach ($rows as $row) {
            $line = ['on' => $row['on'], 'say' => $row['say'], 'times' => $row['times']];
            if ($row['on'] === 'word') {
                $line['keys'] = self::words($row['ref']);
            } elseif ($row['on'] === 'prod') {
                $line['id'] = (int) $row['ref'];
            } elseif ($row['on'] === 'cat') {
                if (blank($slugs[(int) $row['ref']] ?? null)) {
                    continue;
                }
                $line['slug'] = (string) $slugs[(int) $row['ref']];
            }
            $out[] = $line;
        }

        return $out;
    }

    /**
     * How much she talks about the page in front of the shopper
     * (chrome.mascot.talk): at all, with her own lines as well as the
     * owner's, her small talk, the seconds before the first line on a page,
     * the seconds between two, and how many a page and a visit may hear.
     *
     * @return array<string, bool|int>
     */
    public static function talk(): array
    {
        $n = fn (string $key, int $default, int $min, int $max) => (int) max($min, min($max, is_numeric($v = theme($key)) ? (int) $v : $default));

        return [
            'on' => (bool) (theme('mascot_talk') ?? true),
            'own' => (bool) (theme('mascot_talk_own') ?? true),
            'chat' => (bool) (theme('mascot_small_talk') ?? true),
            'first' => $n('mascot_talk_first', 4, 1, 300),
            'gap' => $n('mascot_talk_gap', 18, 5, 900),
            'page' => $n('mascot_talk_page', 2, 0, 20),
            'visit' => $n('mascot_talk_visit', 16, 0, 200),
        ];
    }

    /** @return array<int, string> */
    protected static function words(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($k) => mb_strtolower(trim($k)),
            explode(',', $text),
        ), fn ($k) => $k !== '' && $k !== '*')));
    }

    /**
     * The first version's text box: "words: line", one a row; `*` for any page.
     *
     * @return array<int, array{keys: array<int, string>, say: string}>
     */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $row) {
            if (! str_contains($row, ':')) {
                continue;
            }
            [$keys, $say] = array_map('trim', explode(':', $row, 2));
            $keys = array_values(array_filter(array_map(
                fn ($k) => mb_strtolower(trim($k)),
                explode(',', $keys),
            ), fn ($k) => $k !== ''));
            if ($keys === [] || $say === '') {
                continue;
            }
            $out[] = ['keys' => array_slice($keys, 0, 8), 'say' => mb_substr($say, 0, 160)];
            if (count($out) >= 60) {
                break;
            }
        }

        return $out;
    }
}
