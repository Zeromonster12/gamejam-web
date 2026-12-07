<?php

namespace App\Support;

class RegistrationValidator
{
    private const CONTROL_CHARS = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    private const SINGLE_LINE_FORBIDDEN = '/[\x00-\x1F\x7F\x{2028}\x{2029}]/u';

    private array $errors = [];

    public static function validate(mixed $input): array
    {
        $v = new self;
        $data = $v->registration(is_array($input) ? $input : []);

        return [$v->errors ? null : $data, $v->errors];
    }

    private function fail(string $path, string $message): void
    {
        $this->errors[$path] ??= $message;
    }

    private function hasErrorsUnder(string $prefix): bool
    {
        foreach (array_keys($this->errors) as $k) {
            if ($k === $prefix || str_starts_with($k, $prefix.'.')) {
                return true;
            }
        }

        return false;
    }

    private function trimmed(array $src, string $key, string $path): ?string
    {
        ['min' => $min, 'max' => $max, 'label' => $label] = config("gamejam.fields.{$key}");
        $raw = $src[$key] ?? null;
        if (! is_string($raw)) {
            $this->fail($path, "{$label}: povinné pole");

            return null;
        }
        $s = preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $raw) ?? trim($raw);
        $len = mb_strlen($s);
        if ($len < $min) {
            $this->fail($path, $min <= 1 ? "{$label}: povinné pole" : "{$label}: aspoň {$min} znaky");
        } elseif ($len > $max) {
            $this->fail($path, "{$label}: najviac {$max} znakov");
        } elseif (preg_match(self::SINGLE_LINE_FORBIDDEN, $s)) {
            $this->fail($path, "{$label}: obsahuje nepovolené znaky");
        }

        return $s;
    }

    private function optionalText(array $src, string $key, string $path, bool $singleLine = false): ?string
    {
        ['max' => $max, 'label' => $label] = config("gamejam.fields.{$key}");
        $raw = $src[$key] ?? null;
        if ($raw === null) {
            return null;
        }
        if (! is_string($raw)) {
            $this->fail($path, "{$label}: neplatná hodnota");

            return null;
        }
        $s = preg_replace('/^[\s\x{FEFF}]+|[\s\x{FEFF}]+$/u', '', $raw) ?? trim($raw);
        if (mb_strlen($s) > $max) {
            $this->fail($path, "{$label}: najviac {$max} znakov");
        } elseif (preg_match($singleLine ? self::SINGLE_LINE_FORBIDDEN : self::CONTROL_CHARS, $s)) {
            $this->fail($path, "{$label}: obsahuje nepovolené znaky");
        }

        return $s === '' ? null : $s;
    }

    private static function isEmail(string $e): bool
    {
        return (bool) preg_match('/^(?!\.)(?!.*\.\.)[A-Za-z0-9_\'+\-.]*[A-Za-z0-9_+\-]@([A-Za-z0-9][A-Za-z0-9\-]*\.)+[A-Za-z]{2,}$/', $e);
    }

    private function email(array $src, string $path): ?string
    {
        $raw = $src['email'] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            $this->fail($path, 'E-mail: povinné pole');

            return null;
        }
        $e = mb_strtolower(trim($raw));
        if (strlen($e) > 254) {
            $this->fail($path, 'E-mail je príliš dlhý');
        } elseif (! self::isEmail($e)) {
            $this->fail($path, 'Zadaj platný e-mail');
        }

        return $e;
    }

    private function person(mixed $src, string $prefix): array
    {
        $src = is_array($src) ? $src : [];
        $p = [];
        $p['firstName'] = $this->trimmed($src, 'firstName', "{$prefix}.firstName");
        $p['lastName'] = $this->trimmed($src, 'lastName', "{$prefix}.lastName");
        $p['email'] = $this->email($src, "{$prefix}.email");

        $ageRaw = $src['age'] ?? null;
        $ages = config('gamejam.ages');
        if ($ageRaw === null || $ageRaw === '' || (is_string($ageRaw) && trim($ageRaw) === '')) {
            $age = 0;
        } elseif (is_numeric($ageRaw)) {
            $age = $ageRaw + 0;
        } else {
            $age = null;
        }
        if ($age === null) {
            $this->fail("{$prefix}.age", 'Vek: zadaj číslo');
        } elseif (! is_int($age) && floor($age) != $age) {
            $this->fail("{$prefix}.age", 'Vek: celé číslo');
        } elseif ($age < $ages['min']) {
            $this->fail("{$prefix}.age", "Vek: minimálne {$ages['min']} rokov");
        } elseif ($age > $ages['max']) {
            $this->fail("{$prefix}.age", 'Vek: skontroluj hodnotu');
        }
        $p['age'] = $age === null ? null : (int) $age;

        $st = $src['schoolType'] ?? null;
        if (! in_array($st, config('gamejam.school_types'), true)) {
            $this->fail("{$prefix}.schoolType", 'Vyber typ školy');
        }
        $p['schoolType'] = $st;
        $p['schoolName'] = $this->trimmed($src, 'schoolName', "{$prefix}.schoolName");

        $focus = $src['focus'] ?? null;
        $options = config('gamejam.focus_options');
        if (! is_array($focus) || count($focus) === 0) {
            $this->fail("{$prefix}.focus", 'Vyber aspoň jedno zameranie');
            $focus = [];
        } elseif (count($focus) > count($options) || array_diff($focus, $options) !== [] || array_filter($focus, 'is_string') !== $focus) {
            $this->fail("{$prefix}.focus", 'Vyber zameranie zo zoznamu');
        }
        $p['focus'] = array_values(array_unique(array_filter((array) $focus, 'is_string')));

        $p['focusNote'] = $this->optionalText($src, 'focusNote', "{$prefix}.focusNote");
        $p['allergies'] = $this->optionalText($src, 'allergies', "{$prefix}.allergies");
        $p['guardianName'] = $this->optionalText($src, 'guardianName', "{$prefix}.guardianName", true);
        $p['guardianContact'] = $this->optionalText($src, 'guardianContact', "{$prefix}.guardianContact", true);
        $gc = $src['guardianConsent'] ?? null;
        if ($gc !== null && ! is_bool($gc)) {
            $this->fail("{$prefix}.guardianConsent", 'Neplatná hodnota');
        }
        $p['guardianConsent'] = $gc === true;

        if (! $this->hasErrorsUnder($prefix) && $p['age'] < $ages['adult']) {
            if (! $p['guardianName']) {
                $this->fail("{$prefix}.guardianName", "Pri veku pod {$ages['adult']} rokov vyplň meno zákonného zástupcu");
            }
            if (! $p['guardianContact']) {
                $this->fail("{$prefix}.guardianContact", "Pri veku pod {$ages['adult']} rokov vyplň kontakt (telefón alebo e-mail) na zákonného zástupcu");
            }
            if (! $p['guardianConsent']) {
                $this->fail("{$prefix}.guardianConsent", 'Zákonný zástupca musí s účasťou súhlasiť');
            }
        }

        return $p;
    }

    private function registration(array $in): array
    {
        $mode = $in['mode'] ?? null;
        if ($mode !== 'team' && $mode !== 'solo') {
            $this->fail('mode', 'Vyber typ registrácie');

            return [];
        }
        $d = ['mode' => $mode];
        if ($mode === 'team') {
            $d['teamName'] = $this->trimmed($in, 'teamName', 'teamName');
        }
        $d['leader'] = $this->person($in['leader'] ?? null, 'leader');

        $d['members'] = [];
        if ($mode === 'team') {
            $team = config('gamejam.team');
            $members = $in['members'] ?? null;
            if (! is_array($members) || ! array_is_list($members)) {
                $this->fail('members', "Tím musí mať aspoň {$team['min']} členov (vrátane teba)");
                $members = [];
            } elseif (count($members) < $team['min'] - 1) {
                $this->fail('members', "Tím musí mať aspoň {$team['min']} členov (vrátane teba)");
            } elseif (count($members) > $team['max'] - 1) {
                $this->fail('members', "Tím môže mať najviac {$team['max']} členov (vrátane teba)");
            }
            foreach (array_slice($members, 0, $team['max'] - 1) as $i => $m) {
                $d['members'][] = $this->person($m, "members.{$i}");
            }
        }

        if (($in['gdprConsent'] ?? null) !== true) {
            $this->fail('gdprConsent', 'Bez súhlasu so spracovaním údajov sa nedá registrovať');
        }
        $hc = $in['healthConsent'] ?? null;
        if ($hc !== null && ! is_bool($hc)) {
            $this->fail('healthConsent', 'Neplatná hodnota');
        }
        $d['healthConsent'] = $hc === true;

        $token = $in['formToken'] ?? null;
        if (! is_string($token) || $token === '' || strlen($token) > 200) {
            $this->fail('formToken', 'Obnov stránku a skús to znova');
        }
        $d['formToken'] = $token;

        if ($this->errors) {
            return $d;
        }

        $people = array_merge([$d['leader']], $d['members']);
        foreach ($people as $p) {
            if ($p['allergies'] && ! $d['healthConsent']) {
                $this->fail('healthConsent', 'Ak uvádzaš alergie, potrebujeme výslovný súhlas so spracovaním týchto údajov');
                break;
            }
        }
        if ($mode === 'team') {
            $emails = array_values(array_filter(array_column($people, 'email')));
            if (count(array_unique($emails)) !== count($emails)) {
                $this->fail('members', 'Každý člen tímu musí mať iný e-mail');
            }
        }

        return $d;
    }
}
