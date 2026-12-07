<?php

namespace Tests\Feature;

use App\Support\ClientIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    private const MSG_FAILED = 'Prihlásenie zlyhalo. Skontroluj e-mail a heslo, prípadne to skús znova o 15 minút.';

    private function login(string $password, string $ip = '198.51.100.20', array $cookies = [], string $email = 'org@example.com'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withCookies($cookies)
            ->post('/admin/login', ['email' => $email, 'password' => $password]);
    }

    private function fresh(string $ip = '198.51.100.90'): static
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store');

        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    public function test_bez_prihlasenia_presmeruje_na_login(): void
    {
        foreach (['/admin', '/admin/prehlad', '/admin/export'] as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
        $this->post('/admin/wipe', ['confirmText' => 'VYMAZAŤ'])->assertRedirect('/admin/login');
        $this->get('/api/admin/overview')->assertNotFound();
    }

    public function test_login_stranka_ma_csp_s_nonce_a_noindex(): void
    {
        $res = $this->get('/admin/login')->assertOk()->assertSee('Admin login');
        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'nonce-[A-Za-z0-9_-]+'/", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        preg_match("/'nonce-([A-Za-z0-9_-]+)'/", $csp, $m);
        $this->assertStringContainsString('<script nonce="'.$m[1].'">', $res->getContent());
        $this->assertSame('noindex, nofollow', $res->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
    }

    public function test_uspesne_prihlasenie_session_cookie_zariadenie_a_audit(): void
    {
        $user = $this->createAdmin();
        $res = $this->login(self::ADMIN_PASSWORD, email: 'ORG@Example.com')->assertRedirect('/admin');

        $device = $res->getCookie('__Host-gj_device');
        $this->assertNotNull($device);
        $this->assertTrue($device->isHttpOnly());
        $this->assertTrue($device->isSecure());
        $this->assertSame('strict', $device->getSameSite());
        $session = $res->getCookie('__Host-gj_session', false);
        $this->assertNotNull($session);
        $this->assertSame('strict', $session->getSameSite());
        $this->assertTrue($session->isHttpOnly());

        $this->assertDatabaseHas('admin_audit', ['action' => 'login_ok', 'user_id' => $user->id, 'ip_hash' => ClientIp::hash('198.51.100.20')]);
        $this->assertDatabaseHas('login_attempts', ['success' => true]);
        $session = DB::table('sessions')->where('user_id', $user->id)->first();
        $this->assertNotNull($session);
        $this->assertNull($session->ip_address);
        $this->assertNull($session->user_agent);

        $this->get('/admin')->assertOk()->assertSee('Admin panel');
        $this->get('/admin/login')->assertRedirect('/admin');
    }

    public function test_zle_heslo_a_neexistujuci_ucet_maju_rovnaku_hlasku(): void
    {
        $this->createAdmin();
        $this->login('zle-heslo')->assertStatus(422)->assertSee(self::MSG_FAILED)->assertSee('value="org@example.com"', false);
        $this->login(self::ADMIN_PASSWORD, email: 'nikto@example.com')->assertStatus(422)->assertSee(self::MSG_FAILED);
        $this->assertSame(2, DB::table('admin_audit')->where('action', 'login_fail')->whereNull('user_id')->count());
    }

    public function test_zamok_po_5_neuspechoch_aj_so_spravnym_heslom(): void
    {
        $this->createAdmin();
        for ($i = 0; $i < 5; $i++) {
            $this->login("zle-{$i}")->assertStatus(422);
        }
        $this->login(self::ADMIN_PASSWORD)->assertStatus(422)->assertSee(self::MSG_FAILED);
        $this->assertDatabaseHas('admin_audit', ['action' => 'login_fail_locked']);
        $this->login(self::ADMIN_PASSWORD, '198.51.100.21')->assertRedirect('/admin');
    }

    public function test_zamknute_pokusy_sa_do_auditu_zapisu_raz_za_okno(): void
    {
        $this->createAdmin();
        for ($i = 0; $i < 12; $i++) {
            $this->login('zle');
        }
        $this->assertSame(1, DB::table('admin_audit')->where('action', 'login_fail_locked')->count());
        $this->assertSame(5, DB::table('login_attempts')->count());
    }

    public function test_globalna_brzda_neblokuje_vlakno_a_vrati_429(): void
    {
        Cache::setDefaultDriver('database');
        $this->createAdmin();
        $device = $this->login(self::ADMIN_PASSWORD, '198.51.100.40')->assertRedirect('/admin')->getCookie('__Host-gj_device')->getValue();
        DB::table('login_attempts')->insert(array_map(
            fn ($i) => ['id' => sprintf('00000000-0000-0000-0000-%012d', $i), 'ip_hash' => "flood-{$i}", 'success' => false, 'created_at' => now()],
            range(1, 60),
        ));

        $started = microtime(true);
        $this->login('zle', '198.51.100.41')->assertStatus(422);
        $this->login('zle', '198.51.100.41')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertLessThan(2.0, microtime(true) - $started);

        $this->login(self::ADMIN_PASSWORD, '198.51.100.42')->assertRedirect('/admin');

        $this->login(self::ADMIN_PASSWORD, '198.51.100.43', ['__Host-gj_device' => $device])->assertRedirect('/admin');
    }

    public function test_admin_ma_limit_pred_session_a_ipv6_po_64(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->fresh('2001:db8:5:5::'.dechex($i + 1))->get('/admin/login')->assertOk();
        }
        $rows = DB::table('sessions')->count();
        $this->fresh('2001:db8:5:5::ffff')->get('/admin/login')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame($rows, DB::table('sessions')->count());
        $this->fresh('2001:db8:5:6::1')->get('/admin/login')->assertOk();
    }

    public function test_zapamatane_zariadenie_ma_vlastny_limit(): void
    {
        $this->createAdmin();
        $device = $this->login(self::ADMIN_PASSWORD, '198.51.100.70')->assertRedirect('/admin')->getCookie('__Host-gj_device')->getValue();
        for ($i = 0; $i < 120; $i++) {
            $this->fresh('198.51.100.70')->get('/admin/login');
        }
        $this->fresh('198.51.100.70')->get('/admin/login')->assertStatus(429);
        $this->login(self::ADMIN_PASSWORD, '198.51.100.70', ['__Host-gj_device' => $device])->assertRedirect('/admin');
        $this->fresh('198.51.100.70')
            ->withUnencryptedCookies(['__Host-gj_device' => str_repeat('b', 32)])
            ->get('/admin/login')->assertStatus(429);
    }

    public function test_zapamatane_zariadenie_nezamkne_utocnik_z_rovnakej_ip(): void
    {
        $this->createAdmin();
        $device = $this->login(self::ADMIN_PASSWORD, '198.51.100.30')->assertRedirect('/admin')->getCookie('__Host-gj_device')->getValue();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $device);

        for ($i = 0; $i < 6; $i++) {
            $this->login('zle', '198.51.100.30');
        }
        $this->login(self::ADMIN_PASSWORD, '198.51.100.30')->assertStatus(422);
        $this->login(self::ADMIN_PASSWORD, '198.51.100.30', ['__Host-gj_device' => $device])->assertRedirect('/admin');
        $this->fresh('198.51.100.30')
            ->withUnencryptedCookies(['__Host-gj_device' => str_repeat('a', 32)])
            ->post('/admin/login', ['email' => 'org@example.com', 'password' => self::ADMIN_PASSWORD])
            ->assertStatus(422);
    }

    public function test_odhlasenie_zneplatni_vsetky_sessions_organizatora(): void
    {
        $user = $this->createAdmin();
        $other = $this->createAdmin('iny@example.com', 'Iný');
        foreach ([[$user->id, 'a'], [$user->id, 'b'], [$other->id, 'c']] as [$uid, $id]) {
            DB::table('sessions')->insert(['id' => str_repeat($id, 40), 'user_id' => $uid, 'payload' => '', 'last_activity' => time()]);
        }

        $this->actingAsAdmin($user);
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
        $this->assertDatabaseHas('admin_audit', ['action' => 'logout', 'user_id' => $user->id]);
    }

    public function test_prikaz_admin_create_vytvori_ucet_a_zmeni_heslo(): void
    {
        $pw = 'nove-dlhe-heslo-123';
        $this->artisan('admin:create', ['email' => 'Nova@Example.com', '--name' => 'Nová'])
            ->expectsQuestion('Heslo (aspoň 12 znakov)', $pw)
            ->expectsQuestion('Heslo znova', $pw)
            ->assertExitCode(0);
        $this->assertDatabaseHas('users', ['email' => 'nova@example.com', 'name' => 'Nová']);
        $this->login($pw, email: 'nova@example.com')->assertRedirect('/admin');

        $this->artisan('admin:create', ['email' => 'kratke@example.com'])
            ->expectsQuestion('Heslo (aspoň 12 znakov)', 'kratke')
            ->assertExitCode(1);

        $this->artisan('admin:create', ['email' => 'nova@example.com'])
            ->expectsQuestion('Heslo (aspoň 12 znakov)', 'uplne-ine-heslo-456')
            ->expectsQuestion('Heslo znova', 'uplne-ine-heslo-456')
            ->assertExitCode(0);
        $this->assertSame(0, DB::table('sessions')->whereNotNull('user_id')->count());
        $this->login($pw, '198.51.100.40', email: 'nova@example.com')->assertStatus(422);
    }
}
