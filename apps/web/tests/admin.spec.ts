import { expect, test, type APIRequestContext, type BrowserContext, type Page } from "@playwright/test";
import {
  ADMIN_EMAIL,
  ADMIN_PASSWORD,
  csrfToken,
  flash,
  freshIp,
  ipFingerprint,
  login,
  loginError,
  newContext,
  person,
  register,
  soloPayload,
  teamPayload,
  uid,
  watchConsole,
} from "./helpers";

async function loginReplayer(request: APIRequestContext, password: string) {
  const token = await csrfToken(request);
  return () => request.post("/admin/login", { form: { _token: token, email: ADMIN_EMAIL, password }, maxRedirects: 0 });
}

test.describe.configure({ mode: "serial" });

test.describe("admin – prístup bez session", () => {
  test("/admin, prehľad aj export presmerujú na prihlásenie", async ({ browser }) => {
    const ctx = await newContext(browser);
    const page = await ctx.newPage();
    await page.goto("/admin");
    await expect(page).toHaveURL(/\/admin\/login$/);
    await page.goto("/admin/prehlad");
    await expect(page).toHaveURL(/\/admin\/login$/);

    for (const url of ["/admin/export", "/admin/export?type=diet"]) {
      const res = await ctx.request.get(url, { maxRedirects: 0 });
      expect(res.status(), url).toBe(302);
      expect(res.headers()["location"], url).toMatch(/\/admin\/login$/);
      expect(await res.text()).not.toContain("Priezvisko");
    }
    expect((await ctx.request.get("/api/admin/overview")).status()).toBe(404);
    expect((await ctx.request.get("/sanctum/csrf-cookie")).status()).toBe(404);
    await ctx.close();
  });

  test("podvrhnutá session cookie je odmietnutá", async ({ browser }) => {
    const forged = "eyJpdiI6ImZvcmdlZCIsInZhbHVlIjoiZm9yZ2VkIiwibWFjIjoiZm9yZ2VkIn0%3D";
    const ctx = await browser.newContext({
      extraHTTPHeaders: { "x-forwarded-for": freshIp(), cookie: `__Host-gj_session=${forged}` },
    });
    const page = await ctx.newPage();
    await page.goto("/admin");
    await expect(page).toHaveURL(/\/admin\/login$/);
    expect((await ctx.request.get("/admin/export", { maxRedirects: 0 })).status()).toBe(302);
    await ctx.close();
  });

  test("prihlasovacia stránka: CSP s nonce, noindex, bez cache", async ({ browser }) => {
    const ctx = await newContext(browser);
    const page = await ctx.newPage();
    const problems = watchConsole(page);
    const res = await page.goto("/admin/login");
    const h = res!.headers();
    expect(h["content-security-policy"]).toMatch(/script-src 'nonce-[A-Za-z0-9_-]+'/);
    expect(h["content-security-policy"]).not.toContain("unsafe-inline");
    expect(h["cache-control"]).toContain("no-store");
    expect(h["x-robots-tag"]).toContain("noindex");
    expect(h["x-frame-options"]).toBe("DENY");
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/);
    const font = await page.evaluate(async () => {
      await document.fonts.ready;
      return document.fonts.check('12px "Silkscreen"');
    });
    expect(font).toBe(true);
    expect(problems).toEqual([]);
    await ctx.close();
  });
});

test.describe("admin – prihlásenie", () => {
  test("zlé heslo → chybová hláška, e-mail ostane vyplnený", async ({ browser }) => {
    const ctx = await newContext(browser);
    const page = await ctx.newPage();
    await login(page, "zle-heslo-0000");
    await expect(loginError(page)).toContainText("Prihlásenie zlyhalo");
    await expect(page.getByLabel("E-mail")).toHaveValue(ADMIN_EMAIL);
    await ctx.close();
  });

  test("brute-force zámok po 5 neúspešných pokusoch (aj so správnym heslom)", async ({ browser }) => {
    const ctx = await newContext(browser);
    const page = await ctx.newPage();
    for (let i = 0; i < 5; i++) {
      await login(page, `zle-heslo-${i}-xyz`);
      await expect(loginError(page)).toContainText("Prihlásenie zlyhalo");
    }
    await login(page, ADMIN_PASSWORD);
    await expect(loginError(page)).toContainText("Prihlásenie zlyhalo");

    const other = await newContext(browser);
    const p2 = await other.newPage();
    await login(p2, ADMIN_PASSWORD);
    await expect(p2).toHaveURL(/\/admin$/);
    await other.close();
    await ctx.close();
  });

  test("zapamätané zariadenie: zámok IP od niekoho na rovnakej sieti organizátora nezamkne", async ({ browser }) => {
    const ip = freshIp();
    const org = await newContext(browser, ip);
    const op = await org.newPage();
    await login(op, ADMIN_PASSWORD);
    await expect(op).toHaveURL(/\/admin$/);
    const device = (await org.cookies()).find((c) => c.name === "__Host-gj_device");
    expect(device?.httpOnly).toBe(true);
    expect(device?.secure).toBe(true);
    expect(device?.sameSite).toBe("Strict");
    await org.clearCookies({ name: "__Host-gj_session" });

    const att = await newContext(browser, ip);
    const ap = await att.newPage();
    for (let i = 0; i < 5; i++) {
      await login(ap, `zle-heslo-nat-${i}`);
      await expect(loginError(ap)).toContainText("Prihlásenie zlyhalo");
    }
    await login(ap, ADMIN_PASSWORD);
    await expect(loginError(ap)).toContainText("Prihlásenie zlyhalo");

    await login(op, ADMIN_PASSWORD);
    await expect(op).toHaveURL(/\/admin$/);
    await att.close();
    await org.close();
  });

  test("paralelné pokusy neprekročia limit a audit ich zaznamená", async ({ browser }) => {
    const ip = freshIp();
    const ctx = await newContext(browser, ip);
    const page = await ctx.newPage();
    await login(page, "zle-heslo-paralelne");
    await expect(loginError(page)).toBeVisible();
    const replay = await loginReplayer(ctx.request, "zle-heslo-paralelne");
    await Promise.all(Array.from({ length: 12 }, replay));
    await login(page, ADMIN_PASSWORD);
    await expect(loginError(page)).toContainText("Prihlásenie zlyhalo");

    const admin = await newContext(browser);
    const ap = await admin.newPage();
    await login(ap, ADMIN_PASSWORD);
    await expect(ap).toHaveURL(/\/admin$/);
    const fp = ipFingerprint(ip);
    const rows = ap.getByTestId("audit-failures").locator("tbody tr").filter({ hasText: fp });
    const fails = await rows.and(ap.locator('[data-action="login_fail"]')).count();
    expect(fails).toBeGreaterThanOrEqual(1);
    expect(fails).toBeLessThanOrEqual(5);
    await expect(rows.and(ap.locator('[data-action="login_fail_locked"]'))).toHaveCount(1);
    await expect(ap.getByTestId("audit-actions").locator('tr[data-action^="login_fail"]')).toHaveCount(0);
    await expect(ap.getByTestId("audit-actions").locator('tr[data-action="login_ok"]').first()).toBeVisible();
    expect(Number((await ap.getByTestId("audit-failed-24h").locator("strong").textContent()) ?? 0)).toBeGreaterThanOrEqual(5);
    await admin.close();
    await ctx.close();
  });
});

test.describe("admin – správa registrácií", () => {
  let ctx: BrowserContext;
  let page: Page;
  let problems: string[];
  const teamName = `Pixel Pirates ${uid()}`;
  const solos = [
    person({ firstName: "Ada", lastName: "Sólová" }),
    person({ firstName: "Boris", lastName: "Sólo", age: 16, guardianName: "Otec Sólo", guardianContact: "+421 911 111 111", guardianConsent: true }),
    person({ firstName: "=HYPERLINK(\"http://evil\")", lastName: "+cmd", schoolName: "@SUM(A1)", allergies: "-laktóza" }),
  ];

  test.beforeAll(async ({ browser }) => {
    const reg = await newContext(browser);
    const rp = await reg.newPage();
    expect((await register(rp, teamPayload({ teamName }, 1))).ok).toBe(true);
    for (const leader of solos) {
      expect((await register(rp, soloPayload({ leader, healthConsent: true }))).ok).toBe(true);
    }
    await reg.close();

    ctx = await newContext(browser);
    page = await ctx.newPage();
    problems = watchConsole(page);
    await login(page);
    await expect(page).toHaveURL(/\/admin$/);
  });

  test.afterAll(async () => {
    expect(problems, "CSP porušenia / JS chyby v admine").toEqual([]);
    await ctx.close();
  });

  const soloCard = (firstName: string) => page.getByTestId("solo-card").filter({ hasText: firstName });
  const teamCard = (name: string) => page.locator(`[data-testid="team-card"][data-team-name="${name}"]`);
  const isOpen = (name: string) => teamCard(name).evaluate((d) => (d as HTMLDetailsElement).open);
  const openTeam = async (name: string) => {
    if (!(await isOpen(name))) await teamCard(name).getByTestId("team-summary").click();
    await expect.poll(() => isOpen(name)).toBe(true);
    return teamCard(name);
  };

  test("dashboard: čísla, detail tímu, mladistvý", async () => {
    await expect(page.getByRole("heading", { name: "Admin panel" })).toBeVisible();
    expect(Number(await page.getByTestId("stat-unassigned").textContent())).toBeGreaterThanOrEqual(3);
    expect(Number(await page.getByTestId("stat-minors").textContent())).toBeGreaterThanOrEqual(1);
    expect(Number(await page.getByTestId("stat-allergies").textContent())).toBeGreaterThanOrEqual(1);
    await expect(teamCard(teamName).getByTestId("team-size")).toHaveText("2/5");
    await expect(soloCard("Boris")).toContainText("Otec Sólo");
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/);
  });

  test("prehľad: alergie, mladiství, pokrytie rolí a registrácie v čase", async () => {
    const participants = await page.getByTestId("stat-participants").textContent();
    await expect(page.getByRole("link", { name: /S alergiami/ })).toHaveAttribute("href", "/admin/prehlad#alergie");
    await page.getByTestId("insights-link").click();
    await expect(page).toHaveURL(/\/admin\/prehlad$/);
    await expect(page.getByRole("heading", { name: "Prehľad", level: 1 })).toBeVisible();
    await expect(page.getByTestId("ins-participants")).toHaveText(participants!);

    const allergyRow = page.getByTestId("allergies-table").locator("tbody tr").filter({ hasText: "-laktóza" });
    await expect(allergyRow).toHaveCount(1);
    await expect(allergyRow).toContainText("nepriradený");
    await expect(page.getByTestId("allergy-items")).toContainText("-laktóza");

    const boris = page.getByTestId("minors-table").locator("tbody tr").filter({ hasText: "Boris" });
    await expect(boris).toContainText("Otec Sólo");
    await expect(boris).toContainText("+421 911 111 111");
    await expect(boris).toContainText("áno");

    const row = page.locator(`[data-testid="coverage-row"][data-team-name="${teamName}"]`);
    await expect(row.locator('[data-role="programovanie"]')).toHaveText("2");
    await expect(row.locator('[data-role="grafika"]')).toContainText("chýba");

    expect(Number(await page.getByTestId("signups-7d").textContent())).toBeGreaterThanOrEqual(5);
    const bar = page.getByTestId("focus-chart").locator(".bar span").first();
    expect(await bar.evaluate((el) => el.getBoundingClientRect().width)).toBeGreaterThan(0);

    await page.getByTestId("back-to-admin").click();
    await expect(page).toHaveURL(/\/admin$/);
  });

  test("priradenie sólistu do existujúceho tímu otvorí cieľový tím", async () => {
    const card = soloCard("Ada");
    await card.getByLabel("Priradiť do tímu").selectOption({ label: `${teamName} (2/5)` });
    await card.getByRole("button", { name: "Priradiť" }).click();
    await expect(flash(page)).toContainText(`Hráč priradený do tímu „${teamName}“.`);
    await expect(teamCard(teamName).getByTestId("team-size")).toHaveText("3/5");
    expect(await isOpen(teamName)).toBe(true);
    await expect(teamCard(teamName)).toContainText("Ada Sólová");
    await expect(soloCard("Ada")).toHaveCount(0);
  });

  test("nový tím sa nedá poskladať z hráča, ktorý už je v tíme (server to odmietne)", async () => {
    const card = await openTeam(teamName);
    const memberId = (await card.getByTestId("member-card").filter({ hasText: "Ada" }).getAttribute("data-participant-id"))!;
    await soloCard("Boris").getByRole("checkbox").check();
    await page.evaluate((id) => {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = "participantIds[]";
      input.value = id;
      input.setAttribute("form", "create-team-form");
      document.getElementById("create-team-form")!.appendChild(input);
    }, memberId);
    const form = page.getByTestId("create-team-form");
    await form.getByLabel("Názov nového tímu").fill(`Únos ${uid()}`);
    await form.getByRole("button", { name: "Vytvoriť tím z vybraných" }).click();
    await expect(flash(page)).toContainText("už je v tíme");
    await expect(teamCard(teamName).getByTestId("team-size")).toHaveText("3/5");
    await expect(soloCard("Boris")).toHaveCount(1);
  });

  test("vytvorenie nového tímu zo sólistov", async () => {
    const newName = `Sólo Squad ${uid()}`;
    await soloCard("Boris").getByRole("checkbox").check();
    await soloCard("HYPERLINK").getByRole("checkbox").check();
    const form = page.getByTestId("create-team-form");
    await form.getByLabel("Názov nového tímu").fill(newName);
    await form.getByRole("button", { name: "Vytvoriť tím z vybraných" }).click();
    await expect(flash(page)).toContainText("vytvorený (2 hráči)");
    await expect(teamCard(newName).getByTestId("team-size")).toHaveText("2/5");
    await expect(teamCard(newName)).toContainText("vytvoril admin");
    await expect(soloCard("Boris")).toHaveCount(0);
  });

  test("tímy sú predvolene zbalené – rozbalenie jedného aj všetkých naraz", async () => {
    await page.goto("/admin");
    const cards = page.getByTestId("team-card");
    expect(await cards.count()).toBeGreaterThanOrEqual(2);
    const openStates = () => cards.evaluateAll((els) => els.map((d) => (d as HTMLDetailsElement).open));
    expect(await openStates()).not.toContain(true);
    await expect(teamCard(teamName).getByTestId("team-members-preview")).toContainText("Janko Hráč (kapitán)");
    await expect(teamCard(teamName).getByLabel("Poznámky organizátorov")).toBeHidden();

    await openTeam(teamName);
    await expect(teamCard(teamName).getByLabel("Poznámky organizátorov")).toBeVisible();
    await expect(teamCard(teamName).getByTestId("team-members-preview")).toBeHidden();
    await teamCard(teamName).getByTestId("team-summary").click();
    await expect.poll(() => isOpen(teamName)).toBe(false);

    await page.getByTestId("expand-all").click();
    await expect.poll(openStates).not.toContain(false);
    await page.getByTestId("collapse-all").click();
    await expect.poll(openStates).not.toContain(true);
  });

  test("poznámka, premenovanie a kapitán (tím ostane rozbalený)", async () => {
    let card = await openTeam(teamName);
    await card.getByLabel("Poznámky organizátorov").fill("Potrebujú predlžovačku <script>alert(1)</script>");
    await card.getByRole("button", { name: "Uložiť poznámku" }).click();
    await expect(flash(page)).toHaveText("Poznámka uložená.");
    expect(await isOpen(teamName)).toBe(true);
    await expect(card.getByTestId("team-summary")).toContainText("poznámka");
    await expect(card.getByLabel("Poznámky organizátorov")).toHaveValue(/predlžovačku <script>/);

    const member = card.getByTestId("member-card").filter({ hasText: "Ada" });
    await member.getByRole("button", { name: "Spraviť kapitánom" }).click();
    await expect(flash(page)).toHaveText("Kapitán tímu zmenený.");
    await expect(teamCard(teamName).getByTestId("member-card").filter({ hasText: "Ada" })).toContainText("kapitán");

    card = teamCard(teamName);
    await card.getByLabel("Premenovať tím").fill(`${teamName} X`);
    await card.getByRole("button", { name: "Premenovať" }).click();
    await expect(flash(page)).toHaveText("Tím premenovaný.");
    card = teamCard(`${teamName} X`);
    await card.getByLabel("Premenovať tím").fill(teamName);
    await card.getByRole("button", { name: "Premenovať" }).click();
    await expect(teamCard(teamName)).toHaveCount(1);
  });

  test("CSV export: BOM, ; oddeľovač, ochrana proti formula injection", async () => {
    const res = await page.request.get("/admin/export");
    expect(res.status()).toBe(200);
    expect(res.headers()["content-type"]).toContain("text/csv");
    expect(res.headers()["content-disposition"]).toMatch(/^attachment; filename="gamejam-hraci-\d{4}-\d{2}-\d{2}\.csv"$/);
    expect(res.headers()["cache-control"]).toContain("no-store");
    const body = await res.body();
    expect([...body.subarray(0, 3)]).toEqual([0xef, 0xbb, 0xbf]);
    const text = body.toString("utf8").slice(1);
    const [header, ...lines] = text.trim().split("\r\n");
    expect(header.split(";")).toContain("Priezvisko");
    expect(header.split(";").length).toBe(17);
    const evil = lines.find((l) => l.includes("HYPERLINK"))!;
    expect(evil).toBeTruthy();
    expect(evil).toContain(`"'=HYPERLINK(""http://evil"")"`);
    expect(evil).toContain(";'+cmd;");
    expect(evil).toContain(";'@SUM(A1);");
    expect(evil).toContain(";'-laktóza;");
    expect(evil).not.toMatch(/;[=+@-]/);

    const diet = await page.request.get("/admin/export?type=diet");
    expect(diet.status()).toBe(200);
    const dietText = (await diet.body()).toString("utf8");
    expect(dietText.charCodeAt(0)).toBe(0xfeff);
    expect(dietText).toContain("'-laktóza");
    expect(dietText).not.toContain("@example.com");

    const [download] = await Promise.all([page.waitForEvent("download"), page.getByTestId("export-all").click()]);
    expect(download.suggestedFilename()).toMatch(/^gamejam-hraci-\d{4}-\d{2}-\d{2}\.csv$/);
  });

  test("presun hráča medzi nepriradených a zmazanie (dvojkrokové potvrdenie)", async () => {
    const member = (await openTeam(teamName)).getByTestId("member-card").filter({ hasText: "Ada" });
    await member.getByLabel("Presunúť do").selectOption({ label: "medzi nepriradených" });
    await member.getByRole("button", { name: "Presunúť" }).click();
    await expect(soloCard("Ada")).toHaveCount(1);

    const card = soloCard("Ada");
    await card.getByTestId("delete-person").click();
    await expect(card.getByText("Naozaj?")).toBeVisible();
    await card.getByRole("button", { name: "Zrušiť" }).click();
    await expect(card.getByText("Naozaj?")).toBeHidden();
    await card.getByTestId("delete-person").click();
    await card.getByTestId("delete-person-confirm").click();
    await expect(flash(page)).toHaveText("Hráč zmazaný.");
    await expect(soloCard("Ada")).toHaveCount(0);
  });

  test("zmazanie tímu – členovia sa presunú medzi nepriradených", async () => {
    const card = await openTeam(teamName);
    await card.getByTestId("delete-team").click();
    await card.getByTestId("delete-team-confirm").click();
    await expect(flash(page)).toHaveText("Tím zmazaný, členovia sú medzi nepriradenými.");
    await expect(teamCard(teamName)).toHaveCount(0);
    await expect(page.getByTestId("solo-card").filter({ hasText: "Janko" }).first()).toBeVisible();
  });

  test("danger zone vyžaduje presný text VYMAZAŤ; bez session ani bez CSRF tokenu nič nezmaže", async ({ browser }) => {
    const form = page.getByTestId("wipe-form");
    await form.getByLabel(/Pre potvrdenie napíš/).fill("vymazat");
    await form.getByRole("button", { name: "Vymazať všetky dáta" }).click();
    await expect(flash(page)).toContainText("VYMAZAŤ");
    const before = Number(await page.getByTestId("stat-participants").textContent());
    expect(before).toBeGreaterThan(0);

    const anon = await newContext(browser);
    const a = await anon.request.post("/admin/wipe", { form: { confirmText: "VYMAZAŤ" }, maxRedirects: 0 });
    expect(a.status()).toBe(302);
    await anon.close();
    const noCsrf = await page.request.post("/admin/wipe", { form: { confirmText: "VYMAZAŤ" }, maxRedirects: 0 });
    expect(noCsrf.status()).toBe(302);

    await page.reload();
    await expect(page.getByTestId("stat-participants")).toHaveText(String(before));
  });

  test("audit log zaznamenal akcie (bez osobných údajov)", async () => {
    await page.goto("/admin");
    const log = page.getByTestId("audit-log");
    const actions = page.getByTestId("audit-actions");
    for (const a of ["login_ok", "export", "export_diet", "assign", "create_team", "set_leader", "rename_team", "update_notes", "delete_participant", "delete_team"]) {
      await expect(actions.locator(`tr[data-action="${a}"]`).first(), a).toBeVisible();
    }
    await expect(actions.locator('tr[data-action^="login_fail"]')).toHaveCount(0);
    await expect(actions.locator('tr[data-action="assign"]').first()).toContainText("E2E Organizátor");
    const text = (await log.textContent()) ?? "";
    expect(text).not.toContain("@example.com");
    expect(text).not.toContain("Ada");
  });

  test("odhlásenie zneplatní aj skopírovanú session cookie", async ({ browser }) => {
    const cookie = (await ctx.cookies()).find((c) => c.name === "__Host-gj_session");
    expect(cookie?.value).toBeTruthy();
    expect(cookie?.httpOnly).toBe(true);
    expect(cookie?.secure).toBe(true);
    expect(cookie?.sameSite).toBe("Strict");
    const thief = await browser.newContext({
      extraHTTPHeaders: { "x-forwarded-for": freshIp(), cookie: `__Host-gj_session=${cookie!.value}` },
    });
    expect((await thief.request.get("/admin/export", { maxRedirects: 0 })).status()).toBe(200);

    await page.goto("/admin/login");
    await expect(page).toHaveURL(/\/admin$/);

    await page.getByTestId("logout").click();
    await expect(page).toHaveURL(/\/admin\/login$/);
    await expect(flash(page)).toHaveText("Si odhlásený.");
    expect((await thief.request.get("/admin/export", { maxRedirects: 0 })).status()).toBe(302);
    const tp = await thief.newPage();
    await tp.goto("/admin");
    await expect(tp).toHaveURL(/\/admin\/login$/);
    await thief.close();
  });

  test("po odhlásení je admin nedostupný", async () => {
    await page.goto("/admin");
    await expect(page).toHaveURL(/\/admin\/login$/);
    expect((await page.request.get("/admin/export", { maxRedirects: 0 })).status()).toBe(302);
  });
});

test.describe("admin – vymazanie všetkých dát (beží posledné)", () => {
  test("VYMAZAŤ zmaže všetko", async ({ browser }) => {
    const ctx = await newContext(browser);
    const page = await ctx.newPage();
    await login(page);
    await expect(page).toHaveURL(/\/admin$/);
    const form = page.getByTestId("wipe-form");
    await form.getByLabel(/Pre potvrdenie napíš/).fill("VYMAZAŤ");
    await form.getByRole("button", { name: "Vymazať všetky dáta" }).click();
    await expect(flash(page)).toHaveText("Všetky registračné údaje boli vymazané.");
    await expect(page.getByTestId("stat-participants")).toHaveText("0");
    await expect(page.getByTestId("stat-teams")).toHaveText("0");
    await ctx.close();
  });
});
