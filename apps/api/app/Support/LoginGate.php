<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class LoginGate
{
    public static function bucket(Request $request, string $ipHash, bool $ipKnown): array
    {
        $deviceId = self::readDevice($request);
        if ($deviceId !== null) {
            return ['bucket' => ClientIp::hash("device:{$deviceId}"), 'known' => true, 'device' => true];
        }

        return ['bucket' => $ipHash, 'known' => $ipKnown, 'device' => false];
    }

    public static function enter(string $bucket, bool $known, bool $device = false): array
    {
        $cfg = config('gamejam.login');

        return DB::transaction(function () use ($bucket, $known, $device, $cfg) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["login:{$bucket}"]);
            $since = now()->subSeconds((int) $cfg['window_seconds']);
            $n = (int) DB::selectOne(
                'select count(*) as n from (select 1 from login_attempts where ip_hash = ? and success = false and created_at >= ? limit ?) t',
                [$bucket, $since, (int) $cfg['bucket_count_cap']],
            )->n;
            $g = (int) DB::selectOne(
                'select count(*) as n from (select 1 from login_attempts where success = false and created_at >= ? limit ?) t',
                [$since, (int) $cfg['global_count_cap']],
            )->n;

            $g = $device ? 0 : $g;
            $gate = self::decide($n, $g, $known);
            if ($gate['locked']) {
                return $gate + ['attemptId' => null, 'retryAfter' => 0];
            }
            if ($n >= (int) $cfg['bucket_count_cap']) {
                return $gate + ['attemptId' => null, 'retryAfter' => (int) $cfg['max_delay_seconds']];
            }
            if ($gate['delay'] > 0) {
                $wait = max(1, (int) ceil($gate['delay']));
                if (! Cache::add("gamejam:login-slot:{$bucket}", 1, $wait)) {
                    return $gate + ['attemptId' => null, 'retryAfter' => $wait];
                }
            }
            $row = DB::selectOne('insert into login_attempts (ip_hash, success) values (?, false) returning id', [$bucket]);

            return $gate + ['attemptId' => $row->id, 'retryAfter' => 0];
        });
    }

    public static function decide(int $failuresForBucket, int $failuresGlobal, bool $known): array
    {
        $cfg = config('gamejam.login');
        $max = (int) $cfg['max_failures'];
        if ($known && $failuresForBucket >= $max) {
            return ['locked' => true, 'delay' => 0.0];
        }
        $delay = 0.0;
        if (! $known && $failuresForBucket >= $max) {
            $delay = 2 ** ($failuresForBucket - $max);
        }
        $cap = (int) $cfg['global_soft_cap'];
        if ($failuresGlobal >= $cap) {
            $delay = max($delay, 2 + ($failuresGlobal - $cap) / 5);
        }

        return ['locked' => false, 'delay' => (float) min((int) $cfg['max_delay_seconds'], $delay)];
    }

    public static function markSuccess(?string $attemptId): void
    {
        if ($attemptId !== null) {
            DB::table('login_attempts')->where('id', $attemptId)->update(['success' => true]);
        }
    }

    public static function readDevice(Request $request): ?string
    {
        $v = $request->cookie(config('gamejam.device_cookie.name'));

        return is_string($v) && preg_match('/^[a-f0-9]{32}$/', $v) ? $v : null;
    }

    public static function deviceCookie(Request $request): Cookie
    {
        $cfg = config('gamejam.device_cookie');
        $id = self::readDevice($request) ?? bin2hex(random_bytes(16));

        return cookie(
            $cfg['name'], $id, (int) $cfg['ttl_days'] * 24 * 60,
            '/', null, (bool) $cfg['secure'], true, false, 'strict',
        );
    }

    public static function fakeHashCheck(string $password): void
    {
        password_verify($password, '$2y$12$'.Str::random(53));
    }
}
