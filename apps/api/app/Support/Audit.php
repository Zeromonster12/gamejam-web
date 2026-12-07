<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class Audit
{
    public const LABELS = [
        'login_ok' => 'Prihlásenie',
        'login_fail' => 'Zlé heslo',
        'login_fail_locked' => 'Prihlásenie zablokované (priveľa pokusov)',
        'logout' => 'Odhlásenie',
        'export' => 'Export CSV – hráči',
        'export_diet' => 'Export CSV – strava/alergie',
        'assign' => 'Presun / priradenie hráča',
        'create_team' => 'Nový tím z hráčov',
        'set_leader' => 'Zmena kapitána',
        'rename_team' => 'Premenovanie tímu',
        'update_notes' => 'Poznámka k tímu',
        'delete_participant' => 'Zmazanie hráča',
        'delete_team' => 'Zmazanie tímu',
        'wipe' => 'Vymazanie všetkých dát',
    ];

    public static function log(string $action, string $ipHash, ?int $userId = null): void
    {
        try {
            DB::table('admin_audit')->insert(['action' => $action, 'ip_hash' => $ipHash, 'user_id' => $userId]);
        } catch (Throwable $e) {
            Log::error('[audit] write failed', ['code' => ErrorCode::of($e)]);
        }
    }

    public static function oncePer(string $action, string $ipHash, int $seconds): void
    {
        try {
            DB::transaction(function () use ($action, $ipHash, $seconds) {
                DB::select('select pg_advisory_xact_lock(hashtext(?))', ["audit:{$action}:{$ipHash}"]);
                $recent = DB::table('admin_audit')
                    ->where('action', $action)->where('ip_hash', $ipHash)
                    ->where('created_at', '>=', now()->subSeconds($seconds))
                    ->exists();
                if (! $recent) {
                    DB::table('admin_audit')->insert(['action' => $action, 'ip_hash' => $ipHash]);
                }
            });
        } catch (Throwable $e) {
            Log::error('[audit] write failed', ['code' => ErrorCode::of($e)]);
        }
    }

    public static function overview(int $actionsLimit = 30, int $failuresLimit = 20): array
    {
        $base = fn () => DB::table('admin_audit as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->select('a.id', 'a.action', 'a.ip_hash', 'a.created_at', 'u.name as user_name')
            ->orderByDesc('a.created_at');

        $actions = $base()->whereNotIn('a.action', Housekeeping::LOGIN_FAILURE_ACTIONS)->limit($actionsLimit)->get();
        $failures = $base()->whereIn('a.action', Housekeeping::LOGIN_FAILURE_ACTIONS)->limit($failuresLimit)->get();
        $stats = DB::table('login_attempts')
            ->where('success', false)->where('created_at', '>=', now()->subDay())
            ->selectRaw('count(*) as attempts, count(distinct ip_hash) as sources')
            ->first();

        $entry = fn ($r) => [
            'id' => $r->id,
            'action' => $r->action,
            'label' => self::LABELS[$r->action] ?? $r->action,
            'ip' => $r->ip_hash === Housekeeping::PURGED ? '—' : substr($r->ip_hash, 0, 8),
            'user' => $r->user_name,
            'createdAt' => Dates::iso($r->created_at),
        ];

        return [
            'actions' => $actions->map($entry)->all(),
            'failures' => $failures->map($entry)->all(),
            'failedLast24h' => ['attempts' => (int) ($stats->attempts ?? 0), 'sources' => (int) ($stats->sources ?? 0)],
        ];
    }
}
