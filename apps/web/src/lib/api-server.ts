import "server-only";

export function apiUrl(path: string): string {
  const base = (process.env.API_INTERNAL_URL || "http://localhost:8000").replace(/\/+$/, "");
  return `${base}${path.startsWith("/") ? path : `/${path}`}`;
}

export type RegistrationState = { open: boolean; formToken: string | null };

export async function getRegistrationState(): Promise<RegistrationState> {
  const res = await fetch(apiUrl("/api/registration"), {
    cache: "no-store",
    headers: { Accept: "application/json" },
    signal: AbortSignal.timeout(5000),
  });
  if (!res.ok) throw new Error(`registration state: HTTP ${res.status}`);
  const body = (await res.json()) as { open?: unknown; formToken?: unknown };
  return {
    open: body.open === true,
    formToken: typeof body.formToken === "string" ? body.formToken : null,
  };
}
