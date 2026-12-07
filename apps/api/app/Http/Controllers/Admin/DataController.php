<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\ClientIp;
use App\Support\Csv;
use App\Support\Housekeeping;
use App\Support\Insights;
use App\Support\Participants;
use App\Support\Sk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class DataController extends Controller
{
    public function dashboard(): Response
    {
        app()->terminating(fn () => Housekeeping::maybeRun());

        $teams = Participants::teams();
        $people = Participants::all();
        $adult = (int) config('gamejam.ages.adult');
        $byTeam = [];
        $solo = [];
        foreach ($people as $p) {
            if ($p['teamId']) {
                $byTeam[$p['teamId']][] = $p;
            } else {
                $solo[] = $p;
            }
        }
        foreach ($teams as &$t) {
            $t['members'] = $byTeam[$t['id']] ?? [];
        }
        unset($t);

        $deadline = $this->retentionDeadline();
        $max = (int) config('gamejam.team.max');

        return response()->view('admin.dashboard', [
            'registrationOpen' => (bool) config('gamejam.registration_open'),
            'retention' => ['deadline' => $deadline, 'over' => now()->greaterThan($deadline)],
            'teams' => $teams,
            'solo' => $solo,
            'teamOptions' => array_map(fn ($t) => ['id' => $t['id'], 'label' => "{$t['name']} (".count($t['members'])."/{$max})"], $teams),
            'stats' => [
                'teams' => count($teams),
                'participants' => count($people),
                'unassigned' => count($solo),
                'minors' => count(array_filter($people, fn ($p) => $p['age'] < $adult)),
                'allergies' => count(array_filter($people, fn ($p) => (bool) $p['allergies'])),
            ],
            'audit' => Audit::overview(),
        ]);
    }

    public function insights(): Response
    {
        return response()->view('admin.insights', [
            'd' => Insights::compute(Participants::teams(), Participants::all()),
        ]);
    }

    public function export(Request $request): Response
    {
        $type = $request->query('type') === 'diet' ? 'diet' : 'all';
        $teams = collect(Participants::teams())->pluck('name', 'id');
        $rows = collect(Participants::all('export'))
            ->map(fn ($p) => $p + ['teamName' => $p['teamId'] ? ($teams[$p['teamId']] ?? null) : null])
            ->all();

        usort($rows, function ($a, $b) {
            if ($a['teamName'] !== $b['teamName']) {
                if ($a['teamName'] === null) {
                    return 1;
                }
                if ($b['teamName'] === null) {
                    return -1;
                }
                $c = Sk::compare($a['teamName'], $b['teamName']);
                if ($c !== 0) {
                    return $c;
                }
            }

            return [(int) $b['isLeader'], $a['lastName']] <=> [(int) $a['isLeader'], $b['lastName']];
        });

        Audit::log($type === 'diet' ? 'export_diet' : 'export', ClientIp::hashFor($request), $request->user()->id);

        $yn = fn (bool $b) => $b ? 'áno' : 'nie';
        $adult = (int) config('gamejam.ages.adult');
        $schoolLabels = config('gamejam.school_type_labels');
        $focusLabels = config('gamejam.focus_labels');
        $fmt = fn (string $iso) => Carbon::parse($iso)->setTimezone('Europe/Bratislava')->format('j. n. Y H:i');

        if ($type === 'diet') {
            $csv = Csv::build(
                ['Tím', 'Meno', 'Priezvisko', 'Alergie / strava'],
                array_values(array_map(
                    fn ($r) => [$r['teamName'] ?? '(nepriradený)', $r['firstName'], $r['lastName'], $r['allergies']],
                    array_filter($rows, fn ($r) => (bool) $r['allergies']),
                )),
            );
        } else {
            $csv = Csv::build(
                [
                    'Tím', 'Kapitán', 'Prihlásenie', 'Meno', 'Priezvisko', 'E-mail', 'Vek', 'Mladistvý', 'Typ školy',
                    'Škola', 'Zameranie', 'Poznámka k zameraniu', 'Alergie', 'Zákonný zástupca', 'Kontakt na zástupcu',
                    'Súhlas zástupcu (formulár)', 'Registrované',
                ],
                array_map(function ($r) use ($yn, $adult, $schoolLabels, $focusLabels, $fmt) {
                    $minor = $r['age'] < $adult;

                    return [
                        $r['teamName'] ?? '(nepriradený)',
                        $yn($r['isLeader']),
                        $r['origin'] === 'solo' ? 'sólo' : 'tím',
                        $r['firstName'],
                        $r['lastName'],
                        $r['email'],
                        $r['age'],
                        $yn($minor),
                        $schoolLabels[$r['schoolType']] ?? $r['schoolType'],
                        $r['schoolName'],
                        array_map(fn ($f) => $focusLabels[$f] ?? $f, $r['focus']),
                        $r['focusNote'],
                        $r['allergies'],
                        $minor ? $r['guardianName'] : '',
                        $minor ? $r['guardianContact'] : '',
                        $minor ? $yn($r['guardianConsent']) : '',
                        $fmt($r['createdAt']),
                    ];
                }, $rows),
            );
        }

        $file = sprintf('gamejam-%s-%s.csv', $type === 'diet' ? 'strava' : 'hraci', now('Europe/Bratislava')->format('Y-m-d'));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$file}\"",
            'Cache-Control' => 'no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function wipe(Request $request): RedirectResponse
    {
        if ($request->input('confirmText') !== 'VYMAZAŤ') {
            return redirect()->to('/admin#danger')
                ->with('flash', ['ok' => false, 'message' => 'Pre potvrdenie napíš presne VYMAZAŤ.']);
        }
        DB::transaction(function () {
            DB::table('participants')->delete();
            DB::table('teams')->delete();
            DB::table('registrations')->delete();
            DB::table('registration_attempts')->delete();
            DB::table('login_attempts')->delete();
        });
        Audit::log('wipe', ClientIp::hashFor($request), $request->user()->id);
        Log::warning('[admin] all registration data wiped', ['user' => $request->user()->id]);

        return redirect()->to('/admin')->with('flash', ['ok' => true, 'message' => 'Všetky registračné údaje boli vymazané.']);
    }

    private function retentionDeadline(): Carbon
    {
        return Carbon::parse(config('gamejam.event_ends_at'))
            ->addMonthsNoOverflow((int) config('gamejam.data_retention_months_after_event'));
    }
}
