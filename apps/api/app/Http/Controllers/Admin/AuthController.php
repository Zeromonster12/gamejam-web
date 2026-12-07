<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\ClientIp;
use App\Support\ErrorCode;
use App\Support\Housekeeping;
use App\Support\LoginGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthController extends Controller
{
    private const MSG_FAILED = 'Prihlásenie zlyhalo. Skontroluj e-mail a heslo, prípadne to skús znova o 15 minút.';

    private const MSG_ERROR = 'Prihlásenie je dočasne nedostupné (chyba servera alebo konfigurácie).';

    private const MSG_THROTTLED = 'Prihlasovanie je pre veľa neúspešných pokusov dočasne obmedzené. Skús to znova o chvíľu.';

    private const UNKNOWN_FAIL_AUDIT_SECONDS = 60;

    public function show(): Response
    {
        return response()->view('admin.login');
    }

    public function login(Request $request): Response
    {
        $email = $request->input('email');
        $password = $request->input('password');
        if (! is_string($email) || ! is_string($password) || $email === '' || $password === ''
            || strlen($email) > 254 || strlen($password) > 256) {
            return $this->fail($email);
        }

        try {
            $ip = ClientIp::normalize($request->ip());
            $ipHash = ClientIp::hash($ip ?? 'unknown');
            ['bucket' => $bucket, 'known' => $known, 'device' => $device] = LoginGate::bucket($request, $ipHash, ClientIp::isDistinct($ip));
            app()->terminating(fn () => Housekeeping::maybeRun());

            $gate = LoginGate::enter($bucket, $known, $device);
            if ($gate['locked']) {
                Log::warning('[admin] login locked');
                Audit::oncePer('login_fail_locked', $ipHash, (int) config('gamejam.login.window_seconds'));

                return $this->fail($email);
            }
            if ($gate['retryAfter'] > 0) {
                Log::warning('[admin] login throttled');

                return $this->form($email, self::MSG_THROTTLED, 429)->header('Retry-After', (string) $gate['retryAfter']);
            }

            $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
            if (! $user) {
                LoginGate::fakeHashCheck($password);
            }
            if (! $user || ! Hash::check($password, $user->password)) {
                Log::warning('[admin] login failed');
                $known ? Audit::log('login_fail', $ipHash) : Audit::oncePer('login_fail', $ipHash, self::UNKNOWN_FAIL_AUDIT_SECONDS);

                return $this->fail($email);
            }

            LoginGate::markSuccess($gate['attemptId']);
            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => $password])->save();
            }
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            Audit::log('login_ok', $ipHash, $user->id);
            Log::info('[admin] login ok', ['user' => $user->id]);

            return redirect()->to('/admin')->withCookie(LoginGate::deviceCookie($request));
        } catch (Throwable $e) {
            Log::error('[admin] login error', ['code' => ErrorCode::of($e)]);

            return $this->form($email, self::MSG_ERROR, 500);
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user) {
            try {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                Audit::log('logout', ClientIp::hashFor($request), $user->id);
            } catch (Throwable $e) {
                Log::error('[admin] logout revoke failed', ['code' => ErrorCode::of($e)]);
            }
        }
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to('/admin/login')->with('flash', ['ok' => true, 'message' => 'Si odhlásený.']);
    }

    private function fail(mixed $email): Response
    {
        return $this->form($email, self::MSG_FAILED, 422);
    }

    private function form(mixed $email, string $message, int $status): Response
    {
        return response()->view('admin.login', [
            'email' => is_string($email) ? mb_substr($email, 0, 254) : '',
            'error' => $message,
        ], $status);
    }
}
