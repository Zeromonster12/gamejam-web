<?php

namespace App\Http\Middleware;

use App\Support\ClientIp;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class LimitStatefulRequests
{
    private const LIMIT = 120;

    private const SHARED_MULTIPLIER = 10;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        $device = self::device($request);
        if ($device !== null) {
            $limit = self::LIMIT;
            $key = 'gamejam:rate:admin:'.ClientIp::hash("device:{$device}");
        } else {
            $ip = ClientIp::normalize($request->ip());
            $limit = self::LIMIT * (ClientIp::isDistinct($ip) ? 1 : self::SHARED_MULTIPLIER);
            $key = 'gamejam:rate:admin:'.ClientIp::hash($ip ?? 'unknown');
        }

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return response('Priveľa požiadaviek. Skús to znova o chvíľu.', 429, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
                'Cache-Control' => 'no-store',
            ]);
        }
        RateLimiter::hit($key, 60);

        return $next($request);
    }

    private static function device(Request $request): ?string
    {
        $name = (string) config('gamejam.device_cookie.name');
        $raw = $request->cookies->get($name);
        if (! is_string($raw) || $raw === '' || strlen($raw) > 1024) {
            return null;
        }
        try {
            $encrypter = app('encrypter');
            $value = CookieValuePrefix::validate($name, $encrypter->decrypt($raw, false), $encrypter->getAllKeys());
        } catch (DecryptException) {
            return null;
        }

        return is_string($value) && preg_match('/^[a-f0-9]{32}$/', $value) ? $value : null;
    }
}
