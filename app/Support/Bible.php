<?php

namespace App\Support;

use App\Services\Languages;
use Illuminate\Support\Str;

/** The books of the Bible, to find which one a passage is in. */
class Bible
{
    /** @return array<int, string> in order, in the reader's language */
    public static function books(): array
    {
        return [
            1 => __('Genesis'),
            2 => __('Exodus'),
            3 => __('Leviticus'),
            4 => __('Numbers'),
            5 => __('Deuteronomy'),
            6 => __('Joshua'),
            7 => __('Judges'),
            8 => __('Ruth'),
            9 => __('1 Samuel'),
            10 => __('2 Samuel'),
            11 => __('1 Kings'),
            12 => __('2 Kings'),
            13 => __('1 Chronicles'),
            14 => __('2 Chronicles'),
            15 => __('Ezra'),
            16 => __('Nehemiah'),
            17 => __('Esther'),
            18 => __('Job'),
            19 => __('Psalms'),
            20 => __('Proverbs'),
            21 => __('Ecclesiastes'),
            22 => __('Song of Solomon'),
            23 => __('Isaiah'),
            24 => __('Jeremiah'),
            25 => __('Lamentations'),
            26 => __('Ezekiel'),
            27 => __('Daniel'),
            28 => __('Hosea'),
            29 => __('Joel'),
            30 => __('Amos'),
            31 => __('Obadiah'),
            32 => __('Jonah'),
            33 => __('Micah'),
            34 => __('Nahum'),
            35 => __('Habakkuk'),
            36 => __('Zephaniah'),
            37 => __('Haggai'),
            38 => __('Zechariah'),
            39 => __('Malachi'),
            40 => __('Matthew'),
            41 => __('Mark'),
            42 => __('Luke'),
            43 => __('John'),
            44 => __('Acts'),
            45 => __('Romans'),
            46 => __('1 Corinthians'),
            47 => __('2 Corinthians'),
            48 => __('Galatians'),
            49 => __('Ephesians'),
            50 => __('Philippians'),
            51 => __('Colossians'),
            52 => __('1 Thessalonians'),
            53 => __('2 Thessalonians'),
            54 => __('1 Timothy'),
            55 => __('2 Timothy'),
            56 => __('Titus'),
            57 => __('Philemon'),
            58 => __('Hebrews'),
            59 => __('James'),
            60 => __('1 Peter'),
            61 => __('2 Peter'),
            62 => __('1 John'),
            63 => __('2 John'),
            64 => __('3 John'),
            65 => __('Jude'),
            66 => __('Revelation'),
        ];
    }

    /** The book a passage such as "1 Cor. 13:4" starts in, written in any of the site's languages or cut short. */
    public static function book(?string $passage): ?int
    {
        if (! preg_match('/^\s*([1-3]?\s*\p{L}[\p{L}\s]*)/u', (string) $passage, $found)) {
            return null;
        }

        $fold = fn (string $name) => str_replace([' ', '.'], '', Str::lower(Str::ascii($name)));
        $key = $fold($found[1]);
        $key = ['songofsongs' => 'songofsolomon', 'canticles' => 'songofsolomon', 'revelations' => 'revelation', 'jn' => 'john', 'mt' => 'matthew', 'mk' => 'mark', 'lk' => 'luke'][$key] ?? $key;

        if (strlen($key) < 2) {
            return null;
        }

        $names = array_map(fn (string $code) => array_map($fold, Languages::in($code, self::books(...))), ['en', ...array_keys(Languages::others())]);

        // A whole name first, so that "John" is not the first that merely starts so.
        foreach ($names as $books) {
            if ($number = array_search($key, $books, true)) {
                return $number;
            }
        }

        foreach ($names as $books) {
            foreach ($books as $number => $name) {
                if (str_starts_with($name, $key)) {
                    return $number;
                }
            }
        }

        return null;
    }
}
