<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * How well a name answers what was typed in a search box, the way people type
 * in a hurry: hamzas, spaces and word order don't count, and a wrong, missing,
 * extra or swapped letter still finds the name.
 *
 * resources/js/behaviors/search-text.js does the same for lists already on the
 * page; tests/Fixtures/name-search.json holds both to the same answers.
 */
final class NameSearch
{
    /** From here on the name isn't what was typed, only close to it. */
    public const CLOSE = 10;

    /** Only one of the typed words is in the name: إسلام الديك and إسلام النورس. */
    public const RELATED = 20;

    /** Words that say nothing about who it is. */
    private const COMMON = ['ابو', 'ام', 'ابن', 'عبد'];

    /**
     * أحمد = احمد, فاطمة = فاطمه, مصطفى = مصطفي, ٠٥٩٩ = 0599; no diacritics
     * or punctuation, and one space between words.
     */
    public static function normalize(?string $text): string
    {
        $text = preg_replace('/[\p{Mn}ـء]/u', '', mb_strtolower((string) $text));
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ؤ' => 'و', 'ئ' => 'ي', 'ة' => 'ه', 'ى' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return Str::squish(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    /**
     * 0 is the very name; higher is further from it (see CLOSE and RELATED).
     *
     * @return int|null null when it has nothing to do with what was typed
     */
    public static function rank(string $name, string $typed): ?int
    {
        $words = self::words($name);
        $terms = self::words($typed);

        if ($terms === [] || $words === []) {
            return $terms === [] ? 0 : null;
        }

        $whole = implode('', $words);
        $term = implode('', $terms);
        $starts = self::starts($words);
        $begins = fn (string $part) => array_any($starts, fn (string $start) => str_starts_with($start, $part));

        return match (true) {
            $whole === $term => 0,
            str_starts_with($whole, $term) => 1,
            array_all($terms, $begins) => 2,
            array_all($terms, fn (string $part) => str_contains($whole, $part)), str_contains($whole, $term) => 3,
            ($mistakes = self::mistakes($starts, $terms, $term)) !== null => self::CLOSE + $mistakes,
            default => self::related($terms, $begins),
        };
    }

    /**
     * The digits to look for in a phone, without its country prefix or
     * leading zero; null when what was typed isn't a phone (three digits or more).
     */
    public static function phoneDigits(string $typed): ?string
    {
        $digits = str_replace(' ', '', self::normalize($typed));

        if (! preg_match('/^\d{3,}$/', $digits)) {
            return null;
        }

        return preg_replace('/^0+/', '', preg_replace('/^(00)?97[02](?=0?5\d{8}$)/', '', $digits));
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        return preg_split('/ /', self::normalize($text), flags: PREG_SPLIT_NO_EMPTY);
    }

    /**
     * The name read from each of its words on, without spaces (عبدالمنعم finds
     * عبد المنعم), and also without ال (نورس finds النورس).
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function starts(array $words): array
    {
        $starts = [];

        foreach (array_keys($words) as $index) {
            $starts[] = $start = implode('', array_slice($words, $index));

            if (self::withoutThe($words[$index]) !== $words[$index]) {
                $starts[] = mb_substr($start, 2);
            }
        }

        return $starts;
    }

    /**
     * Some of the words are there: the fewer missing, the nearer.
     *
     * @param  list<string>  $terms
     */
    private static function related(array $terms, callable $begins): ?int
    {
        $there = array_filter($terms, $begins);
        $telling = array_filter($there, fn (string $part) => mb_strlen($part) >= 3 && ! in_array($part, self::COMMON, true));

        return $telling === [] ? null : self::RELATED + count($terms) - count($there);
    }

    /**
     * How many letters are wrong, taking each typed word on its own or all of
     * them as one; null when more than a slip of the finger.
     *
     * @param  list<string>  $starts
     * @param  list<string>  $terms
     */
    private static function mistakes(array $starts, array $terms, string $term): ?int
    {
        $apart = 0;

        foreach ($terms as $part) {
            $best = self::nearest($starts, $part);
            $apart = $best === null || $apart === null ? null : $apart + $best;
        }

        // As one word only for a space in the wrong place, so with a single slip.
        $together = count($terms) > 1 ? self::nearest($starts, $term, 1) : null;
        $found = array_filter([$apart, $together], fn (?int $count) => $count !== null);

        return $found === [] ? null : min($found);
    }

    /**
     * ال is left out on both sides: two letters most names share. A wrong digit
     * is another number, so only words are forgiven.
     *
     * @param  list<string>  $starts
     */
    private static function nearest(array $starts, string $part, int $most = 2): ?int
    {
        if (ctype_digit($part)) {
            return null;
        }

        $typed = mb_str_split(self::withoutThe($part));
        $length = count($typed);
        $allowed = min($most, $length < 3 ? 0 : ($length < 6 ? 1 : 2));
        $best = null;

        foreach ($starts as $start) {
            $letters = mb_str_split(mb_substr(self::withoutThe($start), 0, $length + $allowed));

            // In a three-letter word one letter is a lot: the first must be right.
            if ($length === 3 && $letters[0] !== $typed[0]) {
                continue;
            }

            $distance = self::distance($typed, $letters);

            if ($distance <= $allowed && ($best === null || $distance < $best)) {
                $best = $distance;
            }
        }

        return $best;
    }

    private static function withoutThe(string $word): string
    {
        return str_starts_with($word, 'ال') && mb_strlen($word) > 3 ? mb_substr($word, 2) : $word;
    }

    /**
     * The letters to change, add, drop or swap for what was typed to become
     * the beginning of a name.
     *
     * @param  list<string>  $typed
     * @param  list<string>  $letters
     */
    private static function distance(array $typed, array $letters): int
    {
        $before = [];
        $previous = range(0, count($letters));

        foreach ($typed as $i => $letter) {
            $row = [$i + 1];

            foreach ($letters as $j => $other) {
                $row[] = min($previous[$j] + ($letter === $other ? 0 : 1), $previous[$j + 1] + 1, $row[$j] + 1);

                if ($i > 0 && $j > 0 && $letter === $letters[$j - 1] && $typed[$i - 1] === $other) {
                    $row[$j + 1] = min($row[$j + 1], $before[$j - 1] + 1);
                }
            }

            [$before, $previous] = [$previous, $row];
        }

        return min($previous);
    }
}
