<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ParticipantController extends Controller
{
    use ActionResult;

    public function assign(Request $request, string $participant): JsonResponse
    {
        $teamId = $request->input('teamId');
        if ($teamId !== 'none' && ! self::isUuid($teamId)) {
            return $this->result(false, 'Vyber tím.');
        }
        $max = (int) config('gamejam.team.max');

        return $this->act($request, 'assign', fn () => DB::transaction(function () use ($participant, $teamId, $max) {
            $p = DB::table('participants')->where('id', $participant)->first(['id', 'team_id']);
            if (! $p) {
                return [false, 'Hráč neexistuje.'];
            }
            if ($teamId === 'none') {
                DB::table('participants')->where('id', $participant)->update(['team_id' => null, 'is_leader' => false]);

                return [true, 'Hráč presunutý medzi nepriradených.'];
            }
            if ($p->team_id === $teamId) {
                return [true, 'Hráč už je v tomto tíme.'];
            }
            $t = DB::table('teams')->where('id', $teamId)->lockForUpdate()->first(['id', 'name']);
            if (! $t) {
                return [false, 'Tím neexistuje.'];
            }
            if (DB::table('participants')->where('team_id', $teamId)->count() >= $max) {
                return [false, "Tím „{$t->name}“ už má maximum {$max} hráčov."];
            }
            DB::table('participants')->where('id', $participant)->update(['team_id' => $teamId, 'is_leader' => false]);

            return [true, "Hráč priradený do tímu „{$t->name}“."];
        }));
    }

    public function leader(Request $request, string $participant): JsonResponse
    {
        return $this->act($request, 'set_leader', fn () => DB::transaction(function () use ($participant) {
            $teamId = DB::table('participants')->where('id', $participant)->value('team_id');
            if (! $teamId) {
                return [false, 'Hráč nie je v tíme.'];
            }
            DB::table('participants')->where('team_id', $teamId)->update(['is_leader' => false]);
            DB::table('participants')->where('id', $participant)->update(['is_leader' => true]);

            return [true, 'Kapitán tímu zmenený.'];
        }));
    }

    public function destroy(Request $request, string $participant): JsonResponse
    {
        if ($request->input('confirm') !== 'yes') {
            return $this->result(false, 'Potvrď zmazanie.');
        }

        return $this->act($request, 'delete_participant', fn () => DB::transaction(function () use ($participant) {
            if (! DB::table('participants')->where('id', $participant)->delete()) {
                return [false, 'Hráč už neexistuje.'];
            }
            self::deleteOrphanRegistrations();

            return [true, 'Hráč zmazaný.'];
        }));
    }

    public static function deleteOrphanRegistrations(): void
    {
        DB::table('registrations')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('participants')->whereColumn('participants.registration_id', 'registrations.id'))
            ->delete();
    }
}
