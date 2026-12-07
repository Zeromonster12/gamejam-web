import { expect, test, type Page } from "@playwright/test";
import { formToken, freshIp, newContext, person, register, soloPayload, teamPayload, uid, watchConsole } from "./helpers";

const DUP_EMAIL = "Registráciu s týmito údajmi nevieme prijať. Ak si sa už registroval(a) alebo potrebuješ niečo zmeniť, napíš nám.";

test.describe("registrácia (API cez Caddy)", () => {
  let page: Page;
  let problems: string[];

  test.beforeEach(async ({ browser }) => {
    const ctx = await newContext(browser);
    page = await ctx.newPage();
    problems = watchConsole(page);
  });

  test.afterEach(async () => {
    expect(problems, "CSP porušenia / JS chyby").toEqual([]);
    await page.context().close();
  });

  test("úspešná tímová registrácia", async () => {
    const payload = teamPayload({}, 2);
    const res = await register(page, payload);
    expect(res).toEqual({ ok: true, mode: "team", teamName: payload.teamName, firstName: "Janko" });
  });

  test("úspešná sólo registrácia", async () => {
    const res = await register(page, soloPayload());
    expect(res).toMatchObject({ ok: true, mode: "solo", firstName: "Sólo" });
    expect(res.ok && res.teamName).toBeFalsy();
  });

  test("duplicitný e-mail (bez ohľadu na veľkosť písmen)", async () => {
    const first = teamPayload();
    expect((await register(page, first)).ok).toBe(true);
    const email = String((first.leader as { email: string }).email).toUpperCase();
    const res = await register(page, soloPayload({ leader: person({ email }) }));
    expect(res).toEqual({ ok: false, error: DUP_EMAIL });

    const memberEmail = (first.members as { email: string }[])[0].email;
    const res2 = await register(page, teamPayload({ members: [person({ email: memberEmail })] }));
    expect(res2).toEqual({ ok: false, error: DUP_EMAIL });
  });

  test("duplicitný názov tímu", async () => {
    const name = `Pixel ${uid()}`;
    expect((await register(page, teamPayload({ teamName: name }))).ok).toBe(true);
    const res = await register(page, teamPayload({ teamName: `  ${name.toLowerCase()} ` }));
    expect(res.ok).toBe(false);
    if (!res.ok) expect(res.fieldErrors?.teamName).toBe("Tím s týmto názvom už existuje");
  });

  test("mladistvý bez súhlasu zákonného zástupcu → chyba", async () => {
    const res = await register(page, soloPayload({ leader: person({ age: 16, guardianName: "Mama Hráčová" }) }));
    expect(res.ok).toBe(false);
    if (!res.ok) {
      expect(res.fieldErrors?.["leader.guardianConsent"]).toBeTruthy();
      expect(res.fieldErrors?.["leader.guardianContact"]).toBeTruthy();
    }
    const ok = await register(
      page,
      soloPayload({
        leader: person({ age: 16, guardianName: "Mama Hráčová", guardianContact: "+421 900 000 000", guardianConsent: true }),
      }),
    );
    expect(ok.ok).toBe(true);
  });

  test("alergie bez súhlasu so spracovaním zdravotných údajov → chyba", async () => {
    const res = await register(page, soloPayload({ leader: person({ allergies: "arašidy" }) }));
    expect(res.ok).toBe(false);
    if (!res.ok) expect(res.fieldErrors?.healthConsent).toBeTruthy();
  });

  test("honeypot → predstieraný úspech, nič sa neuloží", async () => {
    const payload = soloPayload({ website: "http://spam.example" });
    const res = await register(page, payload);
    expect(res).toMatchObject({ ok: true, mode: "solo" });
    const again = await register(page, { ...payload, website: "" });
    expect(again.ok).toBe(true);
  });

  test("token formulára: príliš rýchle / budúce / staré / podvrhnuté → generická chyba", async () => {
    const bad = [
      formToken(0),
      formToken(-60_000),
      formToken(25 * 60 * 60 * 1000),
      formToken(15_000, "iny-kluc-utocnika-0123456789"),
      `v1.${Date.now() - 15_000}.${"A".repeat(43)}`,
      "nonsense",
    ];
    for (const t of bad) {
      const res = await register(page, soloPayload({ formToken: t }));
      expect(res.ok, t).toBe(false);
      if (!res.ok) {
        expect(res.error).toMatch(/skús to znova/);
        expect(res.fieldErrors).toBeUndefined();
      }
    }
    const { formToken: _omit, ...noToken } = soloPayload();
    void _omit;
    const missing = await register(page, { ...noToken, formToken: undefined } as never);
    expect(missing.ok).toBe(false);
    const res = await register(page, soloPayload({ startedAt: Date.now() - 60_000, formToken: formToken(0) }));
    expect(res.ok).toBe(false);
  });

  test("token vydaný API (GET /api/registration) funguje až po 3 s", async () => {
    const state = await (await page.request.get("/api/registration")).json();
    expect(state.open).toBe(true);
    const payload = soloPayload({ formToken: state.formToken });
    const fast = await register(page, payload);
    expect(fast.ok).toBe(false);
    await page.waitForTimeout(3_200);
    const ok = await register(page, payload);
    expect(ok.ok).toBe(true);
  });

  test("verejné API nenastavuje cookies a neposiela CORS hlavičky", async () => {
    const res = await page.request.post("/api/registrations", { data: soloPayload(), headers: { Origin: "https://evil.example" } });
    expect((await res.json()).ok).toBe(true);
    expect(res.headers()["set-cookie"]).toBeUndefined();
    expect(res.headers()["access-control-allow-origin"]).toBeUndefined();
    expect(res.headers()["cache-control"]).toContain("no-store");
    expect(await page.context().cookies()).toEqual([]);
  });

  test("neplatný vstup nevracia interné detaily", async () => {
    const res = await register(page, { mode: "hack", leader: "x" } as never);
    expect(res.ok).toBe(false);
    if (!res.ok) expect(res.error).toBe("Skontroluj zvýraznené polia.");
  });

  test("rate limit – max 5 registrácií za hodinu z jednej IP", async () => {
    for (let i = 0; i < 5; i++) {
      expect((await register(page, soloPayload())).ok, `registrácia ${i + 1}`).toBe(true);
    }
    const res = await register(page, soloPayload());
    expect(res.ok).toBe(false);
    if (!res.ok) expect(res.error).toMatch(/priveľa registrácií/);
  });

  test("rate limit pokusov – aj neúspešné pokusy (enumerácia e-mailov) sa počítajú", async () => {
    const taken = soloPayload();
    expect((await register(page, taken)).ok).toBe(true);
    for (let i = 0; i < 19; i++) {
      const res = await register(page, soloPayload({ leader: taken.leader }));
      expect(res).toEqual({ ok: false, error: DUP_EMAIL });
    }
    const res = await register(page, soloPayload());
    expect(res.ok).toBe(false);
    if (!res.ok) {
      expect(res.error).toMatch(/priveľa registrácií/);
      expect(res.fieldErrors).toBeUndefined();
    }
  });

  test("X-Forwarded-For: rotovanie ľavého záznamu neobíde limit (berie sa posledný hop)", async () => {
    const proxyHop = freshIp();
    for (let i = 0; i < 6; i++) {
      const res = await register(page, soloPayload(), { "x-forwarded-for": `203.0.113.${i + 1}, 198.51.100.${i + 7}, ${proxyHop}` });
      if (i < 5) expect(res.ok, `registrácia ${i + 1}`).toBe(true);
      else {
        expect(res.ok).toBe(false);
        if (!res.ok) expect(res.error).toMatch(/priveľa registrácií/);
      }
    }
  });

  test("IPv6 adresy z jedného /64 zdieľajú limit", async () => {
    const prefix = `2001:db8:${(Date.now() % 65535).toString(16)}:7`;
    for (let i = 0; i < 6; i++) {
      const res = await register(page, soloPayload(), { "x-forwarded-for": `${prefix}::${(i + 1).toString(16)}` });
      expect(res.ok, `registrácia ${i + 1}`).toBe(i < 5);
    }
  });
});
