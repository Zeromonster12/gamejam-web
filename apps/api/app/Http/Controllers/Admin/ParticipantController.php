<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParticipantController extends Controller
{
    use ActionResult;

    public function assign(Request $request, string $participant): RedirectResponse
    {
        $teamId = $request->input('teamId');
        $current = DB::table('participants')->where('id', $participant)->value('team_id');
        $back = $current ? "team-{$current}" : 'solo';
        if ($teamId !== 'none' && ! self::isUuid($teamId)) {
            return $this->result(false, 'Vyber tím.', $back);
        }
        $max = (int) config('gamejam.team.max');

        return $this->act($request, 'assign', fn () => DB::transaction(function () use ($participant, $teamId, $max, $back) {
            $p = DB::table('participants')->where('id', $participant)->first(['id', 'team_id']);
            if (! $p) {
                return [false, 'Hráč neexistuje.', $back];
            }
            if ($teamId === 'none') {
                DB::table('participants')->where('id', $participant)->update(['team_id' => null, 'is_leader' => false]);

                return [true, 'Hráč presunutý medzi nepriradených.', 'solo'];
            }
            if ($p->team_id === $teamId) {
                return [true, 'Hráč už je v tomto tíme.', "team-{$teamId}"];
            }
            $t = DB::table('teams')->where('id', $teamId)->lockForUpdate()->first(['id', 'name']);
            if (! $t) {
                return [false, 'Tím neexistuje.', $back];
            }
            if (DB::table('participants')->where('team_id', $teamId)->count() >= $max) {
                return [false, "Tím „{$t->name}“ už má maximum {$max} hráčov.", $back];
            }
            DB::table('participants')->where('id', $participant)->update(['team_id' => $teamId, 'is_leader' => false]);

            return [true, "Hráč priradený do tímu „{$t->name}“.", "team-{$teamId}"];
        }), $back);
    }

    public function leader(Request $request, string $participant): RedirectResponse
    {
        return $this->act($request, 'set_leader', fn () => DB::transaction(function () use ($participant) {
            $teamId = DB::table('participants')->where('id', $participant)->value('team_id');
            if (! $teamId) {
                return [false, 'Hráč nie je v tíme.'];
            }
            DB::table('participants')->where('team_id', $teamId)->update(['is_leader' => false]);
            DB::table('participants')->where('id', $participant)->update(['is_leader' => true]);

            return [true, 'Kapitán tímu zmenený.', "team-{$teamId}"];
        }));
    }

    public function destroy(Request $request, string $participant): RedirectResponse
    {
        $teamId = DB::table('participants')->where('id', $participant)->value('team_id');
        $back = $teamId ? "team-{$teamId}" : 'solo';
        if ($request->input('confirm') !== 'yes') {
            return $this->result(false, 'Potvrď zmazanie.', $back);
        }

        return $this->act($request, 'delete_participant', fn () => DB::transaction(function () use ($participant) {
            if (! DB::table('participants')->where('id', $participant)->delete()) {
                return [false, 'Hráč už neexistuje.'];
            }
            self::deleteOrphanRegistrations();

            return [true, 'Hráč zmazaný.'];
        }), $back);
    }

    public static function deleteOrphanRegistrations(): void
    {
        DB::table('registrations')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('participants')->whereColumn('participants.registration_id', 'registrations.id'))
            ->delete();
    }
}
