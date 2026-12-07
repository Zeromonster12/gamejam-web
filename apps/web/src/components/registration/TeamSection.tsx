import type { RefObject } from "react";
import { EVENT } from "@/lib/event";
import { FIELD_LIMITS } from "@/lib/validation";
import { TextField, fieldId } from "./controls";
import { MAX_MEMBERS } from "./form-state";

export function TeamSection({
  solo,
  teamCount,
  teamName,
  error,
  onTeamName,
  onBlur,
}: {
  solo: boolean;
  teamCount: number;
  teamName: string;
  error?: string;
  onTeamName: (v: string) => void;
  onBlur: () => void;
}) {
  const shown = solo ? 1 : teamCount;
  return (
    <fieldset className="team-box" disabled={solo} data-off={solo || undefined} aria-describedby={solo ? "team-off" : undefined}>
      <legend className="section-legend">
        <span className="section-legend-tag">Tím</span>
        <span className="team-count">
          <span className="sr-only">
            Hráči {shown} z {EVENT.team.max}
          </span>
          {Array.from({ length: EVENT.team.max }, (_, i) => (
            <span key={i} className={`team-pip ${i < shown ? "team-pip--on" : ""}`} aria-hidden="true" />
          ))}
          <span aria-hidden="true">
            {shown}/{EVENT.team.max}
          </span>
        </span>
      </legend>
      {solo ? (
        <p id="team-off" className="team-off">
          Sólo režim: tímové polia sú vypnuté.
        </p>
      ) : null}
      <TextField
        path="teamName"
        label={FIELD_LIMITS.teamName.label}
        value={teamName}
        onValue={onTeamName}
        onBlur={onBlur}
        error={solo ? undefined : error}
        maxLength={FIELD_LIMITS.teamName.max}
        autoComplete="off"
        placeholder="napr. Pixel Pirates"
      />
    </fieldset>
  );
}

export function JoinRow({
  solo,
  membersCount,
  error,
  joinRef,
  onAdd,
}: {
  solo: boolean;
  membersCount: number;
  error?: string;
  joinRef: RefObject<HTMLButtonElement | null>;
  onAdd: () => void;
}) {
  const showError = !solo && !!error;
  return (
    <div className={`join ${solo ? "join--off" : ""} ${showError ? "field--error" : ""}`}>
      {membersCount < MAX_MEMBERS ? (
        <button
          ref={joinRef}
          id={fieldId("members")}
          type="button"
          className="join-btn"
          onClick={onAdd}
          disabled={solo}
          aria-describedby={showError ? `${fieldId("members")}-err` : "join-hint"}
        >
          <span className="join-plus" aria-hidden="true">
            +
          </span>
          <span>Player {solo ? 2 : membersCount + 2} join</span>
        </button>
      ) : (
        <p className="join-full">
          Tím je plný · {EVENT.team.max}/{EVENT.team.max}
        </p>
      )}
      <p id="join-hint" className="field-hint">
        {solo
          ? "V sólo režime ťa do tímu priradia organizátori."
          : membersCount === 0
            ? `Pridaj aspoň jedného spoluhráča (tím má ${EVENT.team.min}–${EVENT.team.max} ľudí).`
            : membersCount < MAX_MEMBERS
              ? `Môžeš pridať ešte ${MAX_MEMBERS - membersCount}.`
              : "Viac hráčov sa do tímu nezmestí."}
      </p>
      {showError ? (
        <p id={`${fieldId("members")}-err`} className="field-error">
          <span aria-hidden="true">✕ </span>
          {error}
        </p>
      ) : null}
    </div>
  );
}
