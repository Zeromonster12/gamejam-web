import type { AdminTeam } from "@/lib/admin-api";
import { EVENT } from "@/lib/event";
import { ADULT_AGE, FIELD_LIMITS } from "@/lib/validation";
import { ActionForm, SubmitButton } from "./action-form";
import { ConfirmSubmit } from "./confirm-submit";
import { DeletePersonForm, MoveForm, PersonDetails, type TeamOption } from "./participant";
import { Badge, card, input } from "./ui";

export function TeamCard({ team, teamOptions }: { team: AdminTeam; teamOptions: TeamOption[] }) {
  const full = team.members.length >= EVENT.team.max;
  const tooSmall = team.members.length < EVENT.team.min;
  const minors = team.members.filter((p) => p.age < ADULT_AGE).length;
  const allergies = team.members.filter((p) => p.allergies).length;
  return (
    <details
      className="group border-4 border-violet bg-window shadow-[6px_6px_0_var(--shadow)]"
      data-collapsible
      data-testid="team-card"
      data-team-name={team.name}
    >
      <summary
        className="flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-2 bg-navy px-4 py-3 outline-none group-open:border-b-4 group-open:border-violet focus-visible:ring-4 focus-visible:ring-lime [&::-webkit-details-marker]:hidden [&:hover_h3]:text-lime"
        data-testid="team-summary"
      >
        <span aria-hidden className="font-pixel text-xs text-lime transition-transform group-open:rotate-90">
          ▶
        </span>
        <h3 id={`team-${team.id}`} className="min-w-0 font-pixel text-lg uppercase text-ink">
          {team.name}
        </h3>
        <span className="ml-auto flex flex-wrap gap-2">
          <Badge tone={team.origin === "admin" ? "lime" : "violet"}>
            {team.origin === "admin" ? "vytvoril admin" : "registrácia"}
          </Badge>
          <Badge tone={tooSmall ? "pink" : full ? "lime" : "grey"}>
            <span data-testid="team-size">
              {team.members.length}/{EVENT.team.max}
            </span>{" "}
            hráčov
          </Badge>
          {minors ? <Badge tone="pink">&lt;{ADULT_AGE}: {minors}</Badge> : null}
          {allergies ? <Badge tone="gold">alergie: {allergies}</Badge> : null}
          {team.notes ? <Badge tone="grey">poznámka</Badge> : null}
        </span>
        <span className="w-full truncate pl-6 text-xs text-grey group-open:hidden" data-testid="team-members-preview">
          {team.members.length === 0
            ? "bez členov"
            : team.members.map((p) => `${p.firstName} ${p.lastName}${p.isLeader ? " (kapitán)" : ""}`).join(" · ")}
        </span>
      </summary>

      <div className="grid gap-3 p-4">
        {team.members.length === 0 ? <p className="text-sm text-grey">Tím nemá žiadnych členov.</p> : null}
        <ul className="grid gap-3 lg:grid-cols-2">
          {team.members.map((p) => (
            <li key={p.id} className={card} data-testid="member-card" data-email={p.email ?? ""} data-participant-id={p.id}>
              <PersonDetails p={p} />
              <div className="mt-3 flex flex-wrap items-end gap-2 border-t-2 border-dim pt-3">
                <MoveForm participant={p} teamOptions={teamOptions} />
                {!p.isLeader ? (
                  <ActionForm endpoint={`/api/admin/participants/${p.id}/leader`}>
                    <SubmitButton>Spraviť kapitánom</SubmitButton>
                  </ActionForm>
                ) : null}
                <DeletePersonForm participant={p} />
              </div>
            </li>
          ))}
        </ul>

        <div className="grid gap-4 border-t-4 border-dim pt-4 md:grid-cols-2">
          <ActionForm endpoint={`/api/admin/teams/${team.id}/notes`} method="PUT" className="flex flex-col gap-2">
            <label className="flex flex-col gap-1 text-xs text-grey">
              Poznámky organizátorov
              <textarea name="notes" defaultValue={team.notes ?? ""} maxLength={2000} rows={3} className={input} />
            </label>
            <SubmitButton className="self-start">Uložiť poznámku</SubmitButton>
          </ActionForm>

          <div className="flex flex-col gap-4">
            <ActionForm endpoint={`/api/admin/teams/${team.id}/name`} method="PUT" className="flex flex-wrap items-end gap-2">
              <label className="flex flex-col gap-1 text-xs text-grey">
                Premenovať tím
                <input
                  name="name"
                  defaultValue={team.name}
                  required
                  minLength={FIELD_LIMITS.teamName.min}
                  maxLength={FIELD_LIMITS.teamName.max}
                  className={input}
                />
              </label>
              <SubmitButton>Premenovať</SubmitButton>
            </ActionForm>

            <ActionForm
              endpoint={`/api/admin/teams/${team.id}`}
              method="DELETE"
              className="flex flex-col gap-2"
              testId="delete-team-form"
            >
              <fieldset className="flex flex-col gap-1 text-xs text-grey">
                <legend className="mb-1">Zmazať tím – čo s členmi?</legend>
                <label className="flex items-center gap-2">
                  <input type="radio" name="members" value="unassign" defaultChecked className="accent-lime" />
                  presunúť medzi nepriradených
                </label>
                <label className="flex items-center gap-2">
                  <input type="radio" name="members" value="delete" className="accent-pink" />
                  zmazať aj členov (ich osobné údaje)
                </label>
              </fieldset>
              <ConfirmSubmit label="Zmazať tím" confirmLabel="Áno, zmazať tím" testId="delete-team" />
            </ActionForm>
          </div>
        </div>
      </div>
    </details>
  );
}
