<?php

namespace App\Support;

/**
 * The words Bangladeshi shoppers type, and what the catalogue calls them.
 *
 * Every product is written in English, so কানের দুল, আংটি, "angti" and "churi"
 * found nothing at all (whole-site test, 25 Dec 2026). ProductSearch asks here
 * first; a word that is not listed is searched exactly as it was typed.
 *
 * Spellings are folded before they are compared (see fold()), so one entry
 * covers আংটি / আঙটি and রুপা / রূপা, and the endings -র, -টা, -গুলো and so on
 * are taken off a Bangla word that is not listed as it stands.
 */
class BanglaWords
{
    /** Kinds of jewelry: looked for in the name, the tags and the category only. */
    private const KINDS = [
        'earring|stud' => 'কানের কান দুল কানেরদুল ইয়ারিং ইয়াররিং এয়ারিং এয়াররিং ঝুমকা ঝুমকো কানপাশা টপ টপস স্টাড dul dool kaner kanerdul jhumka jhumko kanpasha',
        'ring' => 'আংটি রিং angti aangti angthi ungti angtee',
        'bracelet|bangle' => 'চুড়ি চুরি বালা কাকন কংকন ব্রেসলেট ব্রেসলেইট ব্রেইসলেট churi choori chudi bala kakon bangle bangles',
        'necklace' => 'নেকলেস নেকলেছ নেকলেচ হার গলার মালা সীতাহার চোকার har haar golar gola mala sitahar',
        'necklace|chain' => 'চেইন চেন',
        'pendant|locket' => 'লকেট পেন্ডেন্ট পেনডেন্ট locket',
        'anklet' => 'নুপুর পায়েল nupur payel',
        'nose' => 'নাকফুল নোলক নথ nakful nakphul',
        'set' => 'সেট',
    ];

    /** Stones, metals, colours and occasions: looked for in the descriptions too. */
    private const TRAITS = [
        'pearl' => 'মুক্তা মুক্তো পার্ল mukta mukto',
        'moissanite' => 'মোজানাইট মোসানাইট ময়সানাইট মইসানাইট মোইসানাইট ময়েসানাইট মোয়াসানাইট মোজোনাইট হীরা হীরে ডায়মন্ড hira hirer',
        'silver' => 'রুপা রুপো রুপালি সিলভার rupa rupar rupali',
        'gold' => 'সোনা স্বর্ণ সোনালি গোল্ড গোল্ডেন sona sonar sonali shona shonar',
        'stone' => 'পাথর স্টোন pathor pathorer',
        'bridal|wedding' => 'বিয়ে বিবাহ বউ ব্রাইডাল biye biyer bou',
        'gift' => 'উপহার গিফট গিফ্ট upohar',
        'birthday' => 'জন্মদিন jonmodin',
        'anniversary' => 'বার্ষিকী এনিভার্সারি অ্যানিভার্সারি',
        'white' => 'সাদা sada shada',
        'red' => 'লাল lal',
        'blue' => 'নীল nil neel',
        'green' => 'সবুজ sobuj shobuj',
        'pink' => 'গোলাপি পিংক golapi',
        'black' => 'কালো kalo',
        'yellow' => 'হলুদ holud',
        'purple' => 'বেগুনি beguni',
    ];

    /** True of everything here, or not about the piece at all. */
    private const FILLER = 'গহনা গয়না জুয়েলারি জুয়েলারী জুয়েলারি অলংকার গহনার মেয়ে মেয়েদের মহিলাদের জন্য জন্যে দাম কত প্রাইস এর এবং চাই লাগবে আছে দেখান দেখাও নতুন সুন্দর বাংলাদেশ বাংলাদেশে '
        .'gohona gohna goyna goina joyeri meyeder jonno jonne dam daam koto price bd bangladesh';

    /** Endings that change nothing about what is being looked for. */
    private const ENDINGS = ['গুলোর', 'গুলির', 'গুলো', 'গুলি', 'টার', 'টির', 'ের', 'টা', 'টি', 'র'];

    /** @var array<string, array{words: list<string>, kind: bool}>|null */
    private static ?array $map = null;

    /** @var array<string, true>|null */
    private static ?array $filler = null;

    /**
     * What a typed word stands for, or null when it is not one of ours.
     *
     * @return array{words: list<string>, kind: bool}|null
     */
    public static function find(string $word): ?array
    {
        self::load();

        foreach (self::forms($word) as $form) {
            if (isset(self::$map[$form])) {
                return self::$map[$form];
            }
        }

        return null;
    }

    public static function isFiller(string $word): bool
    {
        self::load();

        foreach (self::forms($word) as $form) {
            if (isset(self::$filler[$form])) {
                return true;
            }
        }

        return false;
    }

    /** One name written as two words would otherwise be read as two things. */
    public static function joinPairs(string $term): string
    {
        return preg_replace(
            ['/(ই(?:য়|\x{09AF}\x{09BC})ার|এ(?:য়|\x{09AF}\x{09BC})ার)\s+রিং/u', '/নাক(?:ের)?\s+ফুল/u', '/\bna(?:k|ker)\s+(?:ful|phul)\b/u'],
            ['$1িং', 'নাকফুল', 'nakful'],
            $term
        ) ?? $term;
    }

    /** @return list<string> the word as typed, then with a Bangla ending taken off */
    private static function forms(string $word): array
    {
        $word = self::fold($word);
        $forms = [$word];

        if (preg_match('/\p{Bengali}/u', $word)) {
            foreach (self::ENDINGS as $ending) {
                $ending = self::fold($ending);
                if (str_ends_with($word, $ending) && mb_strlen($word) - mb_strlen($ending) >= 2) {
                    $forms[] = mb_substr($word, 0, -mb_strlen($ending));
                }
            }
        }

        return $forms;
    }

    /** The same word however the keyboard wrote it: ড + ় and ড়, ী and ি, ঙ and ং. */
    private static function fold(string $word): string
    {
        $word = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{M}\p{N}]+$/u', '', mb_strtolower($word)) ?? $word;

        return strtr($word, [
            "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}", "\u{09AF}\u{09BC}" => "\u{09DF}",
            "\u{09C7}\u{09BE}" => "\u{09CB}", "\u{200C}" => '', "\u{200D}" => '',
            'ী' => 'ি', 'ূ' => 'ু', 'ঙ' => 'ং', 'ঁ' => '',
        ]);
    }

    private static function load(): void
    {
        if (self::$map !== null) {
            return;
        }

        self::$map = [];
        foreach ([[self::KINDS, true], [self::TRAITS, false]] as [$list, $kind]) {
            foreach ($list as $english => $typed) {
                foreach (explode(' ', $typed) as $word) {
                    self::$map[self::fold($word)] = ['words' => explode('|', $english), 'kind' => $kind];
                }
            }
        }

        self::$filler = [];
        foreach (explode(' ', self::FILLER) as $word) {
            self::$filler[self::fold($word)] = true;
        }
    }
}
