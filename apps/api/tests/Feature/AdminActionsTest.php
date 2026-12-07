<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    private function seedSolo(array $leader = []): object
    {
        $payload = self::soloPayload(['leader' => self::person($leader)]);
        $this->register($payload, '203.0.113.'.random_int(1, 250))->assertJson(['ok' => true]);

        return DB::table('participants')->where('email', $payload['leader']['email'])->first();
    }

    public function test_overview_vracia_timy_hracov_audit_a_lehotu(): void
    {
        [$team] = $this->seedTeam(2);
        $this->seedSolo();
        $res = $this->getJson('/api/admin/overview')->assertOk();
        $res->assertJsonPath('registrationOpen', true);
        $res->assertJsonPath('teams.0.name', $team->name);
        $res->assertJsonCount(4, 'participants');
        $res->assertJsonStructure(['retention' => ['deadline', 'over'], 'audit' => ['actions', 'failures', 'failedLast24h' => ['attempts', 'sources']]]);
        $p = $res->json('participants.0');
        $this->assertSame(['id', 'teamId', 'origin', 'isLeader', 'firstName', 'lastName', 'email', 'age', 'schoolType', 'schoolName', 'focus', 'focusNote', 'allergies', 'guardianName', 'guardianContact', 'guardianConsent', 'createdAt'], array_keys($p));
        $this->assertIsArray($p['focus']);
        $this->assertSame('2027-05-12T17:00:00.000Z', $res->json('retention.deadline'));
    }

    public function test_priradenie_solistu_a_limit_velkosti_timu(): void
    {
        [$team] = $this->seedTeam(3);
        $a = $this->seedSolo();
        $b = $this->seedSolo();
        $this->putJson("/api/admin/participants/{$a->id}/team", ['teamId' => $team->id])
            ->assertOk()->assertJson(['ok' => true, 'message' => "Hráč priradený do tímu „{$team->name}“."]);
        $this->putJson("/api/admin/participants/{$b->id}/team", ['teamId' => $team->id])
            ->assertStatus(422)->assertJson(['ok' => false, 'message' => "Tím „{$team->name}“ už má maximum 5 hráčov."]);
        $this->putJson("/api/admin/participants/{$a->id}/team", ['teamId' => 'none'])->assertOk();
        $this->assertNull(DB::table('participants')->where('id', $a->id)->value('team_id'));
        $this->putJson("/api/admin/participants/{$a->id}/team", ['teamId' => 'zly'])->assertStatus(422)->assertJson(['message' => 'Vyber tím.']);
        $this->assertSame(2, DB::table('admin_audit')->where('action', 'assign')->where('user_id', $this->admin->id)->count());
    }

    public function test_novy_tim_len_z_nepriradenych(): void
    {
        [, $members] = $this->seedTeam(1);
        $a = $this->seedSolo();
        $b = $this->seedSolo();
        $this->postJson('/api/admin/teams', ['name' => 'Zmes', 'participantIds' => [$a->id, $members[0]->id]])
            ->assertStatus(422)->assertJson(['message' => 'Niektorý z vybraných hráčov už je v tíme. Vyber len nepriradených hráčov a obnov stránku.']);
        $this->postJson('/api/admin/teams', ['name' => 'Sólisti', 'participantIds' => [$a->id, $b->id, $a->id]])
            ->assertOk()->assertJson(['message' => 'Tím „Sólisti“ vytvorený (2 hráči).']);
        $team = DB::table('teams')->where('name', 'Sólisti')->first();
        $this->assertSame('admin', $team->origin);
        $this->assertSame(2, DB::table('participants')->where('team_id', $team->id)->count());
        $this->postJson('/api/admin/teams', ['name' => 'SÓLISTI', 'participantIds' => [$a->id]])
            ->assertStatus(422)->assertJson(['message' => 'Tím s týmto názvom už existuje.']);
        $this->postJson('/api/admin/teams', ['name' => 'Prázdny', 'participantIds' => []])->assertJson(['message' => 'Vyber aspoň jedného hráča.']);
    }

    public function test_premenovanie_poznamka_a_kapitan(): void
    {
        [$team, $members] = $this->seedTeam(1);
        [$other] = $this->seedTeam(1);
        $this->putJson("/api/admin/teams/{$team->id}/name", ['name' => ' Nové meno '])->assertOk();
        $this->assertSame('Nové meno', DB::table('teams')->where('id', $team->id)->value('name'));
        $this->putJson("/api/admin/teams/{$team->id}/name", ['name' => mb_strtoupper($other->name)])
            ->assertStatus(422)->assertJson(['message' => 'Tím s týmto názvom už existuje.']);
        $this->putJson("/api/admin/teams/{$team->id}/name", ['name' => "a\x01b"])->assertJson(['message' => 'Názov tímu obsahuje nepovolené znaky']);

        $this->putJson("/api/admin/teams/{$team->id}/notes", ['notes' => '  vegetariáni  '])->assertOk();
        $this->assertSame('vegetariáni', DB::table('teams')->where('id', $team->id)->value('notes'));
        $this->putJson("/api/admin/teams/{$team->id}/notes", ['notes' => ''])->assertOk();
        $this->assertNull(DB::table('teams')->where('id', $team->id)->value('notes'));

        $this->postJson("/api/admin/participants/{$members[1]->id}/leader")->assertOk();
        $this->assertSame($members[1]->id, DB::table('participants')->where('team_id', $team->id)->where('is_leader', true)->value('id'));
        $this->assertSame(1, DB::table('participants')->where('team_id', $team->id)->where('is_leader', true)->count());

        $this->putJson('/api/admin/teams/00000000-0000-0000-0000-000000000000/name', ['name' => 'Nikto'])->assertJson(['message' => 'Tím neexistuje.']);
        $this->putJson('/api/admin/teams/nie-uuid/name', ['name' => 'Nikto'])->assertNotFound();
    }

    public function test_zmazanie_hraca_a_timu_maze_aj_osirele_registracie(): void
    {
        $solo = $this->seedSolo();
        $this->deleteJson("/api/admin/participants/{$solo->id}")->assertStatus(422)->assertJson(['message' => 'Potvrď zmazanie.']);
        $this->deleteJson("/api/admin/participants/{$solo->id}", ['confirm' => 'yes'])->assertOk();
        $this->assertDatabaseMissing('registrations', ['id' => $solo->registration_id]);

        [$t1, $m1] = $this->seedTeam(1);
        $this->deleteJson("/api/admin/teams/{$t1->id}", ['members' => 'unassign', 'confirm' => 'yes'])->assertOk()
            ->assertJson(['message' => 'Tím zmazaný, členovia sú medzi nepriradenými.']);
        $this->assertSame(2, DB::table('participants')->whereIn('id', $m1->pluck('id'))->whereNull('team_id')->where('is_leader', false)->count());

        [$t2, $m2] = $this->seedTeam(1);
        $this->deleteJson("/api/admin/teams/{$t2->id}", ['members' => 'delete', 'confirm' => 'yes'])->assertOk();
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

        $res = $this->get('/api/admin/export')->assertOk();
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

        $diet = $this->get('/api/admin/export?type=diet')->assertOk()->getContent();
        $this->assertCount(2, explode("\r\n", trim($diet)));
        $this->assertStringContainsString('Alergie / strava', $diet);
        $this->assertDatabaseHas('admin_audit', ['action' => 'export_diet']);
    }

    public function test_wipe_vyzaduje_presny_text_a_audit_ostava(): void
    {
        $this->seedTeam(1);
        $this->postJson('/api/admin/wipe', ['confirmText' => 'vymazať'])->assertStatus(422)
            ->assertJson(['message' => 'Pre potvrdenie napíš presne VYMAZAŤ.']);
        $this->assertDatabaseCount('participants', 2);
        $this->postJson('/api/admin/wipe', ['confirmText' => 'VYMAZAŤ'])->assertOk();
        foreach (['participants', 'teams', 'registrations', 'registration_attempts', 'login_attempts'] as $t) {
            $this->assertDatabaseCount($t, 0);
        }
        $this->assertDatabaseHas('admin_audit', ['action' => 'wipe', 'user_id' => $this->admin->id]);
    }

    public function test_audit_v_prehlade_ma_meno_organizatora_a_skrateny_odtlacok(): void
    {
        $solo = $this->seedSolo();
        $this->putJson("/api/admin/participants/{$solo->id}/team", ['teamId' => 'none'])->assertOk();
        $entry = $this->getJson('/api/admin/overview')->json('audit.actions.0');
        $this->assertSame('assign', $entry['action']);
        $this->assertSame('Presun / priradenie hráča', $entry['label']);
        $this->assertSame('Organizátor', $entry['user']);
        $this->assertSame(8, strlen($entry['ip']));
    }
}
