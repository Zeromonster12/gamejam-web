<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class Insights
{
    private const TZ = 'Europe/Bratislava';

    private const AGE_BANDS = [
        ['12–14', 12, 14],
        ['15–17', 15, 17],
        ['18–20', 18, 20],
        ['21–24', 21, 24],
        ['25+', 25, PHP_INT_MAX],
    ];

    private const NO_ALLERGY = '/^(nie|nemám|nemam|žiadn[eaáyý]|ziadn[eaáyý]|bez alergi[ií]|none|no|n\/a|x|0|-+|—|–)$/iu';

    private const MIN_DAILY_BUCKETS = 14;

    private const MAX_DAILY_BUCKETS = 31;

    private const MAX_WEEKLY_BUCKETS = 26;

    public static function compute(array $teams, array $people, ?CarbonInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $adult = (int) config('gamejam.ages.adult');
        $teamMin = (int) config('gamejam.team.min');
        $teamMax = (int) config('gamejam.team.max');
        $focusOptions = config('gamejam.focus_options');
        $focusLabels = config('gamejam.focus_labels');
        $roles = array_values(array_filter($focusOptions, fn ($f) => $f !== 'neviem'));

        usort($people, fn ($a, $b) => strcmp($a['createdAt'], $b['createdAt']));

        $teamName = array_column($teams, 'name', 'id');
        $ref = fn (array $p) => [
            'id' => $p['id'],
            'firstName' => $p['firstName'],
            'lastName' => $p['lastName'],
            'age' => $p['age'],
            'teamName' => $p['teamId'] ? ($teamName[$p['teamId']] ?? null) : null,
        ];
        $byTeamThenName = function (array $a, array $b) {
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

            return Sk::compare($a['lastName'], $b['lastName']) ?: Sk::compare($a['firstName'], $b['firstName']);
        };

        $unassigned = array_values(array_filter($people, fn ($p) => ! $p['teamId']));
        $hasFocus = fn (array $p, string $f) => in_array($f, $p['focus'], true);
        $countWhere = fn (array $list, callable $fn) => count(array_filter($list, $fn));

        $members = array_fill_keys(array_column($teams, 'id'), []);
        foreach ($people as $p) {
            if ($p['teamId'] && isset($members[$p['teamId']])) {
                $members[$p['teamId']][] = $p;
            }
        }
        $teamSizes = array_map(fn ($t) => count($members[$t['id']]), $teams);
        $nonEmpty = array_values(array_filter($teamSizes, fn ($n) => $n > 0));

        $sizes = [];
        for ($s = 0; $s <= $teamMax; $s++) {
            $sizes[] = ['size' => $s, 'count' => count(array_filter($teamSizes, fn ($n) => $s === $teamMax ? $n >= $s : $n === $s))];
        }

        $coverageTeams = array_map(function ($t) use ($members, $roles, $hasFocus, $countWhere) {
            $list = $members[$t['id']];
            $counts = [];
            foreach ($roles as $r) {
                $counts[$r] = $countWhere($list, fn ($p) => $hasFocus($p, $r));
            }

            return ['id' => $t['id'], 'name' => $t['name'], 'size' => count($list), 'counts' => $counts];
        }, $teams);
        $summary = [];
        foreach ($roles as $r) {
            $summary[$r] = [
                'teamsMissing' => $countWhere($coverageTeams, fn ($t) => $t['size'] > 0 && $t['counts'][$r] === 0),
                'unassigned' => $countWhere($unassigned, fn ($p) => $hasFocus($p, $r)),
            ];
        }

        $focus = array_map(fn ($f) => [
            'key' => $f,
            'label' => $focusLabels[$f] ?? $f,
            'total' => $countWhere($people, fn ($p) => $hasFocus($p, $f)),
            'unassigned' => $countWhere($unassigned, fn ($p) => $hasFocus($p, $f)),
        ], $focusOptions);
        usort($focus, fn ($a, $b) => $b['total'] <=> $a['total']
            ?: array_search($a['key'], $focusOptions, true) <=> array_search($b['key'], $focusOptions, true));

        $schoolTypes = array_map(fn ($k) => [
            'key' => $k,
            'label' => config('gamejam.school_type_labels')[$k] ?? $k,
            'count' => $countWhere($people, fn ($p) => $p['schoolType'] === $k),
        ], config('gamejam.school_types'));

        $groups = [];
        foreach ($people as $p) {
            $spelled = preg_replace('/\s+/u', ' ', trim($p['schoolName'])) ?? trim($p['schoolName']);
            $key = mb_strtolower($spelled);
            $groups[$key][$spelled] = ($groups[$key][$spelled] ?? 0) + 1;
        }
        $schools = [];
        foreach ($groups as $variants) {
            $name = array_key_first($variants);
            foreach ($variants as $variant => $n) {
                if ($n > $variants[$name]) {
                    $name = $variant;
                }
            }
            $schools[] = ['name' => (string) $name, 'count' => array_sum($variants)];
        }
        usort($schools, fn ($a, $b) => $b['count'] <=> $a['count'] ?: Sk::compare($a['name'], $b['name']));

        $ages = array_map(fn ($p) => $p['age'], $people);
        sort($ages);
        $agesOut = null;
        if ($ages) {
            $n = count($ages);
            $mid = intdiv($n, 2);
            $agesOut = [
                'min' => $ages[0],
                'max' => $ages[$n - 1],
                'median' => $n % 2 ? $ages[$mid] : ($ages[$mid - 1] + $ages[$mid]) / 2,
                'bands' => array_map(fn ($b) => [
                    'label' => $b[0],
                    'count' => count(array_filter($ages, fn ($a) => $a >= $b[1] && $a <= $b[2])),
                ], self::AGE_BANDS),
            ];
        }

        $allergyPeople = array_values(array_map(
            fn ($p) => $ref($p) + ['allergies' => $p['allergies']],
            array_filter($people, fn ($p) => (bool) $p['allergies']),
        ));
        usort($allergyPeople, $byTeamThenName);

        $itemCounts = [];
        foreach ($allergyPeople as $p) {
            $items = [];
            foreach (preg_split('/[,;\n\/+]+|\s+a\s+/u', $p['allergies']) ?: [] as $raw) {
                $item = mb_strtolower(preg_replace('/\s+/u', ' ', preg_replace('/[.!]+$/u', '', trim($raw))));
                if ($item !== '' && ! preg_match(self::NO_ALLERGY, $item)) {
                    $items[$item] = true;
                }
            }
            foreach (array_keys($items) as $item) {
                $itemCounts[$item] = ($itemCounts[$item] ?? 0) + 1;
            }
        }
        $allergyItems = [];
        foreach ($itemCounts as $label => $count) {
            $allergyItems[] = ['label' => (string) $label, 'count' => $count];
        }
        usort($allergyItems, fn ($a, $b) => $b['count'] <=> $a['count'] ?: Sk::compare($a['label'], $b['label']));

        $minors = array_values(array_map(fn ($p) => $ref($p) + [
            'guardianName' => $p['guardianName'],
            'guardianContact' => $p['guardianContact'],
            'guardianConsent' => $p['guardianConsent'],
        ], array_filter($people, fn ($p) => $p['age'] < $adult)));
        usort($minors, $byTeamThenName);

        return [
            'totals' => [
                'participants' => count($people),
                'teams' => count($teams),
                'unassigned' => count($unassigned),
                'minors' => count($minors),
                'allergies' => count($allergyPeople),
                'withoutEmail' => $countWhere($people, fn ($p) => ! $p['email']),
            ],
            'teamHealth' => [
                'belowMin' => count(array_filter($teamSizes, fn ($n) => $n < $teamMin)),
                'full' => count(array_filter($teamSizes, fn ($n) => $n >= $teamMax)),
                'avgSize' => $nonEmpty ? array_sum($nonEmpty) / count($nonEmpty) : null,
                'sizes' => $sizes,
            ],
            'coverage' => [
                'roles' => array_map(fn ($r) => ['key' => $r, 'label' => $focusLabels[$r] ?? $r], $roles),
                'teams' => $coverageTeams,
                'summary' => $summary,
            ],
            'focus' => $focus,
            'schoolTypes' => $schoolTypes,
            'schools' => ['top' => array_slice($schools, 0, 10), 'distinct' => count($schools)],
            'ages' => $agesOut,
            'signups' => self::signups(array_map(fn ($p) => $p['createdAt'], $people), $now),
            'allergies' => ['people' => $allergyPeople, 'items' => $allergyItems],
            'minors' => $minors,
        ];
    }

    private static function dayNumber(CarbonInterface $d): int
    {
        return intdiv((int) CarbonImmutable::parse($d->setTimezone(self::TZ)->format('Y-m-d'), 'UTC')->getTimestamp(), 86400);
    }

    private static function shortLabel(int $day): string
    {
        return gmdate('j. n.', $day * 86400);
    }

    private static function signups(array $dates, CarbonImmutable $now): array
    {
        $today = self::dayNumber($now);
        $days = array_map(fn ($iso) => self::dayNumber(CarbonImmutable::parse($iso)), $dates);
        $last7Days = count(array_filter($days, fn ($d) => $d > $today - 7));
        if (! $days) {
            return ['unit' => 'day', 'buckets' => [], 'last7Days' => $last7Days];
        }

        $perDay = array_count_values($days);
        $first = min(min(array_keys($perDay)), $today - (self::MIN_DAILY_BUCKETS - 1));
        if ($today - $first + 1 <= self::MAX_DAILY_BUCKETS) {
            $buckets = [];
            for ($t = $first; $t <= $today; $t++) {
                $buckets[] = ['key' => gmdate('Y-m-d', $t * 86400), 'label' => self::shortLabel($t), 'count' => $perDay[$t] ?? 0];
            }

            return ['unit' => 'day', 'buckets' => $buckets, 'last7Days' => $last7Days];
        }

        $weekStart = fn (int $t) => $t - (((int) gmdate('w', $t * 86400) + 6) % 7);
        $perWeek = [];
        foreach ($perDay as $t => $n) {
            $perWeek[$weekStart($t)] = ($perWeek[$weekStart($t)] ?? 0) + $n;
        }
        $lastWeek = $weekStart($today);
        $firstWeek = max($weekStart($first), $lastWeek - (self::MAX_WEEKLY_BUCKETS - 1) * 7);
        $buckets = [];
        for ($t = $firstWeek; $t <= $lastWeek; $t += 7) {
            $buckets[] = ['key' => gmdate('Y-m-d', $t * 86400), 'label' => 'od '.self::shortLabel($t), 'count' => $perWeek[$t] ?? 0];
        }

        return ['unit' => 'week', 'buckets' => $buckets, 'last7Days' => $last7Days];
    }
}
