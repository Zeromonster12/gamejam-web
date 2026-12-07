<?php

namespace App\Support;

use RuntimeException;

class FormToken
{
    public const MIN_AGE_MS = 3_000;

    public const MAX_AGE_MS = 24 * 60 * 60 * 1000;

    private const FUTURE_SKEW_MS = 5_000;

    private static function secret(): string
    {
        $s = (string) config('gamejam.form_token_secret');
        if (strlen($s) < 16) {
            throw new RuntimeException('FORM_TOKEN_SECRET alebo IP_HASH_SECRET musí byť nastavené (aspoň 16 znakov).');
        }

        return $s;
    }

    private static function sign(string $ts): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', "form:v1:{$ts}", self::secret(), true)), '+/', '-_'), '=');
    }

    public static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public static function issue(?int $nowMs = null): string
    {
        $ts = (string) ($nowMs ?? self::nowMs());

        return "v1.{$ts}.".self::sign($ts);
    }

    public static function check(mixed $token, ?int $nowMs = null): string
    {
        if (! is_string($token) || strlen($token) > 200) {
            return 'invalid';
        }
        if (! preg_match('/^v1\.(\d{10,16})\.([A-Za-z0-9_-]{43})$/', $token, $m)) {
            return 'invalid';
        }
        if (! hash_equals(self::sign($m[1]), $m[2])) {
            return 'invalid';
        }
        $age = ($nowMs ?? self::nowMs()) - (int) $m[1];
        if ($age < -self::FUTURE_SKEW_MS) {
            return 'invalid';
        }
        if ($age < self::MIN_AGE_MS) {
            return 'too-fast';
        }
        if ($age > self::MAX_AGE_MS) {
            return 'expired';
        }

        return 'ok';
    }
}
