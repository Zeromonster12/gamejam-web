import type { RegisterResult, RegistrationInput } from "./validation";

const MSG_NETWORK = "Spojenie so serverom zlyhalo. Skontroluj internet a skús to znova.";

function isRegisterResult(v: unknown): v is RegisterResult {
  return !!v && typeof v === "object" && typeof (v as { ok?: unknown }).ok === "boolean";
}

export async function submitRegistration(input: RegistrationInput): Promise<RegisterResult> {
  try {
    const res = await fetch("/api/registrations", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify(input),
      credentials: "omit",
      cache: "no-store",
    });
    const body: unknown = await res.json().catch(() => null);
    return isRegisterResult(body) ? body : { ok: false, error: MSG_NETWORK };
  } catch {
    return { ok: false, error: MSG_NETWORK };
  }
}

export async function fetchFormToken(): Promise<string | null> {
  const res = await fetch("/api/registration", { credentials: "omit", cache: "no-store" });
  if (!res.ok) return null;
  const body = (await res.json()) as { formToken?: unknown };
  return typeof body.formToken === "string" ? body.formToken : null;
}
