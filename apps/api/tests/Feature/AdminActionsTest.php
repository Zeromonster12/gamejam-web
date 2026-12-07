<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->actingAsAdmin();
    }

    private function seedTeam(int $members = 1, array $overrides = []): array
    {
        $payload = self::teamPayload($overrides, $members);
        $this->register($payload, '203.0.113.'.random_int(1, 250))->assertJson(['ok' => true]);
        $team = DB::table('teams')->where('name', $payload['teamName'])->first();

        return [$team, DB::table('participants')->where('team_id', $team->id)->orderByDesc('is_leader')->get()];
    }

    private function seedSolo(array $leader = [], array $overrides = []): object
    {
        $payload = self::soloPayload(['leader' => self::person($leader)] + $overrides);
        $this->register($payload, '203.0.113.'.random_int(1, 250))->assertJson(['ok' => true]);

        return DB::table('participants')->where('email', $payload['leader']['email'])->first();
    }

    private function assertFlash(TestResponse $res, bool $ok, ?string $message = null): TestResponse
    {
        $res->assertStatus(302);
        $flash = session('flash');
        $this->assertIsArray($flash);
        $this->assertSame($ok, $flash['ok'], $flash['message']);
        if ($message !== null) {
            $this->assertSame($message, $flash['message']);
        }

        return $res;
    }

    public function test_dashboard_zobrazi_timy_solistov_audit_a_lehotu(): void
    {
        [$team, $members] = $this->seedTeam(2, ['leader' => self::person(['allergies' => 'orechy', 'age' => 16,
            'guardianName' => 'Mama', 'guardianContact' => '+421900', 'guardianConsent' => true]), 'healthConsent' => true]);
        $solo = $this->seedSolo(['firstName' => 'Samuel']);
        $res = $this->get('/admin')->assertOk();
        $res->assertSee('Registrácia je', false)->assertSee('otvorená');
        $res->assertSee($team->name)->assertSee('Samuel');
        $res->assertSee('data-testid="stat-participants">4<', false);
        $res->assertSee('data-testid="stat-unassigned">1<', false);
        $res->assertSee('data-testid="stat-minors">1<', false);
        $res->assertSee('data-testid="stat-allergies">1<', false);
        $res->assertSee('do 12. 5. 2027');
        $res->assertSee('súhlas udelený vo formulári');
        $res->assertSee('name="participantIds[]" value="'.$solo->id.'"', false);
        $res->assertSee('action="/admin/participants/'.$members[1]->id.'/leader"', false);
        $res->assertDontSee('action="/admin/participants/'.$members[0]->id.'/leader"', false);
    }

    public function test_dashboard_escapuje_vstupy(): void
    {
        $this->seedTeam(1, ['teamName' => '<b>tim</b>', 'leader' => self::person(['firstName' => '<script>x</script>'])]);
        $this->get('/admin')->assertOk()
            ->assertDontSee('<script>x</script>', false)
            ->assertSee('&lt;script&gt;x&lt;/script&gt;', false)
            ->assertDontSee('<b>tim</b>', false);
    }

    public function test_prehlad_pocita_alergie_pokrytie_a_mladistvych(): void
    {
        $this->seedTeam(1, ['leader' => self::person(['allergies' => 'Orechy, laktóza', 'focus' => ['grafika']]), 'healthConsent' => true]);
        $this->seedSolo(['allergies' => 'orechy a gluten', 'age' => 15, 'guardianName' => 'Otec', 'guardianContact' => 'otec@example.com', 'guardianConsent' => true, 'focus' => ['zvuk-hudba']], ['healthConsent' => true]);
        $res = $this->get('/admin/prehlad')->assertOk();
        $res->assertSee('data-testid="ins-participants">3<', false);
        $res->assertSee('data-testid="ins-allergies">2<', false);
        $res->assertSee('data-testid="ins-minors">1<', false);
        $res->assertSeeInOrder(['orechy', '×2', 'gluten', '×1', 'laktóza', '×1'], false);
        $res->assertSee('Otec');
        $res->assertSee('data-testid="signups-7d">3<', false);
    }

    public function test_priradenie_solistu_a_limit_velkosti_timu(): void
    {
        [$team] = $this->seedTeam(3);
        $a = $this->seedSolo();
        $b = $this->seedSolo();
        $this->assertFlash($this->put("/admin/participants/{$a->id}/team", ['teamId' => $team->id]), true, "Hráč priradený do tímu „{$team->name}“.")
            ->assertRedirect("/admin#team-{$team->id}")->assertSessionHas('open', $team->id);
        $this->assertFlash($this->put("/admin/participants/{$b->id}/team", ['teamId' => $team->id]), false, "Tím „{$team->name}“ už má maximum 5 hráčov.")
            ->assertRedirect('/admin#solo');
        $this->assertFlash($this->put("/admin/participants/{$a->id}/team", ['teamId' => 'none']), true)->assertRedirect('/admin#solo');
        $this->assertNull(DB::table('participants')->where('id', $a->id)->value('team_id'));
        $this->assertFlash($this->put("/admin/participants/{$a->id}/team", ['teamId' => 'zly']), false, 'Vyber tím.');
        $this->assertSame(2, DB::table('admin_audit')->where('action', 'assign')->where('user_id', $this->admin->id)->count());
    }

    public function test_novy_tim_len_z_nepriradenych(): void
    {
        [, $members] = $this->seedTeam(1);
        $a = $this->seedSolo();
        $b = $this->seedSolo();
        $this->assertFlash($this->post('/admin/teams', ['name' => 'Zmes', 'participantIds' => [$a->id, $members[0]->id]]), false,
            'Niektorý z vybraných hráčov už je v tíme. Vyber len nepriradených hráčov a obnov stránku.');
        $this->assertFlash($this->post('/admin/teams', ['name' => 'Sólisti', 'participantIds' => [$a->id, $b->id, $a->id]]), true,
            'Tím „Sólisti“ vytvorený (2 hráči).');
        $team = DB::table('teams')->where('name', 'Sólisti')->first();
        $this->assertSame('admin', $team->origin);
        $this->assertSame(2, DB::table('participants')->where('team_id', $team->id)->count());
        $this->assertFlash($this->post('/admin/teams', ['name' => 'SÓLISTI', 'participantIds' => [$a->id]]), false, 'Tím s týmto názvom už existuje.');
        $this->assertFlash($this->post('/admin/teams', ['name' => 'Prázdny']), false, 'Vyber aspoň jedného hráča.');
    }

    public function test_premenovanie_poznamka_a_kapitan(): void
    {
        [$team, $members] = $this->seedTeam(1);
        [$other] = $this->seedTeam(1);
        $this->assertFlash($this->put("/admin/teams/{$team->id}/name", ['name' => ' Nové meno ']), true);
        $this->assertSame('Nové meno', DB::table('teams')->where('id', $team->id)->value('name'));
        $this->assertFlash($this->put("/admin/teams/{$team->id}/name", ['name' => 'Nové meno']), true, 'Tím premenovaný.');
        $this->assertFlash($this->put("/admin/teams/{$team->id}/name", ['name' => mb_strtoupper($other->name)]), false, 'Tím s týmto názvom už existuje.');
        $this->assertFlash($this->put("/admin/teams/{$team->id}/name", ['name' => "a\x01b"]), false, 'Názov tímu obsahuje nepovolené znaky');

        $this->assertFlash($this->put("/admin/teams/{$team->id}/notes", ['notes' => "  vegetariáni\r\n2 ks  "]), true);
        $this->assertSame("vegetariáni\n2 ks", DB::table('teams')->where('id', $team->id)->value('notes'));
        $this->assertFlash($this->put("/admin/teams/{$team->id}/notes", ['notes' => "vegetariáni\n2 ks"]), true, 'Poznámka uložená.');
        $this->assertFlash($this->put("/admin/teams/{$team->id}/notes", ['notes' => '']), true);
        $this->assertNull(DB::table('teams')->where('id', $team->id)->value('notes'));

        $this->assertFlash($this->post("/admin/participants/{$members[1]->id}/leader"), true)->assertRedirect("/admin#team-{$team->id}");
        $this->assertSame($members[1]->id, DB::table('participants')->where('team_id', $team->id)->where('is_leader', true)->value('id'));
        $this->assertSame(1, DB::table('participants')->where('team_id', $team->id)->where('is_leader', true)->count());

        $this->assertFlash($this->put('/admin/teams/00000000-0000-0000-0000-000000000000/name', ['name' => 'Nikto']), false, 'Tím neexistuje.');
        $this->put('/admin/teams/nie-uuid/name', ['name' => 'Nikto'])->assertNotFound();
    }

    public function test_zmazanie_hraca_a_timu_maze_aj_osirele_registracie(): void
    {
        $solo = $this->seedSolo();
        $this->assertFlash($this->delete("/admin/participants/{$solo->id}"), false, 'Potvrď zmazanie.');
        $this->assertFlash($this->delete("/admin/participants/{$solo->id}", ['confirm' => 'yes']), true);
        $this->assertDatabaseMissing('registrations', ['id' => $solo->registration_id]);

        [$t1, $m1] = $this->seedTeam(1);
        $this->assertFlash($this->delete("/admin/teams/{$t1->id}", ['members' => 'unassign', 'confirm' => 'yes']), true,
            'Tím zmazaný, členovia sú medzi nepriradenými.');
        $this->assertSame(2, DB::table('participants')->whereIn('id', $m1->pluck('id'))->whereNull('team_id')->where('is_leader', false)->count());

        [$t2, $m2] = $this->seedTeam(1);
        $this->assertFlash($this->delete("/admin/teams/{$t2->id}", ['members' => 'delete', 'confirm' => 'yes']), true);
        $this->assertSame(0, DB::table('participants')->whereIn('id', $m2->pluck('id'))->count());
        $this->assertDatabaseMissing('registrations', ['id' => $m2[0]->registration_id]);
    }

    public function test_csv_export_bom_oddelovac_a_ochrana_proti_vzorcom(): void
    {
        $this->seedTeam(1, [
            'teamName' => '=Zlý tím',
            'leader' => self::person(['firstName' => '@SUM(A1)', 'lastName' => 'X,=1+1', 'allergies' => "orechy\t=1+1", 'age' => 16,
                'guardianName' => 'Mama', 'guardianContact' => '+421900', 'guardianConsent' => true]),
            'healthConsent' => true,
        ]);
        $this->seedSolo(['lastName' => 'Sólista']);

        $res = $this->get('/admin/export')->assertOk();
        $this->assertStringStartsWith('text/csv', $res->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/attachment; filename="gamejam-hraci-\d{4}-\d{2}-\d{2}\.csv"/', $res->headers->get('Content-Disposition'));
        $csv = $res->getContent();
        $this->assertStringStartsWith("\u{FEFF}Tím;Kapitán;Prihlásenie;Meno;", $csv);
        $lines = explode("\r\n", trim($csv));
        $this->assertCount(4, $lines);
        $this->assertStringStartsWith("'=Zlý tím;áno;tím;'@SUM(A1);\"X,'=1+1\"", $lines[1]);
        $this->assertStringContainsString(';orechy =1+1;', $lines[1]);
        $this->assertStringContainsString(";Mama;'+421900;áno;", $lines[1]);
        $this->assertStringStartsWith('(nepriradený);nie;sólo;', $lines[3]);
        foreach ([';', ',', "\t"] as $sep) {
            foreach (array_slice($lines, 1) as $line) {
                foreach (explode($sep, $line) as $field) {
                    $this->assertDoesNotMatchRegularExpression('/^\s*"?[=+\-@]/', $field, "pole „{$field}“ pri delení podľa ".json_encode($sep));
                }
            }
        }
        $this->assertDatabaseHas('admin_audit', ['action' => 'export', 'user_id' => $this->admin->id]);

        $diet = $this->get('/admin/export?type=diet')->assertOk()->getContent();
        $this->assertCount(2, explode("\r\n", trim($diet)));
        $this->assertStringContainsString('Alergie / strava', $diet);
        $this->assertDatabaseHas('admin_audit', ['action' => 'export_diet']);
    }

    public function test_wipe_vyzaduje_presny_text_a_audit_ostava(): void
    {
        $this->seedTeam(1);
        $this->assertFlash($this->post('/admin/wipe', ['confirmText' => 'vymazať']), false, 'Pre potvrdenie napíš presne VYMAZAŤ.');
        $this->assertDatabaseCount('participants', 2);
        $this->assertFlash($this->post('/admin/wipe', ['confirmText' => 'VYMAZAŤ']), true);
        foreach (['participants', 'teams', 'registrations', 'registration_attempts', 'login_attempts'] as $t) {
            $this->assertDatabaseCount($t, 0);
        }
        $this->assertDatabaseHas('admin_audit', ['action' => 'wipe', 'user_id' => $this->admin->id]);
    }

    public function test_audit_na_dashboarde_ma_meno_organizatora_a_skrateny_odtlacok(): void
    {
        $solo = $this->seedSolo();
        $this->assertFlash($this->put("/admin/participants/{$solo->id}/team", ['teamId' => 'none']), true);
        $res = $this->followingRedirects()->get('/admin')->assertOk();
        $res->assertSee('data-action="assign"', false)->assertSee('Presun / priradenie hráča')->assertSee('Organizátor');
        $this->assertMatchesRegularExpression('#<td class="muted">[A-Za-z0-9_-]{8}</td>#', $res->getContent());
    }
}
