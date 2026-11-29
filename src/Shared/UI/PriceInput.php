<?php

namespace App\Shared\UI;

/** Prix saisi dans le dashboard : « 16,90 », « 16.9 », « 16 », « 16,90 € ». */
final class PriceInput
{
    /** En centimes ; null si illisible ou nul. */
    public static function cents(string $price): ?int
    {
        $price = str_replace([' ', "\u{a0}", "\u{202f}", '€'], '', $price);
        if (preg_match('/^(\d{1,3})(?:[.,](\d{1,2}))?$/', $price, $m) !== 1) {
            return null;
        }
        $cents = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');

        return $cents > 0 ? $cents : null;
    }
}
