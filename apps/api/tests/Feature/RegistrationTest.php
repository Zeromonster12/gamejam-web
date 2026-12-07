<?php

namespace Tests\Feature;

use App\Http\Controllers\RegistrationController;
use App\Support\ClientIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const MSG_RETRY = 'Odoslanie sa nepodarilo. Počkaj chvíľu, obnov stránku a skús to znova.';

    private const MSG_RATE = 'Z tohto pripojenia prišlo priveľa registrácií. Skús to znova neskôr alebo nám napíš.';

    public function test_stav_registracie_vydava_token_a_nenastavuje_cookies(): void
    {
        $res = $this->getJson('/api/registration')->assertOk()->assertJson(['open' => true]);
        $this->assertMatchesRegularExpression('/^v1\.\d+\.[A-Za-z0-9_-]{43}$/', $res->json('formToken'));
        $this->assertSame([], $res->headers->getCookies());
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
    }

    public function test_ziadne_cors_hlavicky_pre_cudzi_origin(): void
    {
        $get = $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/registration');
        $this->assertFalse($get->headers->has('Access-Control-Allow-Origin'));
        $preflight = $this->call('OPTIONS', '/api/registrations', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
        ]);
        $this->assertFalse($preflight->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_uzavreta_registracia(): void
    {
        config(['gamejam.registration_open' => false]);
        $this->getJson('/api/registration')->assertJson(['open' => false, 'formToken' => null]);
        $this->register(self::soloPayload())->assertJson(['ok' => false, 'error' => 'Registrácia je momentálne uzavretá.']);
        $this->assertDatabaseCount('participants', 0);
    }

    public function test_uspesna_timova_registracia_ulozi_udaje(): void
    {
        $payload = self::teamPayload([
            'leader' => self::person(['firstName' => '  Ema ', 'email' => 'Ema.Velka@Example.COM', 'focus' => ['grafika', 'grafika', 'zvuk-hudba'], 'allergies' => 'orechy']),
            'members' => [
                self::person(['age' => 15, 'email' => 'Mlady.Hrac@Example.com', 'guardianName' => 'Mama', 'guardianContact' => '0900 000 000', 'guardianConsent' => true]),
                self::person(['age' => '19', 'guardianName' => 'Nemá sa uložiť']),
            ],
            'healthConsent' => true,
        ]);
        $res = $this->register($payload)->assertOk();
        $res->assertExactJson(['ok' => true, 'mode' => 'team', 'teamName' => $payload['teamName'], 'firstName' => 'Ema']);
        $this->assertSame([], $res->headers->getCookies());

        $team = DB::table('teams')->where('name', $payload['teamName'])->first();
        $this->assertSame('registration', $team->origin);
        $people = DB::table('participants')->where('team_id', $team->id)->orderBy('created_at')->orderByDesc('is_leader')->get();
        $this->assertCount(3, $people);
        $leader = $people->firstWhere('is_leader', true);
        $this->assertSame('ema.velka@example.com', $leader->email);
        $this->assertSame(['grafika', 'zvuk-hudba'], json_decode($leader->focus, true));
        $minor = $people->firstWhere('age', 15);
        $this->assertSame('mlady.hrac@example.com', $minor->email);
        $this->assertSame('Mama', $minor->guardian_name);
        $this->assertTrue((bool) $minor->guardian_consent);
        $adult = $people->firstWhere('age', 19);
        $this->assertNull($adult->guardian_name);

        $reg = DB::table('registrations')->first();
        $this->assertNotNull($reg->health_consent_at);
        $this->assertSame('2027-01', $reg->consent_version);
        $this->assertSame(ClientIp::hash('203.0.113.10'), $reg->ip_hash);
    }

    public function test_uspesna_solo_registracia(): void
    {
        $this->register(self::soloPayload())->assertExactJson(['ok' => true, 'mode' => 'solo', 'firstName' => 'Sólo']);
        $p = DB::table('participants')->first();
        $this->assertNull($p->team_id);
        $this->assertFalse((bool) $p->is_leader);
        $this->assertSame('solo', $p->origin);
    }

    public function test_validacne_chyby_maju_rovnake_kluce_a_hlasky_ako_web(): void
    {
        $res = $this->register(self::teamPayload([
            'teamName' => 'x',
            'leader' => ['firstName' => '', 'age' => 10, 'email' => 'zly'],
            'members' => [],
        ]));
        $res->assertJson(['ok' => false, 'error' => 'Skontroluj zvýraznené polia.', 'fieldErrors' => [
            'teamName' => 'Názov tímu: aspoň 2 znaky',
            'leader.firstName' => 'Meno: povinné pole',
            'leader.email' => 'Zadaj platný e-mail',
            'leader.age' => 'Vek: minimálne 12 rokov',
            'leader.schoolType' => 'Vyber typ školy',
            'leader.focus' => 'Vyber aspoň jedno zameranie',
            'members' => 'Tím musí mať aspoň 2 členov (vrátane teba)',
        ]]);
        $this->assertDatabaseCount('participants', 0);
    }

    public function test_mladistvy_bez_suhlasu_zastupcu(): void
    {
        $this->register(self::teamPayload(['members' => [self::person(['age' => 16])]]))
            ->assertJsonPath('fieldErrors', [
                'members.0.guardianName' => 'Pri veku pod 18 rokov vyplň meno zákonného zástupcu',
                'members.0.guardianContact' => 'Pri veku pod 18 rokov vyplň kontakt (telefón alebo e-mail) na zákonného zástupcu',
                'members.0.guardianConsent' => 'Zákonný zástupca musí s účasťou súhlasiť',
            ]);
    }

    public function test_alergie_bez_suhlasu_so_zdravotnymi_udajmi(): void
    {
        $this->register(self::soloPayload(['leader' => self::person(['allergies' => 'laktóza'])]))
            ->assertJsonPath('fieldErrors.healthConsent', 'Ak uvádzaš alergie, potrebujeme výslovný súhlas so spracovaním týchto údajov');
    }

    public function test_email_je_povinny_aj_pre_clenov_timu(): void
    {
        foreach (['', '   ', null] as $empty) {
            $this->register(self::teamPayload(['members' => [self::person(['email' => $empty])]]))
                ->assertJson(['ok' => false, 'fieldErrors' => ['members.0.email' => 'E-mail: povinné pole']]);
        }
        $this->assertDatabaseCount('participants', 0);
    }

    public function test_clen_nemoze_byt_v_dvoch_timoch(): void
    {
        $member = self::person();
        $this->register(self::teamPayload(['members' => [$member]]))->assertJson(['ok' => true]);
        $this->register(self::teamPayload(['members' => [self::person(['firstName' => $member['firstName'], 'email' => $member['email']])]]))
            ->assertExactJson(['ok' => false, 'error' => RegistrationController::MSG_DUP_EMAIL]);
        $this->assertDatabaseCount('teams', 1);
    }

    public function test_rovnake_emaily_v_time(): void
    {
        $leader = self::person();
        $this->register(self::teamPayload(['leader' => $leader, 'members' => [self::person(['email' => strtoupper($leader['email'])])]]))
            ->assertJsonPath('fieldErrors.members', 'Každý člen tímu musí mať iný e-mail');
    }

    public function test_riadiace_znaky_a_dlzky(): void
    {
        $this->register(self::soloPayload(['leader' => self::person(['lastName' => "Zlý\x07", 'schoolName' => str_repeat('a', 121)])]))
            ->assertJsonPath('fieldErrors', [
                'leader.lastName' => 'Priezvisko: obsahuje nepovolené znaky',
                'leader.schoolName' => 'Škola: najviac 120 znakov',
            ]);
    }

    public function test_duplicitny_email_a_nazov_timu_bez_ohladu_na_velkost_pismen(): void
    {
        $first = self::teamPayload();
        $this->register($first)->assertJson(['ok' => true]);

        $dup = $this->register(self::teamPayload([
            'teamName' => mb_strtoupper($first['teamName']),
            'members' => [self::person(['email' => strtoupper($first['leader']['email'])])],
        ]));
        $dup->assertExactJson(['ok' => false, 'error' => RegistrationController::MSG_DUP_EMAIL]);
        $this->assertStringNotContainsString('email', $dup->getContent());

        $this->register(self::teamPayload(['teamName' => mb_strtoupper($first['teamName'])]))
            ->assertJson(['ok' => false, 'fieldErrors' => ['teamName' => 'Tím s týmto názvom už existuje']]);
        $this->assertDatabaseCount('teams', 1);
    }

    public function test_duplicitny_email_nerozlisuje_ktory_e_mail(): void
    {
        $first = self::soloPayload();
        $this->register($first)->assertJson(['ok' => true]);

        $asLeader = $this->register(self::teamPayload(['leader' => self::person(['email' => $first['leader']['email']])]));
        $asMember = $this->register(self::teamPayload(['members' => [self::person(['email' => $first['leader']['email']])]]));
        $this->assertSame($asLeader->json(), $asMember->json());
        $this->assertArrayNotHasKey('fieldErrors', $asLeader->json());
    }

    public function test_registracia_vyzaduje_json(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->call('POST', '/api/registrations', [], [], [], ['CONTENT_TYPE' => 'text/plain'], json_encode(self::soloPayload()))
            ->assertJson(['ok' => false, 'error' => RegistrationController::MSG_INVALID]);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_jednoriadkove_polia_odmietnu_zalomenie_riadku(): void
    {
        foreach (["Zlý\nriadok", "Zlý\rriadok", "Zlý\u{2028}riadok"] as $bad) {
            $this->register(self::soloPayload(['leader' => self::person(['lastName' => $bad])]))
                ->assertJsonPath('fieldErrors', ['leader.lastName' => 'Priezvisko: obsahuje nepovolené znaky']);
        }
        $this->register(self::teamPayload(['teamName' => "Tím\nKlik sem"]))
            ->assertJsonPath('fieldErrors.teamName', 'Názov tímu: obsahuje nepovolené znaky');
        $this->register(self::soloPayload(['leader' => self::person(['age' => 15, 'guardianName' => "Mama\nX", 'guardianContact' => '0900 000 000', 'guardianConsent' => true])]))
            ->assertJsonPath('fieldErrors', ['leader.guardianName' => 'Meno zákonného zástupcu: obsahuje nepovolené znaky']);
        $this->register(self::soloPayload(['leader' => self::person(['allergies' => "orechy\nlaktóza"]), 'healthConsent' => true]))
            ->assertJson(['ok' => true]);
        $this->register(self::soloPayload(['leader' => self::person(['lastName' => "\u{2028}\u{00A0}Novák\u{FEFF}"])]))
            ->assertJson(['ok' => true]);
        $this->assertDatabaseHas('participants', ['last_name' => 'Novák']);
    }

    public function test_zdielany_rozsah_ip_nema_prisny_limit(): void
    {
        config(['gamejam.shared_client_ranges' => ['198.51.100.0/24']]);
        for ($i = 0; $i < 7; $i++) {
            $this->register(self::soloPayload(), '198.51.100.9')->assertJson(['ok' => true]);
        }
        for ($i = 0; $i < 5; $i++) {
            $this->register(self::soloPayload(), '203.0.113.77')->assertJson(['ok' => true]);
        }
        $this->register(self::soloPayload(), '203.0.113.77')->assertJson(['ok' => false]);
    }

    public function test_honeypot_predstiera_uspech_a_nic_neulozi(): void
    {
        $this->register(self::teamPayload(['website' => 'http://spam', 'teamName' => 'Bot tím']))
            ->assertExactJson(['ok' => true, 'mode' => 'team', 'teamName' => 'Bot tím', 'firstName' => 'Janko']);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_token_formulara(): void
    {
        foreach ([
            'príliš rýchlo' => self::formToken(500),
            'z budúcnosti' => self::formToken(-60_000),
            'starý' => self::formToken(25 * 3600 * 1000),
            'podvrhnutý' => self::formToken(15_000, 'iny-kluc-0123456789abcdef'),
            'nezmysel' => 'v1.abc.def',
        ] as $case => $token) {
            $this->register(self::soloPayload(['formToken' => $token]))
                ->assertExactJson(['ok' => false, 'error' => self::MSG_RETRY]);
        }
        $this->register(self::soloPayload(['formToken' => null]))->assertExactJson(['ok' => false, 'error' => self::MSG_RETRY]);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_neplatny_vstup_nevracia_interne_detaily(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->call('POST', '/api/registrations', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"mode":')
            ->assertExactJson(['ok' => false, 'error' => 'Skontroluj zvýraznené polia.']);
        $this->register(['mode' => 'team', 'leader' => 'x', 'members' => 'y'])->assertJson(['ok' => false]);
    }

    public function test_limit_5_uspesnych_registracii_za_hodinu_z_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(self::soloPayload(), '198.51.100.7')->assertJson(['ok' => true]);
        }
        $this->register(self::soloPayload(), '198.51.100.7')->assertExactJson(['ok' => false, 'error' => self::MSG_RATE]);
        $this->register(self::soloPayload(), '198.51.100.8')->assertJson(['ok' => true]);
    }

    public function test_limit_20_pokusov_aj_neuspesnych(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->register(['mode' => 'solo', 'formToken' => self::formToken()], '198.51.100.9')
                ->assertJson(['ok' => false, 'error' => 'Skontroluj zvýraznené polia.']);
        }
        $this->register(self::soloPayload(), '198.51.100.9')->assertExactJson(['ok' => false, 'error' => self::MSG_RATE]);
    }

    public function test_ipv6_z_jedneho_64_zdielaju_limit(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->register(self::soloPayload(), "2001:db8:1:2::{$i}")->assertJson(['ok' => true]);
        }
        $this->register(self::soloPayload(), '2001:db8:1:2:ffff::1')->assertJson(['ok' => false, 'error' => self::MSG_RATE]);
        $this->register(self::soloPayload(), '2001:db8:1:3::1')->assertJson(['ok' => true]);
    }

    public function test_x_forwarded_for_plati_len_od_proxy_z_docker_siete(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(['X-Forwarded-For' => "192.0.2.{$i}"])->register(self::soloPayload(), '198.51.100.50')->assertJson(['ok' => true]);
        }
        $this->withHeaders(['X-Forwarded-For' => '192.0.2.99'])->register(self::soloPayload(), '198.51.100.50')
            ->assertJson(['ok' => false, 'error' => self::MSG_RATE]);

        $this->withHeaders(['X-Forwarded-For' => '192.0.2.200'])->register(self::soloPayload(), '172.18.0.5')->assertJson(['ok' => true]);
        $this->assertSame(1, DB::table('registrations')->where('ip_hash', ClientIp::hash('192.0.2.200'))->count());
    }
}
