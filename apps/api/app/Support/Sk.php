<?php

namespace App\Support;

use Collator;

class Sk
{
    private static ?Collator $collator = null;

    public static function compare(string $a, string $b): int
    {
        if (class_exists(Collator::class)) {
            self::$collator ??= new Collator('sk_SK');

            return (int) self::$collator->compare($a, $b);
        }

        return strcmp(mb_strtolower($a), mb_strtolower($b));
    }

    public static function plural(int $n, array $forms): string
    {
        [$one, $few, $many] = $forms;
        if ($n === 1) {
            return $one;
        }

        return $n >= 2 && $n <= 4 ? $few : $many;
    }

    public static function num(float|int $n): string
    {
        $s = number_format((float) $n, 1, ',', "\u{00A0}");

        return str_ends_with($s, ',0') ? substr($s, 0, -2) : $s;
    }
}
