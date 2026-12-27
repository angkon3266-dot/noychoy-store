<?php

namespace App\Support;

/**
 * What the owner has taught the girl to say (owner, 27 Dec 2026: "teach her
 * a little more … on the moissanite page she can talk about moissanite, on a
 * necklace about the stones; she can say different things product by
 * product"). What she knows out of the box is in Mascot/Stage.jsx (KNOWS);
 * this is the owner's own list on top of it, typed in Appearance → Animated
 * characters, one a line:
 *
 *     moissanite: Egulo GRA certificate shoho ashe!
 *     ring, angti: Size niye chinta? Adjustable gulo dekho.
 *     *: Ekbar niyei quality nijei jachai korun.
 *
 * The words before the colon are looked for in the page's address, the
 * piece's name and its categories; `*` means any page.
 */
class MascotLines
{
    /** @return array<int, array{keys: array<int, string>, say: string}> */
    public static function taught(): array
    {
        return self::parse((string) theme('mascot_lines'));
    }

    /** @return array<int, array{keys: array<int, string>, say: string}> */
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
