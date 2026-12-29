<?php

namespace App\Support;

/**
 * Compares names that people write in different ways: with or without hamza,
 * diacritics or the word "pharmacy".
 */
final class ArabicName
{
    /**
     * From this similarity on, two names are shown as possibly one place.
     */
    public const float SIMILAR_FROM = 0.6;

    private const array LETTERS = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه'];

    public static function normalize(string $name): string
    {
        // Diacritics and the stretching mark.
        $name = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $name);
        $name = strtr(mb_strtolower($name), self::LETTERS);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * From 0 to 1: the share of letter pairs the two names have in common
     * (Sørensen–Dice).
     */
    public static function similarity(string $first, string $second): float
    {
        $first = self::distinctive($first);
        $second = self::distinctive($second);

        if ($first === $second) {
            return 1.0;
        }

        $pairs = self::pairs($first);
        $others = self::pairs($second);
        $total = count($pairs) + count($others);

        if ($total === 0) {
            return 0.0;
        }

        $remaining = array_count_values($others);
        $common = 0;

        foreach ($pairs as $pair) {
            if (($remaining[$pair] ?? 0) > 0) {
                $remaining[$pair]--;
                $common++;
            }
        }

        return 2 * $common / $total;
    }

    /**
     * What tells one pharmacy from another: nearly all of them start with the
     * word itself, which would make any two look alike.
     */
    private static function distinctive(string $name): string
    {
        $name = self::normalize($name);
        $rest = (string) preg_replace('/^(ال)?صيدليه /u', '', $name);

        return str_replace(' ', '', $rest === '' ? $name : $rest);
    }

    /**
     * @return list<string>
     */
    private static function pairs(string $text): array
    {
        $letters = mb_str_split($text);
        $pairs = [];

        for ($index = 1; $index < count($letters); $index++) {
            $pairs[] = $letters[$index - 1].$letters[$index];
        }

        return $pairs;
    }
}
