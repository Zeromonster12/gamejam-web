<?php

namespace App\Support;

class Legal
{
    public static function monthsLabel(int $n): string
    {
        return match (true) {
            $n === 1 => '1 mesiac',
            $n >= 2 && $n <= 4 => "{$n} mesiace",
            default => "{$n} mesiacov",
        };
    }

    public static function text(string $key): string
    {
        $vars = [
            'event' => (string) config('gamejam.event_name'),
            'dataController' => (string) config('gamejam.data_controller'),
            'contactEmail' => (string) config('gamejam.contact_email'),
            'retention' => self::monthsLabel((int) config('gamejam.data_retention_months_after_event')),
        ];

        return preg_replace_callback(
            '/\{(\w+)\}/',
            fn (array $m) => $vars[$m[1]] ?? $m[0],
            (string) data_get(config('gamejam.legal'), $key),
        );
    }
}
