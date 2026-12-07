import type { ReactNode } from "react";
import type { AdminParticipant } from "@/lib/admin-api";
import { ADULT_AGE, FOCUS_LABELS, SCHOOL_TYPE_LABELS } from "@/lib/validation";
import { ActionForm, SubmitButton } from "./action-form";
import { ConfirmSubmit } from "./confirm-submit";
import { Badge, input } from "./ui";

export type TeamOption = { id: string; label: string };

export function PersonDetails({ p }: { p: AdminParticipant }) {
  const minor = p.age < ADULT_AGE;
  return (
    <div className="min-w-0 flex-1">
      <div className="flex flex-wrap items-center gap-2">
        <p className="font-bold text-ink">
          {p.firstName} {p.lastName}
        </p>
        {p.isLeader ? <Badge tone="lime">kapitán</Badge> : null}
        {p.origin === "solo" ? <Badge tone="violet">sólo</Badge> : null}
        {minor ? <Badge tone="pink">&lt;{ADULT_AGE}</Badge> : null}
        {p.allergies ? <Badge tone="gold">alergie</Badge> : null}
      </div>
      <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
        <Dt>Vek</Dt>
        <Dd>{p.age}</Dd>
        <Dt>Škola</Dt>
        <Dd>
          {p.schoolName} <span className="text-grey">({SCHOOL_TYPE_LABELS[p.schoolType]})</span>
        </Dd>
        <Dt>Zameranie</Dt>
        <Dd>
          {p.focus.map((f) => FOCUS_LABELS[f as keyof typeof FOCUS_LABELS] ?? f).join(", ")}
          {p.focusNote ? <span className="block text-grey">{p.focusNote}</span> : null}
        </Dd>
        <Dt>E-mail</Dt>
        <Dd>{p.email ? <a className="underline decoration-dim hover:text-lime" href={`mailto:${p.email}`}>{p.email}</a> : "—"}</Dd>
        <Dt>Alergie</Dt>
        <Dd className={p.allergies ? "text-[var(--gold)]" : ""}>{p.allergies ?? "—"}</Dd>
        {minor ? (
          <>
            <Dt>Zástupca</Dt>
            <Dd>
              {p.guardianName ?? "—"}
              {p.guardianContact ? <span className="block">{p.guardianContact}</span> : null}
              <span className={`block ${p.guardianConsent ? "text-lime" : "text-pink"}`}>
                {p.guardianConsent ? "súhlas udelený vo formulári" : "chýba súhlas"} – na mieste treba podpísaný súhlas
              </span>
            </Dd>
          </>
        ) : null}
      </dl>
    </div>
  );
}

export function MoveForm({ participant, teamOptions }: { participant: AdminParticipant; teamOptions: TeamOption[] }) {
  const options = teamOptions.filter((t) => t.id !== participant.teamId);
  return (
    <ActionForm
      endpoint={`/api/admin/participants/${participant.id}/team`}
      method="PUT"
      className="flex flex-wrap items-end gap-2"
      testId="move-form"
    >
      <label className="flex flex-col gap-1 text-xs text-grey">
        {participant.teamId ? "Presunúť do" : "Priradiť do tímu"}
        <select name="teamId" required defaultValue="" className={input}>
          <option value="" disabled>
            — vyber —
          </option>
          {participant.teamId ? <option value="none">medzi nepriradených</option> : null}
          {options.map((t) => (
            <option key={t.id} value={t.id}>
              {t.label}
            </option>
          ))}
        </select>
      </label>
      <SubmitButton>{participant.teamId ? "Presunúť" : "Priradiť"}</SubmitButton>
    </ActionForm>
  );
}

export function DeletePersonForm({ participant }: { participant: AdminParticipant }) {
  return (
    <ActionForm endpoint={`/api/admin/participants/${participant.id}`} method="DELETE" className="ml-auto">
      <ConfirmSubmit label="Zmazať" confirmLabel="Áno, zmazať hráča" testId="delete-person" />
    </ActionForm>
  );
}

function Dt({ children }: { children: ReactNode }) {
  return <dt className="text-grey">{children}</dt>;
}

function Dd({ children, className = "" }: { children: ReactNode; className?: string }) {
  return <dd className={`min-w-0 break-words ${className}`}>{children}</dd>;
}
