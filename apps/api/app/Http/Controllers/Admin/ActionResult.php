<?php

namespace App\Http\Controllers\Admin;

use App\Support\Audit;
use App\Support\ClientIp;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

trait ActionResult
{
    private const CONTROL_CHARS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    private const SINGLE_LINE_FORBIDDEN ='/[\x00-\x1F\x7F\x{2028}\x{2029}]/u';

    protected function act(Request $request, string $action, Closure $handler): JsonResponse
    {
        try {
            [$ok, $message] = DB::transaction($handler);
        } catch (Throwable $e) {
            if (ErrorCode::uniqueViolation($e)) {
                return $this->result(false, 'Tím s týmto názvom už existuje.');
            }
            Log::error('[admin] action error', ['action' => $action, 'code' => ErrorCode::of($e)]);

            return response()->json(['ok' => false, 'message' => 'Akcia zlyhala (chyba servera). Skús to znova.'], 500);
        }
        if ($ok) {
            Audit::log($action, ClientIp::hashFor($request), $request->user()->id);
        }

        return $this->result($ok, $message);
    }

    protected function result(bool $ok, string $message): JsonResponse
    {
        return response()->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
    }

    protected function teamName(mixed $raw): array
    {
        $name = is_string($raw) ? (preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $raw) ?? trim($raw)) : '';
        ['min' => $min, 'max' => $max, 'label' => $label] = config('gamejam.fields.teamName');
        $len = mb_strlen($name);
        if ($len < $min) {
            return [null, "{$label}: aspoň {$min} znaky"];
        }
        if ($len > $max) {
            return [null, "{$label}: najviac {$max} znakov"];
        }
        if (preg_match(self::SINGLE_LINE_FORBIDDEN, $name)) {
            return [null, 'Názov tímu obsahuje nepovolené znaky'];
        }

        return [$name, null];
    }

    protected static function isUuid(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v);
    }
}
