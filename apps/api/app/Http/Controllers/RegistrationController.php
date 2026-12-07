<?php

namespace App\Http\Controllers;

use App\Support\ClientIp;
use App\Support\DbLock;
use App\Support\ErrorCode;
use App\Support\FormToken;
use App\Support\Housekeeping;
use App\Support\RegistrationMail;
use App\Support\RegistrationValidator;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RegistrationController extends Controller
{
    private const MSG_RETRY = 'Odoslanie sa nepodarilo. Počkaj chvíľu, obnov stránku a skús to znova.';

    private const MSG_RATE = 'Z tohto pripojenia prišlo priveľa registrácií. Skús to znova neskôr alebo nám napíš.';

    private const MSG_CLOSED = 'Registrácia je momentálne uzavretá.';

    private const MSG_SERVER = 'Na našej strane sa niečo pokazilo. Skús to o chvíľu znova.';

    public const MSG_INVALID = 'Skontroluj zvýraznené polia.';

    public const MSG_DUP_EMAIL = 'Registráciu s týmito údajmi nevieme prijať. Ak si sa už registroval(a) alebo potrebuješ niečo zmeniť, napíš nám.';

    public const MSG_DUP_TEAM = 'Tím s týmto názvom už existuje';

    public const MSG_CONFLICT = 'Niektorý z údajov (e-mail alebo názov tímu) práve niekto zaregistroval. Skontroluj ich a skús to znova.';

    private const SUCCESS_LIMIT_UNKNOWN_IP = 60;

    private const ATTEMPT_LIMIT_UNKNOWN_IP = 200;

    public function show(): JsonResponse
    {
        $open = (bool) config('gamejam.registration_open');

        return response()
            ->json(['open' => $open, 'formToken' => $open ? FormToken::issue() : null])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): JsonResponse
    {
        try {
            return response()->json($this->register($request))->header('Cache-Control', 'no-store');
        } catch (Throwable $e) {
            Log::error('[register] failed', ['code' => ErrorCode::of($e)]);

            return response()->json(['ok' => false, 'error' => self::MSG_SERVER], 500);
        }
    }

    private function register(Request $request): array
    {
        if (! config('gamejam.registration_open')) {
            return ['ok' => false, 'error' => self::MSG_CLOSED];
        }

        $ip = ClientIp::normalize($request->ip());
        $ipHash = ClientIp::hash($ip ?? 'unknown');
        $known = ClientIp::isDistinct($ip);

        if ($this->attemptLimited($ipHash, $known ? (int) config('gamejam.registration.attempts_per_ip') : self::ATTEMPT_LIMIT_UNKNOWN_IP)) {
            Log::warning('[register] attempt rate limited');

            return ['ok' => false, 'error' => self::MSG_RATE];
        }

        if (! $request->isJson()) {
            return ['ok' => false, 'error' => self::MSG_INVALID];
        }

        $input = json_decode($request->getContent(), true, 16);
        if (! is_array($input) || array_is_list($input)) {
            return ['ok' => false, 'error' => self::MSG_INVALID];
        }

        $website = $input['website'] ?? null;
        if ($website !== null && $website !== '') {
            Log::info('[register] honeypot');

            return $this->fakeSuccess($input);
        }

        [$data, $fieldErrors] = RegistrationValidator::validate($input);
        if ($data === null) {
            if (isset($fieldErrors['formToken'])) {
                return ['ok' => false, 'error' => self::MSG_RETRY];
            }

            return ['ok' => false, 'error' => self::MSG_INVALID, 'fieldErrors' => $fieldErrors];
        }

        $token = FormToken::check($data['formToken']);
        if ($token !== 'ok') {
            Log::info("[register] rejected token={$token}");

            return ['ok' => false, 'error' => self::MSG_RETRY];
        }

        $successLimit = $known ? (int) config('gamejam.registration.successes_per_ip') : self::SUCCESS_LIMIT_UNKNOWN_IP;

        $people = [['person' => $data['leader'], 'key' => 'leader', 'isLeader' => true]];
        if ($data['mode'] === 'team') {
            foreach ($data['members'] as $i => $m) {
                $people[] = ['person' => $m, 'key' => "members.{$i}", 'isLeader' => false];
            }
        }
        $emails = array_values(array_filter(array_map(fn ($p) => $p['person']['email'], $people)));
        $hasAllergies = (bool) array_filter($people, fn ($p) => (bool) $p['person']['allergies']);

        try {
            $result = DbLock::transaction("register:{$ipHash}", function () use ($data, $people, $emails, $hasAllergies, $ipHash, $successLimit) {
                $n = DB::table('registrations')
                    ->where('ip_hash', $ipHash)
                    ->where('created_at', '>=', now()->subSeconds((int) config('gamejam.registration.window_seconds')))
                    ->count();
                if ($n >= $successLimit) {
                    return 'rate-limited';
                }

                if ($emails && DB::table('participants')->whereIn('email_key', $emails)->exists()) {
                    return 'duplicate-email';
                }
                $fieldErrors = [];
                if ($data['mode'] === 'team'
                    && DB::table('teams')->whereRaw('name_key = lower(?)', [$data['teamName']])->exists()) {
                    $fieldErrors['teamName'] = self::MSG_DUP_TEAM;
                }
                if ($fieldErrors) {
                    return ['duplicate' => $fieldErrors];
                }

                $now = now();
                $regId = (string) Str::uuid();
                DB::table('registrations')->insert([
                    'id' => $regId,
                    'mode' => $data['mode'],
                    'ip_hash' => $ipHash,
                    'gdpr_consent_at' => $now,
                    'health_consent_at' => $hasAllergies && $data['healthConsent'] ? $now : null,
                    'consent_version' => config('gamejam.consent_version'),
                ]);

                $teamId = null;
                if ($data['mode'] === 'team') {
                    $teamId = (string) Str::uuid();
                    DB::table('teams')->insert(['id' => $teamId, 'name' => $data['teamName'], 'origin' => 'registration']);
                }

                $adult = (int) config('gamejam.ages.adult');
                DB::table('participants')->insert(array_map(function ($row) use ($data, $regId, $teamId, $adult) {
                    $p = $row['person'];
                    $minor = $p['age'] < $adult;

                    return [
                        'registration_id' => $regId,
                        'team_id' => $teamId,
                        'origin' => $data['mode'],
                        'is_leader' => $data['mode'] === 'team' ? $row['isLeader'] : false,
                        'first_name' => $p['firstName'],
                        'last_name' => $p['lastName'],
                        'email' => $p['email'],
                        'age' => $p['age'],
                        'school_type' => $p['schoolType'],
                        'school_name' => $p['schoolName'],
                        'focus' => json_encode(array_values($p['focus'])),
                        'focus_note' => $p['focusNote'],
                        'allergies' => $p['allergies'],
                        'guardian_name' => $minor ? $p['guardianName'] : null,
                        'guardian_contact' => $minor ? $p['guardianContact'] : null,
                        'guardian_consent' => $minor && $p['guardianConsent'],
                    ];
                }, $people));

                return $regId;
            });
        } catch (QueryException $e) {
            $unique = ErrorCode::uniqueViolation($e);
            if ($unique) {
                return $this->uniqueViolationResult($unique);
            }
            throw $e;
        }

        if ($result === 'duplicate-email') {
            Log::info('[register] duplicate email');

            return ['ok' => false, 'error' => self::MSG_DUP_EMAIL];
        }
        if ($result === 'rate-limited') {
            Log::warning('[register] rate limited');

            return ['ok' => false, 'error' => self::MSG_RATE];
        }
        if (is_array($result)) {
            return ['ok' => false, 'error' => self::MSG_INVALID, 'fieldErrors' => $result['duplicate']];
        }
        if (! is_string($result)) {
            throw new RuntimeException('unexpected transaction result');
        }

        app()->terminating(fn () => Housekeeping::maybeRun());
        if (RegistrationMail::enabled()) {
            $persons = array_column($people, 'person');
            app()->terminating(fn () => RegistrationMail::send($data['mode'], $persons));
        }
        Log::info("[register] ok id={$result} mode={$data['mode']} people=".count($people));

        $out = ['ok' => true, 'mode' => $data['mode'], 'firstName' => $data['leader']['firstName']];
        if ($data['mode'] === 'team') {
            $out['teamName'] = $data['teamName'];
        }

        return $out;
    }

    private function attemptLimited(string $ipHash, int $limit): bool
    {
        return DbLock::transaction("reg-attempt:{$ipHash}", function () use ($ipHash, $limit) {
            $n = DB::table('registration_attempts')
                ->where('ip_hash', $ipHash)
                ->where('created_at', '>=', now()->subSeconds((int) config('gamejam.registration.window_seconds')))
                ->count();
            if ($n >= $limit) {
                return true;
            }
            DB::table('registration_attempts')->insert(['ip_hash' => $ipHash]);

            return false;
        });
    }

    private function fakeSuccess(array $input): array
    {
        $str = static fn ($v, int $max) => is_string($v) ? mb_substr(trim($v), 0, $max) : '';
        $mode = ($input['mode'] ?? null) === 'team' ? 'team' : 'solo';
        $leader = is_array($input['leader'] ?? null) ? $input['leader'] : [];
        $out = ['ok' => true, 'mode' => $mode, 'firstName' => $str($leader['firstName'] ?? null, 60) ?: 'hráč'];
        if ($mode === 'team' && ($team = $str($input['teamName'] ?? null, 40)) !== '') {
            $out['teamName'] = $team;
        }

        return $out;
    }

    private function uniqueViolationResult(array $unique): array
    {
        if ($unique['constraint'] === 'teams_name_key_unique') {
            return ['ok' => false, 'error' => self::MSG_INVALID, 'fieldErrors' => ['teamName' => self::MSG_DUP_TEAM]];
        }
        if ($unique['constraint'] === 'participants_email_key_unique') {
            return ['ok' => false, 'error' => self::MSG_DUP_EMAIL];
        }

        return ['ok' => false, 'error' => self::MSG_CONFLICT];
    }
}
