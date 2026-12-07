import { createHmac } from "node:crypto";
import { expect, type APIRequestContext, type Browser, type BrowserContext, type Page } from "@playwright/test";
import { E2E_ADMIN_EMAIL, E2E_ADMIN_PASSWORD, E2E_BASE_URL } from "./e2e-stack";

export const E2E_FORM_TOKEN_SECRET = "e2e-form-token-secret-0123456789";
export const E2E_IP_HASH_SECRET = "e2e-ip-hash-secret-0123456789";
export const ADMIN_EMAIL = E2E_ADMIN_EMAIL;
export const ADMIN_PASSWORD = E2E_ADMIN_PASSWORD;
export const BASE_URL = E2E_BASE_URL;

export function formToken(ageMs = 15_000, secret = E2E_FORM_TOKEN_SECRET): string {
  const ts = String(Date.now() - ageMs);
  const sig = createHmac("sha256", secret).update(`form:v1:${ts}`).digest("base64url");
  return `v1.${ts}.${sig}`;
}

export function ipFingerprint(ip: string): string {
  return createHmac("sha256", E2E_IP_HASH_SECRET).update(ip).digest("base64url").slice(0, 8);
}

let ipCounter = 1;
export function freshIp(): string {
  ipCounter++;
  return `198.${18 + ((process.pid >> 8) & 1)}.${(ipCounter >> 8) & 255}.${ipCounter & 255}`;
}

export async function newContext(browser: Browser, ip = freshIp()): Promise<BrowserContext> {
  return browser.newContext({ extraHTTPHeaders: { "x-forwarded-for": ip } });
}

export function watchConsole(page: Page): string[] {
  const problems: string[] = [];
  page.on("console", (m) => {
    if (m.type() === "error" && /Content Security Policy|Refused to/i.test(m.text())) problems.push(m.text());
  });
  page.on("pageerror", (e) => problems.push(`pageerror: ${e.message}`));
  return problems;
}

let uniq = 0;
export function uid(): string {
  uniq++;
  return `${Date.now().toString(36)}${uniq}`;
}

type Person = Record<string, unknown>;

export function person(overrides: Person = {}): Person {
  const id = uid();
  return {
    firstName: "Janko",
    lastName: "Hráč",
    email: `hrac.${id}@example.com`,
    age: 20,
    schoolType: "vs",
    schoolName: "UKF Nitra",
    focus: ["programovanie"],
    ...overrides,
  };
}

export function teamPayload(overrides: Person = {}, memberCount = 1): Person {
  return {
    mode: "team",
    teamName: `Tím ${uid()}`,
    leader: person(),
    members: Array.from({ length: memberCount }, () => person({ firstName: "Člen" })),
    gdprConsent: true,
    website: "",
    formToken: formToken(),
    ...overrides,
  };
}

export function soloPayload(overrides: Person = {}): Person {
  return {
    mode: "solo",
    leader: person({ firstName: "Sólo" }),
    gdprConsent: true,
    website: "",
    formToken: formToken(),
    ...overrides,
  };
}

export type Result =
  | { ok: true; mode: string; teamName?: string; firstName: string }
  | { ok: false; error: string; fieldErrors?: Record<string, string> };

export async function register(target: Page | APIRequestContext, payload: Person, headers: Record<string, string> = {}): Promise<Result> {
  const request = "request" in target ? target.request : target;
  const res = await request.post("/api/registrations", { data: payload, headers });
  return (await res.json()) as Result;
}

export const fromSite = { Referer: `${E2E_BASE_URL}/admin`, Accept: "application/json" };

export async function login(page: Page, password = ADMIN_PASSWORD, email = ADMIN_EMAIL) {
  if (!page.url().endsWith("/admin/login")) await page.goto("/admin/login");
  await page.getByLabel("E-mail").fill(email);
  await page.getByLabel("Heslo").fill(password);
  await Promise.all([
    page.waitForResponse((r) => r.request().method() === "POST" && new URL(r.url()).pathname === "/api/admin/login"),
    page.getByRole("button", { name: "Prihlásiť" }).click(),
  ]);
}

export const loginError = (page: Page) => page.locator("#login-error");

export async function apiLogin(request: APIRequestContext, password = ADMIN_PASSWORD, email = ADMIN_EMAIL) {
  await request.get("/sanctum/csrf-cookie", { headers: fromSite });
  const state = await request.storageState();
  const xsrf = decodeURIComponent(state.cookies.find((c) => c.name === "XSRF-TOKEN")?.value ?? "");
  return request.post("/api/admin/login", { data: { email, password }, headers: { ...fromSite, "X-XSRF-TOKEN": xsrf } });
}

export { expect };
