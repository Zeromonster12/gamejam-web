"use client";

import { useEffect, useMemo, useRef, useState, useTransition } from "react";
import { flushSync } from "react-dom";
import { fetchFormToken, submitRegistration } from "@/lib/registration-api";
import { EVENT } from "@/lib/event";
import type { RegisterResult } from "@/lib/validation";
import { PixelWindow } from "@/components/PixelWindow";
import { CheckField, fieldId } from "./controls";
import { Consents, SubmitRow } from "./Consents";
import { ErrorSummary } from "./ErrorSummary";
import {
  HIDDEN_KEYS,
  MAX_MEMBERS,
  buildInput,
  fieldSection,
  initialForm,
  peopleOf,
  prefixedPeople,
  validate,
  valueAt,
  type FormState,
  type Registered,
  type ServerErr,
  type Snap,
} from "./form-state";
import { PersonCard } from "./PersonCard";
import { PERSON_KEYS, emptyPerson, hasAllergies, isMinor, type Person } from "./person";
import { Success } from "./Success";
import { JoinRow, TeamSection } from "./TeamSection";

function usePointerDeferredRecheck(setSnap: React.Dispatch<React.SetStateAction<Snap>>) {
  const pointerDown = useRef(false);
  const checkAfterPointer = useRef(false);

  useEffect(() => {
    const down = () => {
      pointerDown.current = true;
    };
    const up = () => {
      pointerDown.current = false;
      if (!checkAfterPointer.current) return;
      checkAfterPointer.current = false;
      window.setTimeout(() => setSnap((s) => (s.checked ? { ...s, checked: s.form } : s)), 0);
    };
    window.addEventListener("pointerdown", down, true);
    window.addEventListener("pointerup", up, true);
    window.addEventListener("pointercancel", up, true);
    return () => {
      window.removeEventListener("pointerdown", down, true);
      window.removeEventListener("pointerup", up, true);
      window.removeEventListener("pointercancel", up, true);
    };
  }, [setSnap]);

  return () => {
    if (pointerDown.current) {
      checkAfterPointer.current = true;
      return;
    }
    setSnap((s) => (s.checked ? { ...s, checked: s.form } : s));
  };
}

export function RegistrationForm({ formToken }: { formToken: string }) {
  const [snap, setSnap] = useState<Snap>(() => ({ form: initialForm(), checked: null }));
  const [nextId, setNextId] = useState(1);
  const [server, setServer] = useState<ServerErr | null>(null);
  const [result, setResult] = useState<Registered | null>(null);
  const [pending, startTransition] = useTransition();
  const token = useRef(formToken);
  const submitting = useRef(false);
  const summaryRef = useRef<HTMLDivElement>(null);
  const joinRef = useRef<HTMLButtonElement>(null);
  const recheck = usePointerDeferredRecheck(setSnap);

  const f = snap.form;

  const clientErrors = useMemo(() => (snap.checked ? validate(snap.checked, "-") : {}), [snap.checked]);

  const errors = useMemo(() => {
    const out: Record<string, string> = { ...clientErrors };
    if (server) {
      const nowInput = buildInput(f, "-");
      const thenInput = buildInput(server.submitted, "-");
      for (const [k, v] of Object.entries(server.fieldErrors)) {
        if (!out[k] && valueAt(nowInput, k) === valueAt(thenInput, k)) out[k] = v;
      }
    }
    for (const { prefix, p } of prefixedPeople(f)) {
      if (!isMinor(p)) for (const k of ["guardianName", "guardianContact", "guardianConsent"]) delete out[`${prefix}.${k}`];
    }
    for (const k of HIDDEN_KEYS) delete out[k];
    return out;
  }, [clientErrors, server, f]);

  const order = useMemo(() => {
    const keys = ["_form", "teamName", ...PERSON_KEYS.map((k) => `leader.${k}`)];
    f.members.forEach((_, i) => keys.push(...PERSON_KEYS.map((k) => `members.${i}.${k}`)));
    keys.push("members", "healthConsent", "gdprConsent");
    return keys;
  }, [f.members]);

  const errorList = useMemo(
    () =>
      Object.keys(errors)
        .sort((a, b) => (order.indexOf(a) + 1 || 999) - (order.indexOf(b) + 1 || 999))
        .map((k) => ({ key: k, msg: errors[k], where: fieldSection(k) })),
    [errors, order],
  );

  const update = (fn: (f: FormState) => FormState) => setSnap((s) => ({ ...s, form: fn(s.form) }));
  const updateAndCheck = (fn: (f: FormState) => FormState) => {
    update(fn);
    recheck();
  };

  const setLeader = (patch: Partial<Person>) => update((x) => ({ ...x, leader: { ...x.leader, ...patch } }));
  const setMember = (id: number, patch: Partial<Person>) =>
    update((x) => ({ ...x, members: x.members.map((m) => (m.id === id ? { ...m, p: { ...m.p, ...patch } } : m)) }));

  function addMember() {
    if (f.members.length >= MAX_MEMBERS) return;
    const id = nextId;
    flushSync(() => {
      setNextId(id + 1);
      update((x) => ({ ...x, members: [...x.members, { id, p: emptyPerson() }] }));
    });
    document.getElementById(fieldId(`members.${f.members.length}.firstName`))?.focus();
  }

  function removeMember(id: number) {
    flushSync(() => {
      update((x) => ({ ...x, members: x.members.filter((m) => m.id !== id) }));
      recheck();
    });
    joinRef.current?.focus();
  }

  function focusField(key: string) {
    const el = document.getElementById(fieldId(key)) ?? (key === "members" ? joinRef.current : null);
    if (!el) return;
    const target =
      el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLButtonElement
        ? el
        : el.querySelector<HTMLElement>("input, textarea, button");
    target?.focus();
    el.scrollIntoView({ block: "center", behavior: "auto" });
  }

  function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (pending || submitting.current) return;
    const current = f;
    const errs = validate(current, token.current);
    flushSync(() => {
      setSnap((s) => ({ ...s, checked: s.form }));
      setServer(null);
    });
    if (Object.keys(errs).some((k) => !HIDDEN_KEYS.has(k))) {
      summaryRef.current?.focus();
      return;
    }
    submitting.current = true;
    startTransition(async () => {
      const res: RegisterResult = await submitRegistration(buildInput(current, token.current));
      submitting.current = false;
      if (res.ok) {
        setResult(res);
        return;
      }
      setServer({ error: res.error, fieldErrors: res.fieldErrors ?? {}, submitted: current });
      requestAnimationFrame(() => summaryRef.current?.focus());
    });
  }

  function reset() {
    flushSync(() => {
      setSnap({ form: initialForm(), checked: null });
      setServer(null);
      setResult(null);
    });
    fetchFormToken()
      .then((t) => {
        if (t) token.current = t;
      })
      .catch(() => {});
    document.getElementById("registracia")?.scrollIntoView({ block: "start" });
    document.querySelector<HTMLElement>("[data-first-field]")?.focus({ preventScroll: true });
  }

  if (result) return <Success result={result} onAgain={reset} />;

  return (
    <PixelWindow tab={f.solo ? "New game · solo" : "New game · tím"} className="form-window">
      <form className="reg-form" onSubmit={onSubmit} noValidate aria-labelledby="reg-title" aria-busy={pending}>
        <div className="form-head">
          <h2 id="reg-title" className="form-title">
            <span className="form-cursor" aria-hidden="true" />
            {f.solo ? "Registruj sa" : "Registruj tím"}
          </h2>
          <p className="form-lead">
            Tím {EVENT.team.min}–{EVENT.team.max} ľudí, alebo príď sám a tím ti nájdeme. Polia bez označenia „voliteľné“ sú povinné.
          </p>
        </div>

        <ErrorSummary summaryRef={summaryRef} errors={errorList} serverError={server?.error} onPick={focusField} />

        <div className="hp" aria-hidden="true">
          <label htmlFor="f-website">Web stránka</label>
          <input
            id="f-website"
            name="website"
            type="text"
            tabIndex={-1}
            autoComplete="off"
            value={f.website}
            onChange={(e) => update((x) => ({ ...x, website: e.target.value }))}
          />
        </div>

        <CheckField
          path="solo"
          big
          className="solo-toggle"
          checked={f.solo}
          onChecked={(v) => updateAndCheck((x) => ({ ...x, solo: v }))}
          hint="Nemáš tím? Nevadí – organizátori ťa priradia k ďalším hráčom."
        >
          Registrujem sa sám – priraďte ma do tímu
        </CheckField>

        <TeamSection
          solo={f.solo}
          teamCount={1 + f.members.length}
          teamName={f.teamName}
          error={errors.teamName}
          onTeamName={(v) => update((x) => ({ ...x, teamName: v }))}
          onBlur={recheck}
        />

        <PersonCard prefix="leader" player={1} person={f.leader} onChange={setLeader} errors={errors} onBlur={recheck} leader solo={f.solo} />

        {!f.solo
          ? f.members.map((m, i) => (
              <PersonCard
                key={m.id}
                prefix={`members.${i}`}
                player={i + 2}
                person={m.p}
                onChange={(patch) => setMember(m.id, patch)}
                errors={errors}
                onBlur={recheck}
                onRemove={() => removeMember(m.id)}
              />
            ))
          : null}

        <JoinRow solo={f.solo} membersCount={f.members.length} error={errors.members} joinRef={joinRef} onAdd={addMember} />

        <Consents
          solo={f.solo}
          gdprConsent={f.gdprConsent}
          healthConsent={f.healthConsent}
          askHealth={peopleOf(f).some(hasAllergies)}
          errors={errors}
          onGdpr={(v) => updateAndCheck((x) => ({ ...x, gdprConsent: v }))}
          onHealth={(v) => updateAndCheck((x) => ({ ...x, healthConsent: v }))}
        />

        <SubmitRow pending={pending} solo={f.solo} />
      </form>
    </PixelWindow>
  );
}
