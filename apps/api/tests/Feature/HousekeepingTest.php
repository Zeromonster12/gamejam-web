<?php

namespace Tests\Feature;

use App\Mail\RegistrationConfirmation;
use App\Support\Housekeeping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymizuje_stare_odtlacky_a_maze_stare_pokusy(): void
    {
        $this->register(self::soloPayload())->assertJson(['ok' => true]);
        $this->register(self::soloPayload())->assertJson(['ok' => true]);
        $old = now()->subDays(31);
        $oldReg = DB::table('registrations')->orderBy('created_at')->value('id');
        DB::table('registrations')->where('id', $oldReg)->update(['created_at' => $old]);
        DB::table('registration_attempts')->update(['created_at' => now()->subHours(25)]);
        DB::table('login_attempts')->insert([
            ['ip_hash' => 'x', 'success' => false, 'created_at' => now()->subHours(25)],
            ['ip_hash' => 'y', 'success' => false, 'created_at' => now()],
        ]);
        DB::table('admin_audit')->insert([
            ['action' => 'login_fail', 'ip_hash' => 'a', 'created_at' => $old],
            ['action' => 'export', 'ip_hash' => 'b', 'created_at' => $old],
            ['action' => 'export', 'ip_hash' => 'c', 'created_at' => now()],
        ]);

        $this->artisan('gamejam:housekeeping')->assertExitCode(0);

        $this->assertSame('purged', DB::table('registrations')->where('id', $oldReg)->value('ip_hash'));
        $this->assertSame(1, DB::table('registrations')->where('ip_hash', '!=', 'purged')->count());
        $this->assertDatabaseCount('registration_attempts', 0);
        $this->assertSame(['y'], DB::table('login_attempts')->pluck('ip_hash')->all());
        $this->assertDatabaseMissing('admin_audit', ['action' => 'login_fail']);
        $this->assertDatabaseHas('admin_audit', ['action' => 'export', 'ip_hash' => 'purged']);
        $this->assertDatabaseHas('admin_audit', ['action' => 'export', 'ip_hash' => 'c']);
    }

    public function test_maze_stare_anonymne_sessions(): void
    {
        $user = $this->createAdmin();
        DB::table('sessions')->insert([
            ['id' => str_repeat('a', 40), 'user_id' => null, 'payload' => '', 'last_activity' => now()->subMinutes(61)->getTimestamp()],
            ['id' => str_repeat('b', 40), 'user_id' => null, 'payload' => '', 'last_activity' => now()->subMinutes(5)->getTimestamp()],
            ['id' => str_repeat('c', 40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->subMinutes(61)->getTimestamp()],
        ]);

        $this->artisan('gamejam:housekeeping')->assertExitCode(0);

        $this->assertEqualsCanonicalizing([str_repeat('b', 40), str_repeat('c', 40)], DB::table('sessions')->pluck('id')->all());
    }

    public function test_maze_expirovanu_cache(): void
    {
        config(['cache.default' => 'database']);
        DB::table('cache')->insert([
            ['key' => 'stary', 'value' => 'x', 'expiration' => now()->subMinute()->getTimestamp()],
            ['key' => 'platny', 'value' => 'x', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        $this->artisan('gamejam:housekeeping')->assertExitCode(0);

        $this->assertSame(['platny'], DB::table('cache')->pluck('key')->all());
    }

    public function test_potvrdzovacie_emaily_su_predvolene_vypnute(): void
    {
        Mail::fake();
        $this->register(self::teamPayload())->assertJson(['ok' => true]);
        Mail::assertNothingOutgoing();
    }

    public function test_potvrdzovacie_emaily_dostane_kazdy_hrac(): void
    {
        config(['gamejam.mail.registration_confirmation' => true, 'mail.default' => 'smtp']);
        Mail::fake();
        $payload = self::teamPayload([
            'teamName' => 'Klikni na zly.example',
            'leader' => self::person(['firstName' => 'Podvodník']),
            'members' => [self::person(['firstName' => 'Obeť']), self::person()],
        ]);
        $this->register($payload)->assertJson(['ok' => true]);
        Mail::assertSentCount(3);
        Mail::assertSent(RegistrationConfirmation::class, function (RegistrationConfirmation $mail) {
            $text = $mail->render();

            return ! str_contains($text, 'zly.example') && ! str_contains($text, 'Podvodník') && ! str_contains($text, 'Obeť');
        });
    }
}
