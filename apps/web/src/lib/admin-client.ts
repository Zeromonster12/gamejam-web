export type AdminResult = { ok: boolean; message: string };

const MSG_NETWORK = "Spojenie so serverom zlyhalo. Skús to znova.";

function xsrfToken(): string | null {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
  return m ? decodeURIComponent(m[1]) : null;
}

const MSG_THROTTLED = "Priveľa požiadaviek. Skús to znova o chvíľu.";

async function ensureCsrf(force = false): Promise<boolean> {
  if (!force && xsrfToken()) return true;
  const res = await fetch("/sanctum/csrf-cookie", { credentials: "same-origin", cache: "no-store" });
  return res.status !== 429;
}

async function send(method: string, url: string, body?: unknown): Promise<Response> {
  return fetch(url, {
    method,
    credentials: "same-origin",
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-Requested-With": "XMLHttpRequest",
      "X-XSRF-TOKEN": xsrfToken() ?? "",
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
}

export async function adminRequest(method: string, url: string, body?: unknown): Promise<AdminResult & { status: number }> {
  try {
    if (!(await ensureCsrf())) return { ok: false, status: 429, message: MSG_THROTTLED };
    let res = await send(method, url, body);
    if (res.status === 419) {
      if (!(await ensureCsrf(true))) return { ok: false, status: 429, message: MSG_THROTTLED };
      res = await send(method, url, body);
    }
    if (res.status === 401) {
      return { ok: false, status: 401, message: "Prihlásenie vypršalo. Prihlás sa znova." };
    }
    const data = (await res.json().catch(() => null)) as Partial<AdminResult> | null;
    return {
      ok: res.ok && data?.ok === true,
      status: res.status,
      message: typeof data?.message === "string" ? data.message : res.ok ? "" : MSG_NETWORK,
    };
  } catch {
    return { ok: false, status: 0, message: MSG_NETWORK };
  }
}

export function formToJson(fd: FormData): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const key of new Set(fd.keys())) {
    const all = fd.getAll(key).filter((v): v is string => typeof v === "string");
    if (key.endsWith("[]")) out[key.slice(0, -2)] = all;
    else out[key] = all[0];
  }
  return out;
}
