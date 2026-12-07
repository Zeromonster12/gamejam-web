import { EVENT } from "@/lib/event";
import { ADULT_AGE, registrationSchema, toFieldErrors, type RegisterResult, type RegistrationInput } from "@/lib/validation";
import { emptyPerson, hasAllergies, isMinor, personInput, type Person } from "./person";

export type Member = { id: number; p: Person };
export type FormState = {
  solo: boolean;
  teamName: string;
  leader: Person;
  members: Member[];
  gdprConsent: boolean;
  healthConsent: boolean;
  website: string;
};

export type Snap = { form: FormState; checked: FormState | null };
export type ServerErr = { error?: string; fieldErrors: Record<string, string>; submitted: FormState };
export type Registered = Extract<RegisterResult, { ok: true }>;
export type ErrorItem = { key: string; msg: string; where: string };

export const initialForm = (): FormState => ({
  solo: false,
  teamName: "",
  leader: emptyPerson(),
  members: [],
  gdprConsent: false,
  healthConsent: false,
  website: "",
});

export const MAX_MEMBERS = EVENT.team.max - 1;
export const HIDDEN_KEYS = new Set(["website", "formToken"]);

export function peopleOf(f: FormState) {
  return f.solo ? [f.leader] : [f.leader, ...f.members.map((m) => m.p)];
}

export function prefixedPeople(f: FormState) {
  return [{ prefix: "leader", p: f.leader }, ...(f.solo ? [] : f.members.map((m, i) => ({ prefix: `members.${i}`, p: m.p })))];
}

export function buildInput(f: FormState, formToken: string): RegistrationInput {
  const base = {
    leader: personInput(f.leader),
    gdprConsent: f.gdprConsent,
    healthConsent: peopleOf(f).some(hasAllergies) ? f.healthConsent : undefined,
    website: f.website,
    formToken,
  };
  const input = f.solo
    ? { mode: "solo" as const, ...base }
    : { mode: "team" as const, teamName: f.teamName, members: f.members.map((m) => personInput(m.p)), ...base };
  return input as RegistrationInput;
}

export function validate(f: FormState, formToken: string) {
  const r = registrationSchema.safeParse(buildInput(f, formToken || "-"));
  const out = r.success ? {} : toFieldErrors(r.error);
  if (r.success) return out;
  const add = (k: string, msg: string) => {
    if (!out[k]) out[k] = msg;
  };
  for (const { prefix, p } of prefixedPeople(f)) {
    if (!isMinor(p)) continue;
    if (!p.guardianName.trim()) add(`${prefix}.guardianName`, `Pri veku pod ${ADULT_AGE} rokov vyplň meno zákonného zástupcu`);
    if (!p.guardianContact.trim())
      add(`${prefix}.guardianContact`, `Pri veku pod ${ADULT_AGE} rokov vyplň kontakt (telefón alebo e-mail) na zákonného zástupcu`);
    if (!p.guardianConsent) add(`${prefix}.guardianConsent`, "Zákonný zástupca musí s účasťou súhlasiť");
  }
  if (peopleOf(f).some(hasAllergies) && !f.healthConsent)
    add("healthConsent", "Ak uvádzaš alergie, potrebujeme výslovný súhlas so spracovaním týchto údajov");
  return out;
}

export function valueAt(obj: unknown, path: string): string {
  let cur: unknown = obj;
  for (const k of path.split(".")) cur = cur && typeof cur === "object" ? (cur as Record<string, unknown>)[k] : undefined;
  return JSON.stringify(cur ?? null);
}

export function fieldSection(path: string) {
  if (path === "teamName") return "Tím";
  if (path === "members") return "Tím";
  if (path === "gdprConsent" || path === "healthConsent") return "Súhlasy";
  if (path === "_form") return "Formulár";
  if (path.startsWith("leader.")) return "Player 1";
  const m = /^members\.(\d+)/.exec(path);
  if (m) return `Player ${Number(m[1]) + 2}`;
  return "";
}
