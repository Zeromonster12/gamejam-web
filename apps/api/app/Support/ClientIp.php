<?php

namespace App\Support;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

class ClientIp
{
    public static function normalize(?string $ip): ?string
    {
        if ($ip === null || $ip === '' || strlen($ip) > 100) {
            return null;
        }
        $ip = trim($ip);
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return null;
        }
        $bin = inet_pton($ip);
        if (str_starts_with($bin, str_repeat("\0", 10)."\xff\xff")) {
            return inet_ntop(substr($bin, 12));
        }
        $groups = array_map(static fn ($g) => dechex($g), array_values(unpack('n8', $bin)));

        return implode(':', array_slice($groups, 0, 4)).'::/64';
    }

    public static function isDistinct(?string $normalized): bool
    {
        if ($normalized === null) {
            return false;
        }
        $ranges = (array) config('gamejam.shared_client_ranges', []);
        if ($ranges === []) {
            return true;
        }
        $ip = str_ends_with($normalized, '/64') ? substr($normalized, 0, -3) : $normalized;

        return ! IpUtils::checkIp($ip, $ranges);
    }

    public static function hash(string $value): string
    {
        $secret = (string) config('gamejam.ip_hash_secret');
        if (strlen($secret) < 16) {
            throw new RuntimeException('IP_HASH_SECRET musí byť nastavené (aspoň 16 znakov).');
        }

        return rtrim(strtr(base64_encode(hash_hmac('sha256', $value, $secret, true)), '+/', '-_'), '=');
    }

    public static function hashFor(Request $request): string
    {
        return self::hash(self::normalize($request->ip()) ?? 'unknown');
    }
}
