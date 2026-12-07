import type { AdminParticipant } from "@/lib/admin-api";
import { EVENT } from "@/lib/event";
import { FIELD_LIMITS } from "@/lib/validation";
import { ActionForm, SubmitButton } from "./action-form";
import { DeletePersonForm, MoveForm, PersonDetails, type TeamOption } from "./participant";
import { card, h2, input } from "./ui";

export function SoloSection({ solo, teamOptions }: { solo: AdminParticipant[]; teamOptions: TeamOption[] }) {
  return (
    <section aria-labelledby="solo-h" className="flex flex-col gap-4" data-testid="solo-section">
      <h2 id="solo-h" className={h2}>
        Sólisti / nepriradení <span className="text-grey">({solo.length})</span>
      </h2>
      {solo.length === 0 ? (
        <p className="text-sm text-grey">Všetci hráči sú v tímoch.</p>
      ) : (
        <>
          <ActionForm
            endpoint="/api/admin/teams"
            id="create-team-form"
            className="flex flex-col gap-3 border-2 border-lime bg-window p-4 shadow-[4px_4px_0_var(--shadow)]"
            testId="create-team-form"
          >
            <p className="text-sm">
              Zaškrtni hráčov nižšie (max. {EVENT.team.max}) a vytvor z nich nový tím, alebo každého priraď do
              existujúceho tímu.
            </p>
            <div className="flex flex-wrap items-end gap-3">
              <label className="flex flex-col gap-1 text-xs text-grey">
                Názov nového tímu
                <input
                  name="name"
                  required
                  minLength={FIELD_LIMITS.teamName.min}
                  maxLength={FIELD_LIMITS.teamName.max}
                  className={input}
                />
              </label>
              <SubmitButton variant="primary">Vytvoriť tím z vybraných</SubmitButton>
            </div>
          </ActionForm>
          <ul className="grid gap-3 md:grid-cols-2">
            {solo.map((p) => (
              <li key={p.id} className={card} data-testid="solo-card" data-email={p.email ?? ""} data-participant-id={p.id}>
                <div className="flex items-start gap-3">
                  <input
                    type="checkbox"
                    name="participantIds[]"
                    value={p.id}
                    form="create-team-form"
                    aria-label={`Vybrať ${p.firstName} ${p.lastName} do nového tímu`}
                    className="mt-1 size-5 accent-lime"
                  />
                  <PersonDetails p={p} />
                </div>
                <div className="mt-3 flex flex-wrap items-end gap-2 border-t-2 border-dim pt-3">
                  <MoveForm participant={p} teamOptions={teamOptions} />
                  <DeletePersonForm participant={p} />
                </div>
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}
