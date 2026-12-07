<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    private static int $uid = 0;

    protected const ADMIN_PASSWORD = 'test-heslo-organizatora';

    protected static function uid(): string
    {
        return base_convert((string) hrtime(true), 10, 36).(++self::$uid);
    }

    protected static function formToken(int $ageMs = 15_000, ?string $secret = null): string
    {
        $ts = (string) ((int) floor(microtime(true) * 1000) - $ageMs);
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', "form:v1:{$ts}", $secret ?? config('gamejam.form_token_secret'), true)), '+/', '-_'), '=');

        return "v1.{$ts}.{$sig}";
    }

    protected static function person(array $overrides = []): array
    {
        return array_merge([
            'firstName' => 'Janko',
            'lastName' => 'Hráč',
            'email' => 'hrac.'.self::uid().'@example.com',
            'age' => 20,
            'schoolType' => 'vs',
            'schoolName' => 'UKF Nitra',
            'focus' => ['programovanie'],
        ], $overrides);
    }

    protected static function teamPayload(array $overrides = [], int $members = 1): array
    {
        return array_merge([
            'mode' => 'team',
            'teamName' => 'Tím '.self::uid(),
            'leader' => self::person(),
            'members' => array_map(fn () => self::person(['firstName' => 'Člen']), range(1, $members)),
            'gdprConsent' => true,
            'website' => '',
            'formToken' => self::formToken(),
        ], $overrides);
    }

    protected static function soloPayload(array $overrides = []): array
    {
        return array_merge([
            'mode' => 'solo',
            'leader' => self::person(['firstName' => 'Sólo']),
            'gdprConsent' => true,
            'website' => '',
            'formToken' => self::formToken(),
        ], $overrides);
    }

    protected function register(array $payload, string $ip = '203.0.113.10'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/registrations', $payload);
    }

    protected function fromSite(): static
    {
        return $this->withHeaders(['Referer' => 'http://localhost/admin', 'Accept' => 'application/json']);
    }

    protected function createAdmin(string $email = 'org@example.com', string $name = 'Organizátor'): User
    {
        return User::query()->forceCreate(['name' => $name, 'email' => $email, 'password' => self::ADMIN_PASSWORD]);
    }

    protected function actingAsAdmin(?User $user = null): User
    {
        $user ??= $this->createAdmin();
        $this->fromSite()->actingAs($user, 'web');

        return $user;
    }
}
