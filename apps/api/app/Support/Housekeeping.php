<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class Housekeeping
{
    public const PURGED = 'purged';

    public const LOGIN_FAILURE_ACTIONS = ['login_fail', 'login_fail_locked'];

    private const THROTTLE_SECONDS = 600;

    private const ANONYMOUS_SESSION_MINUTES = 60;

    public static function maybeRun(): void
    {
        if (Cache::add('gamejam:housekeeping', 1, self::THROTTLE_SECONDS)) {
            self::run();
        }
    }

    public static function run(): array
    {
        try {
            $days = (int) config('gamejam.retention.ip_hash_days');
            $hours = (int) config('gamejam.retention.attempts_hours');
            $failureDays = (int) config('gamejam.retention.login_failure_audit_days');
            $ipCutoff = now()->subDays($days);
            $failureCutoff = now()->subDays($failureDays);
            $attemptsCutoff = now()->subHours($hours);

            return [
                'registrations_ip_purged' => DB::table('registrations')
                    ->where('created_at', '<', $ipCutoff)->where('ip_hash', '!=', self::PURGED)
                    ->update(['ip_hash' => self::PURGED]),
                'audit_failures_deleted' => DB::table('admin_audit')
                    ->whereIn('action', self::LOGIN_FAILURE_ACTIONS)->where('created_at', '<', $failureCutoff)
                    ->delete(),
                'audit_ip_purged' => DB::table('admin_audit')
                    ->where('created_at', '<', $ipCutoff)->where('ip_hash', '!=', self::PURGED)
                    ->update(['ip_hash' => self::PURGED]),
                'login_attempts_deleted' => DB::table('login_attempts')
                    ->where('created_at', '<', $attemptsCutoff)->delete(),
                'registration_attempts_deleted' => DB::table('registration_attempts')
                    ->where('created_at', '<', $attemptsCutoff)->delete(),
                'expired_sessions_deleted' => DB::table(config('session.table', 'sessions'))
                    ->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->delete(),
                'anonymous_sessions_deleted' => DB::table(config('session.table', 'sessions'))
                    ->whereNull('user_id')
                    ->where('last_activity', '<', now()->subMinutes(self::ANONYMOUS_SESSION_MINUTES)->getTimestamp())->delete(),
                'expired_cache_deleted' => config('cache.default') === 'database'
                    ? DB::table(config('cache.stores.database.table', 'cache'))->where('expiration', '<=', now()->getTimestamp())->delete()
                    : 0,
            ];
        } catch (Throwable $e) {
            Cache::forget('gamejam:housekeeping');
            Log::error('[housekeeping] failed', ['code' => ErrorCode::of($e)]);

            return [];
        }
    }
}
