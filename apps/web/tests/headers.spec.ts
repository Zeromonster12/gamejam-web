import { expect, test } from "@playwright/test";
import { newContext, watchConsole } from "./helpers";

const common = (h: Record<string, string>) => {
  expect(h["x-content-type-options"]).toBe("nosniff");
  expect(h["referrer-policy"]).toBe("strict-origin-when-cross-origin");
  expect(h["permissions-policy"]).toContain("camera=()");
  expect(h["permissions-policy"]).toContain("microphone=()");
  expect(h["permissions-policy"]).toContain("geolocation=()");
  expect(h["strict-transport-security"]).toContain("max-age=");
  expect(h["x-powered-by"]).toBeUndefined();
  const csp = h["content-security-policy"];
  expect(csp).toBeTruthy();
  for (const d of ["frame-ancestors 'none'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", "default-src 'self'"]) {
    expect(csp).toContain(d);
  }
  return csp;
};

test("bezpečnostné hlavičky – verejná stránka", async ({ request }) => {
  const res = await request.get("/");
  expect(res.status()).toBe(200);
  const csp = common(res.headers());
  expect(csp).not.toContain("unsafe-eval");
});

test("robots.txt zakazuje /admin", async ({ request }) => {
  const txt = await (await request.get("/robots.txt")).text();
  expect(txt).toMatch(/Disallow: \/admin/);
});

test("statické súbory: 404, skryté súbory a cache", async ({ request }) => {
  const missing = await request.get("/neexistuje");
  expect(missing.status()).toBe(404);
  expect(await missing.text()).toContain("</html>");
  expect((await request.get("/.htaccess")).status()).toBe(403);
  expect((await request.get("/")).headers()["cache-control"]).toBe("no-cache");
  const html = await (await request.get("/")).text();
  const chunk = html.match(/\/_next\/static\/[^"]+\.js/)?.[0];
  expect(chunk).toBeTruthy();
  expect((await request.get(chunk!)).headers()["cache-control"]).toContain("immutable");
});

test("prehliadač nehlási CSP porušenia na /", async ({ browser }) => {
  const ctx = await newContext(browser);
  const page = await ctx.newPage();
  const problems = watchConsole(page);
  await page.goto("/", { waitUntil: "networkidle" });
  await expect(page.locator("#f-leader-firstName")).toBeVisible();
  expect(await page.evaluate(() => typeof (window as unknown as { next?: unknown }).next)).toBe("object");
  expect(problems).toEqual([]);
  await ctx.close();
});
