import { z } from "zod";
import { EVENT } from "./event";
import rules from "./gamejam.json";

type SchoolType = keyof typeof rules.schoolTypes;
type FocusOption = keyof typeof rules.focus;

export const SCHOOL_TYPES = Object.keys(rules.schoolTypes) as [SchoolType, ...SchoolType[]];
export const SCHOOL_TYPE_LABELS: Record<SchoolType, string> = rules.schoolTypes;

export const FOCUS_OPTIONS = Object.keys(rules.focus) as [FocusOption, ...FocusOption[]];
export const FOCUS_LABELS: Record<FocusOption, string> = rules.focus;

export const ADULT_AGE = rules.ages.adult;
export const MIN_AGE = rules.ages.min;
export const MAX_AGE = rules.ages.max;

export const FIELD_LIMITS = rules.fields;
const F = FIELD_LIMITS;

const CONTROL_CHARS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/;
const SINGLE_LINE_FORBIDDEN = /[\u0000-\u001F\u007F\u2028\u2029]/;

const trimmed = (min: number, max: number, label: string) =>
  z
    .string({ error: `${label}: povinné pole` })
    .trim()
    .min(min, { error: min <= 1 ? `${label}: povinné pole` : `${label}: aspoň ${min} znaky` })
    .max(max, { error: `${label}: najviac ${max} znakov` })
    .refine((v) => !SINGLE_LINE_FORBIDDEN.test(v), {
      error: `${label}: obsahuje nepovolené znaky`,
    });

const optionalText = (max: number, label: string, singleLine = false) =>
  z
    .string()
    .trim()
    .max(max, { error: `${label}: najviac ${max} znakov` })
    .refine((v) => !(singleLine ? SINGLE_LINE_FORBIDDEN : CONTROL_CHARS).test(v), {
      error: `${label}: obsahuje nepovolené znaky`,
    })
    .optional()
    .transform((v) => (v ? v : undefined));

const email = z
  .string({ error: "E-mail: povinné pole" })
  .trim()
  .toLowerCase()
  .max(254, { error: "E-mail je príliš dlhý" })
  .pipe(z.email({ error: "Zadaj platný e-mail" }));

const baseParticipant = z.object({
  firstName: trimmed(F.firstName.min, F.firstName.max, F.firstName.label),
  lastName: trimmed(F.lastName.min, F.lastName.max, F.lastName.label),
  age: z.coerce
    .number({ error: "Vek: zadaj číslo" })
    .int({ error: "Vek: celé číslo" })
    .min(MIN_AGE, { error: `Vek: minimálne ${MIN_AGE} rokov` })
    .max(MAX_AGE, { error: "Vek: skontroluj hodnotu" }),
  schoolType: z.enum(SCHOOL_TYPES, { error: "Vyber typ školy" }),
  schoolName: trimmed(F.schoolName.min, F.schoolName.max, F.schoolName.label),
  focus: z
    .array(z.enum(FOCUS_OPTIONS))
    .min(1, { error: "Vyber aspoň jedno zameranie" })
    .max(FOCUS_OPTIONS.length)
    .transform((a) => Array.from(new Set(a))),
  focusNote: optionalText(F.focusNote.max, F.focusNote.label),
  allergies: optionalText(F.allergies.max, F.allergies.label),
  guardianName: optionalText(F.guardianName.max, F.guardianName.label, true),
  guardianContact: optionalText(F.guardianContact.max, F.guardianContact.label, true),
  guardianConsent: z.boolean().optional(),
});

const withGuardianRules = <T extends z.ZodType<z.infer<typeof baseParticipant>>>(schema: T) =>
  schema.superRefine((p, ctx) => {
    if (p.age < ADULT_AGE) {
      if (!p.guardianName)
        ctx.addIssue({ code: "custom", path: ["guardianName"], message: `Pri veku pod ${ADULT_AGE} rokov vyplň meno zákonného zástupcu` });
      if (!p.guardianContact)
        ctx.addIssue({ code: "custom", path: ["guardianContact"], message: `Pri veku pod ${ADULT_AGE} rokov vyplň kontakt (telefón alebo e-mail) na zákonného zástupcu` });
      if (p.guardianConsent !== true)
        ctx.addIssue({ code: "custom", path: ["guardianConsent"], message: "Zákonný zástupca musí s účasťou súhlasiť" });
    }
  });

export const leaderSchema = withGuardianRules(baseParticipant.extend({ email }));
export const memberSchema = withGuardianRules(baseParticipant.extend({ email }));

export type LeaderInput = z.input<typeof leaderSchema>;
export type Leader = z.output<typeof leaderSchema>;
export type Member = z.output<typeof memberSchema>;

const consents = {
  gdprConsent: z.literal(true, { error: "Bez súhlasu so spracovaním údajov sa nedá registrovať" }),
  healthConsent: z.boolean().optional(),
  website: z.string().max(0).optional(),
  formToken: z.string({ error: "Obnov stránku a skús to znova" }).min(1).max(200),
};

const teamName = trimmed(F.teamName.min, F.teamName.max, F.teamName.label);

export const registrationSchema = z
  .discriminatedUnion("mode", [
    z.object({
      mode: z.literal("team"),
      teamName,
      leader: leaderSchema,
      members: z
        .array(memberSchema)
        .min(EVENT.team.min - 1, { error: `Tím musí mať aspoň ${EVENT.team.min} členov (vrátane teba)` })
        .max(EVENT.team.max - 1, { error: `Tím môže mať najviac ${EVENT.team.max} členov (vrátane teba)` }),
      ...consents,
    }),
    z.object({
      mode: z.literal("solo"),
      leader: leaderSchema,
      ...consents,
    }),
  ])
  .superRefine((r, ctx) => {
    const people = r.mode === "team" ? [r.leader, ...r.members] : [r.leader];
    if (people.some((p) => p.allergies) && r.healthConsent !== true) {
      ctx.addIssue({
        code: "custom",
        path: ["healthConsent"],
        message: "Ak uvádzaš alergie, potrebujeme výslovný súhlas so spracovaním týchto údajov",
      });
    }
    if (r.mode === "team") {
      const emails = people.map((p) => p.email).filter(Boolean);
      if (new Set(emails).size !== emails.length)
        ctx.addIssue({ code: "custom", path: ["members"], message: "Každý člen tímu musí mať iný e-mail" });
    }
  });

export type RegistrationInput = z.input<typeof registrationSchema>;
export type Registration = z.output<typeof registrationSchema>;

export type RegisterResult =
  | { ok: true; mode: "team" | "solo"; teamName?: string; firstName: string }
  | {
      ok: false;
      error: string;
      fieldErrors?: Record<string, string>;
    };

export function toFieldErrors(error: z.ZodError): Record<string, string> {
  const out: Record<string, string> = {};
  for (const issue of error.issues) {
    const key = issue.path.join(".") || "_form";
    if (!out[key]) out[key] = issue.message;
  }
  return out;
}
