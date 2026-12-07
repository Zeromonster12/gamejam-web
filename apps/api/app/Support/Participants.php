<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class Participants
{
    private const COLUMNS = [
        'id', 'team_id', 'origin', 'is_leader', 'first_name', 'last_name', 'email', 'age',
        'school_type', 'school_name', 'focus', 'focus_note', 'allergies',
        'guardian_name', 'guardian_contact', 'guardian_consent', 'created_at',
    ];

    public static function all(string $order = 'overview'): array
    {
        $q = DB::table('participants')->select(self::COLUMNS);
        if ($order === 'overview') {
            $q->orderByDesc('is_leader')->orderBy('created_at')->orderBy('last_name');
        } else {
            $q->orderBy('created_at');
        }

        return $q->get()->map(fn ($r) => self::map($r))->all();
    }

    public static function teams(): array
    {
        return DB::table('teams')->select('id', 'name', 'origin', 'notes', 'created_at')->orderBy('created_at')->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'origin' => $t->origin,
                'notes' => $t->notes,
                'createdAt' => Dates::iso($t->created_at),
            ])->all();
    }

    public static function parseArray(?string $v): array
    {
        if ($v === null || $v === '{}') {
            return [];
        }

        return array_map(fn ($s) => trim($s, '"'), explode(',', trim($v, '{}')));
    }

    private static function map(object $r): array
    {
        return [
            'id' => $r->id,
            'teamId' => $r->team_id,
            'origin' => $r->origin,
            'isLeader' => (bool) $r->is_leader,
            'firstName' => $r->first_name,
            'lastName' => $r->last_name,
            'email' => $r->email,
            'age' => (int) $r->age,
            'schoolType' => $r->school_type,
            'schoolName' => $r->school_name,
            'focus' => self::parseArray($r->focus),
            'focusNote' => $r->focus_note,
            'allergies' => $r->allergies,
            'guardianName' => $r->guardian_name,
            'guardianContact' => $r->guardian_contact,
            'guardianConsent' => (bool) $r->guardian_consent,
            'createdAt' => Dates::iso($r->created_at),
        ];
    }
}
