<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    use ActionResult;

    public function store(Request $request): RedirectResponse
    {
        [$name, $err] = $this->teamName($request->input('name'));
        if ($err) {
            return $this->result(false, $err, 'solo');
        }
        $max = (int) config('gamejam.team.max');
        $ids = $request->input('participantIds');
        if (! is_array($ids) || count($ids) === 0) {
            return $this->result(false, 'Vyber aspoň jedného hráča.', 'solo');
        }
        if (count($ids) > $max) {
            return $this->result(false, "Tím môže mať najviac {$max} hráčov.", 'solo');
        }
        foreach ($ids as $id) {
            if (! self::isUuid($id)) {
                return $this->result(false, 'Neplatný identifikátor', 'solo');
            }
        }
        $ids = array_values(array_unique(array_map('strtolower', $ids)));

        return $this->act($request, 'create_team', fn () => DB::transaction(function () use ($name, $ids) {
            if (DB::table('teams')->whereRaw('name_key = lower(?)', [$name])->exists()) {
                return [false, 'Tím s týmto názvom už existuje.'];
            }
            $found = DB::table('participants')->whereIn('id', $ids)->lockForUpdate()->get(['id', 'team_id']);
            if ($found->count() !== count($ids)) {
                return [false, 'Niektorý z vybraných hráčov už neexistuje. Obnov stránku.'];
            }
            if ($found->contains(fn ($p) => $p->team_id !== null)) {
                return [false, 'Niektorý z vybraných hráčov už je v tíme. Vyber len nepriradených hráčov a obnov stránku.'];
            }
            $teamId = (string) Str::uuid();
            DB::table('teams')->insert(['id' => $teamId, 'name' => $name, 'origin' => 'admin']);
            DB::table('participants')->whereIn('id', $ids)->update(['team_id' => $teamId, 'is_leader' => false]);
            $n = count($ids);
            $word = $n === 1 ? 'hráč' : ($n < 5 ? 'hráči' : 'hráčov');

            return [true, "Tím „{$name}“ vytvorený ({$n} {$word}).", "team-{$teamId}"];
        }), 'solo');
    }

    public function rename(Request $request, string $team): RedirectResponse
    {
        [$name, $err] = $this->teamName($request->input('name'));
        if ($err) {
            return $this->result(false, $err, "team-{$team}");
        }

        return $this->act($request, 'rename_team', function () use ($team, $name) {
            if (DB::table('teams')->whereRaw('name_key = lower(?)', [$name])->where('id', '!=', $team)->exists()) {
                return [false, 'Tím s týmto názvom už existuje.'];
            }
            if (! DB::table('teams')->where('id', $team)->exists()) {
                return [false, 'Tím neexistuje.', 'teams'];
            }
            DB::table('teams')->where('id', $team)->update(['name' => $name]);

            return [true, 'Tím premenovaný.'];
        }, "team-{$team}");
    }

    public function notes(Request $request, string $team): RedirectResponse
    {
        $notes = $request->input('notes') ?? '';
        if (! is_string($notes)) {
            return $this->result(false, 'Neplatný vstup.', "team-{$team}");
        }
        $notes = str_replace("\r\n", "\n", $notes);
        if (mb_strlen($notes) > 2000) {
            return $this->result(false, 'Poznámka: najviac 2000 znakov', "team-{$team}");
        }
        if (preg_match(self::CONTROL_CHARS, $notes)) {
            return $this->result(false, 'Poznámka obsahuje nepovolené znaky', "team-{$team}");
        }

        return $this->act($request, 'update_notes', function () use ($team, $notes) {
            if (! DB::table('teams')->where('id', $team)->exists()) {
                return [false, 'Tím neexistuje.', 'teams'];
            }
            DB::table('teams')->where('id', $team)->update(['notes' => trim($notes) ?: null]);

            return [true, 'Poznámka uložená.'];
        }, "team-{$team}");
    }

    public function destroy(Request $request, string $team): RedirectResponse
    {
        $members = $request->input('members');
        if (! in_array($members, ['unassign', 'delete'], true)) {
            return $this->result(false, 'Vyber, čo sa stane s členmi.', "team-{$team}");
        }
        if ($request->input('confirm') !== 'yes') {
            return $this->result(false, 'Potvrď zmazanie.', "team-{$team}");
        }

        return $this->act($request, 'delete_team', fn () => DB::transaction(function () use ($team, $members) {
            if ($members === 'delete') {
                DB::table('participants')->where('team_id', $team)->delete();
            } else {
                DB::table('participants')->where('team_id', $team)->update(['team_id' => null, 'is_leader' => false]);
            }
            if (! DB::table('teams')->where('id', $team)->delete()) {
                return [false, 'Tím už neexistuje.'];
            }
            ParticipantController::deleteOrphanRegistrations();

            return [true, $members === 'delete' ? 'Tím aj jeho členovia zmazaní.' : 'Tím zmazaný, členovia sú medzi nepriradenými.'];
        }), 'teams');
    }
}
