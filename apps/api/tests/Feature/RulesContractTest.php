<?php

namespace Tests\Feature;

use App\Support\Legal;
use App\Support\RegistrationValidator;
use Tests\TestCase;

class RulesContractTest extends TestCase
{
    private string $validation;

    private string $event;

    private string $legalTs;

    private array $rules;

    private array $legal;

    private const CONSENT_TEXT_HASHES = [
        '2027-01' => 'f73875de6a9d9875705440290f7f3475565fd9d0ff6c5e20287f89ec3644bd1d',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $dir = getenv('WEB_LIB_DIR') ?: dirname(__DIR__, 3).'/web/src/lib';
        if (! is_file("{$dir}/validation.ts")) {
            $this->markTestSkipped("Zdrojáky webu nie sú dostupné ({$dir}).");
        }
        $this->validation = file_get_contents("{$dir}/validation.ts");
        $this->event = file_get_contents("{$dir}/event.ts");
        $this->rules = json_decode(file_get_contents("{$dir}/gamejam.json"), true, 16, JSON_THROW_ON_ERROR);
        $this->legal = json_decode(file_get_contents("{$dir}/legal.json"), true, 16, JSON_THROW_ON_ERROR);
        $this->legalTs = file_get_contents("{$dir}/legal.ts");
    }

    public function test_api_cita_rovnaky_subor_ako_web(): void
    {
        $this->assertSame($this->rules['event']['name'], config('gamejam.event_name'));
        $this->assertSame($this->rules['event']['endsAt'], config('gamejam.event_ends_at'));
        $this->assertSame($this->legal['version'], config('gamejam.consent_version'));
        $this->assertSame($this->legal, config('gamejam.legal'));
        $this->assertSame($this->rules['event']['contactEmail'], config('gamejam.contact_email'));
        $this->assertSame($this->rules['team'], config('gamejam.team'));
        $this->assertSame($this->rules['ages'], config('gamejam.ages'));
        $this->assertSame($this->rules['schoolTypes'], config('gamejam.school_type_labels'));
        $this->assertSame($this->rules['focus'], config('gamejam.focus_labels'));
        $this->assertSame($this->rules['fields'], config('gamejam.fields'));
    }

    public function test_web_nema_pravidla_natvrdo(): void
    {
        $this->assertStringContainsString('import rules from "./gamejam.json";', $this->validation);
        $this->assertStringContainsString('import rules from "./gamejam.json";', $this->event);
        $this->assertDoesNotMatchRegularExpression('/(trimmed|optionalText)\(\d/', $this->validation);
        $this->assertDoesNotMatchRegularExpression('/export const (MIN_AGE|ADULT_AGE|MAX_AGE) = \d/', $this->validation);
        $this->assertDoesNotMatchRegularExpression('/team: \{ min: \d/', $this->event);
        foreach (array_keys($this->rules['fields']) as $field) {
            $this->assertStringContainsString("F.{$field}.label", $this->validation, "pole {$field} vo webe nepoužíva gamejam.json");
        }
    }

    public function test_zmena_textu_suhlasu_vyzaduje_novu_verziu(): void
    {
        $hash = hash('sha256', json_encode([$this->legal['consent'], $this->legal['privacy']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $version = $this->legal['version'];
        $this->assertArrayHasKey($version, self::CONSENT_TEXT_HASHES, "Pridaj do CONSENT_TEXT_HASHES: '{$version}' => '{$hash}'");
        $this->assertSame(
            self::CONSENT_TEXT_HASHES[$version],
            $hash,
            "Texty súhlasu alebo informácie o spracúvaní v legal.json sa zmenili. Zvýš \"version\" v legal.json a pridaj do CONSENT_TEXT_HASHES: 'NOVÁ-VERZIA' => '{$hash}'",
        );
    }

    public function test_lehota_uchovavania_v_textoch(): void
    {
        foreach ([1 => 'mesiac', 2 => 'mesiace', 3 => 'mesiace', 4 => 'mesiace', 5 => 'mesiacov', 12 => 'mesiacov'] as $n => $word) {
            $this->assertSame("{$n} {$word}", Legal::monthsLabel($n));
        }
        $this->assertStringContainsString('if (n === 1) return "1 mesiac";', $this->legalTs);
        $this->assertStringContainsString('if (n >= 2 && n <= 4) return `${n} mesiace`;', $this->legalTs);
        $this->assertStringContainsString('return `${n} mesiacov`;', $this->legalTs);

        $label = Legal::monthsLabel($this->rules['event']['dataRetentionMonthsAfterEvent']);
        $this->assertStringContainsString("najneskôr {$label} po jeho skončení", Legal::text('mail.privacy'));
        $this->assertStringContainsString($this->rules['event']['contactEmail'], Legal::text('mail.leaderFooter'));
    }

    public function test_hlasky_su_rovnake_vo_webe_aj_v_api(): void
    {
        foreach ([
            'Pri veku pod ${ADULT_AGE} rokov vyplň meno zákonného zástupcu',
            'Pri veku pod ${ADULT_AGE} rokov vyplň kontakt (telefón alebo e-mail) na zákonného zástupcu',
            'Zákonný zástupca musí s účasťou súhlasiť',
            'Ak uvádzaš alergie, potrebujeme výslovný súhlas so spracovaním týchto údajov',
            'Každý člen tímu musí mať iný e-mail',
            'Bez súhlasu so spracovaním údajov sa nedá registrovať',
            'Vyber aspoň jedno zameranie',
            'Vyber typ školy',
            'Zadaj platný e-mail',
            'Vek: skontroluj hodnotu',
            ': obsahuje nepovolené znaky',
            ': najviac ${max} znakov',
            ': aspoň ${min} znaky',
        ] as $msg) {
            $this->assertStringContainsString($msg, $this->validation, "hláška „{$msg}“");
        }

        $f = $this->rules['fields'];
        $team = $this->rules['team'];
        [, $errors] = RegistrationValidator::validate([
            'mode' => 'team', 'teamName' => str_repeat('t', $f['teamName']['max'] + 1), 'gdprConsent' => true, 'formToken' => 'x',
            'leader' => ['firstName' => str_repeat('a', $f['firstName']['max'] + 1), 'lastName' => str_repeat('b', $f['lastName']['max'] + 1),
                'email' => 'a@b.sk', 'age' => $this->rules['ages']['max'] + 1, 'schoolType' => 'zs', 'schoolName' => 'U',
                'focus' => ['kreslenie'], 'allergies' => str_repeat('c', $f['allergies']['max'] + 1)],
            'members' => array_fill(0, $team['max'], []),
        ]);
        $this->assertSame("Názov tímu: najviac {$f['teamName']['max']} znakov", $errors['teamName']);
        $this->assertSame("Meno: najviac {$f['firstName']['max']} znakov", $errors['leader.firstName']);
        $this->assertSame("Priezvisko: najviac {$f['lastName']['max']} znakov", $errors['leader.lastName']);
        $this->assertSame('Vek: skontroluj hodnotu', $errors['leader.age']);
        $this->assertSame('Vyber typ školy', $errors['leader.schoolType']);
        $this->assertSame("Škola: aspoň {$f['schoolName']['min']} znaky", $errors['leader.schoolName']);
        $this->assertSame("Alergie: najviac {$f['allergies']['max']} znakov", $errors['leader.allergies']);
        $this->assertSame("Tím môže mať najviac {$team['max']} členov (vrátane teba)", $errors['members']);

        [, $errors] = RegistrationValidator::validate([
            'mode' => 'solo', 'gdprConsent' => true, 'formToken' => 'x',
            'leader' => ['firstName' => 'A', 'lastName' => 'B', 'email' => 'a@b.sk', 'age' => $this->rules['ages']['adult'] - 1,
                'schoolType' => 'ss', 'schoolName' => 'Gymnázium', 'focus' => ['neviem']],
        ]);
        $this->assertSame("Pri veku pod {$this->rules['ages']['adult']} rokov vyplň meno zákonného zástupcu", $errors['leader.guardianName']);
    }
}
