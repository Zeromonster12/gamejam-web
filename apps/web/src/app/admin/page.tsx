import { Suspense } from "react";
import { getAdminOverview } from "@/lib/admin-api";
import { EVENT } from "@/lib/event";
import { RETENTION_LABEL } from "@/lib/legal";
import { ActionForm, SubmitButton } from "./_components/action-form";
import { AuditTable } from "./_components/audit-table";
import { fmtDate } from "./_components/format";
import { LogoutButton } from "./_components/logout-button";
import { SoloSection } from "./_components/solo-section";
import { TeamCard } from "./_components/team-card";
import { ToggleAll } from "./_components/toggle-all";
import { h2, input, linkBtn, Stat } from "./_components/ui";

export default function AdminPage() {
  return (
    <Suspense fallback={<AdminLoading />}>
      <Dashboard />
    </Suspense>
  );
}

function AdminLoading() {
  return (
    <main className="mx-auto max-w-6xl px-4 py-10">
      <p className="font-pixel text-sm uppercase text-grey" role="status">
        Načítavam admin…
      </p>
    </main>
  );
}

async function Dashboard() {
  const data = await getAdminOverview();
  const open = data.registrationOpen;
  const retention = data.retention.deadline;
  const retentionOver = data.retention.over;
  const teamOptions = data.teams.map((t) => ({ id: t.id, label: `${t.name} (${t.members.length}/${EVENT.team.max})` }));

  return (
    <main className="mx-auto flex max-w-6xl flex-col gap-10 px-4 py-6 sm:py-10">
      <header className="flex flex-wrap items-end justify-between gap-4 border-b-4 border-violet pb-4">
        <div>
          <p className="font-pixel text-xs uppercase tracking-widest text-lime">{EVENT.name}</p>
          <h1 className="font-pixel text-3xl uppercase text-pink sm:text-4xl">Admin panel</h1>
          <p className="mt-1 text-xs text-grey">
            Registrácia je{" "}
            <strong className={open ? "text-lime" : "text-pink"}>{open ? "otvorená" : "uzavretá"}</strong>.
          </p>
        </div>
        <nav aria-label="Admin akcie" className="flex flex-wrap gap-2">
          <a href="/admin/prehlad" className={`${linkBtn} border-lime`} data-testid="insights-link">
            Prehľad a alergie
          </a>
          <a href="/api/admin/export" download className={linkBtn} data-testid="export-all">
            Export CSV
          </a>
          <a href="/api/admin/export?type=diet" download className={linkBtn}>
            Export strava/alergie
          </a>
          <LogoutButton className={linkBtn} />
        </nav>
      </header>

      {retentionOver ? (
        <div role="alert" className="border-4 border-pink bg-shadow p-4 text-sm" data-testid="retention-banner">
          <p className="font-pixel uppercase text-pink">Uplynula lehota uchovávania údajov</p>
          <p className="mt-1">
            Formulár sľubuje vymazanie údajov najneskôr {RETENTION_LABEL} po evente (do {fmtDate.format(retention)}). Stiahni, čo ešte
            potrebuješ, a v Danger zone nižšie vymaž všetky dáta.
          </p>
        </div>
      ) : (
        <p className="text-xs text-grey" data-testid="retention-info">
          Lehota uchovávania údajov: do {fmtDate.format(retention)} ({RETENTION_LABEL} po evente) – potom vymaž dáta v Danger
          zone.
        </p>
      )}

      <section aria-labelledby="stats-h">
        <h2 id="stats-h" className="sr-only">
          Prehľad
        </h2>
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" data-testid="stats">
          <Stat label="Tímy" value={data.stats.teams} testId="stat-teams" />
          <Stat label="Hráči" value={data.stats.participants} testId="stat-participants" />
          <Stat label="Nepriradení sólisti" value={data.stats.unassigned} accent testId="stat-unassigned" />
          <Stat label="Mladiství (súhlas zástupcu)" value={data.stats.minors} testId="stat-minors" />
          <Stat label="S alergiami" value={data.stats.allergies} testId="stat-allergies" href="/admin/prehlad#alergie" />
        </dl>
      </section>

      <SoloSection solo={data.solo} teamOptions={teamOptions} />

      <section aria-labelledby="teams-h" className="flex flex-col gap-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <h2 id="teams-h" className={h2}>
            Tímy <span className="text-grey">({data.teams.length})</span>
          </h2>
          {data.teams.length > 0 ? <ToggleAll targetId="team-list" /> : null}
        </div>
        {data.teams.length === 0 ? <p className="text-sm text-grey">Zatiaľ žiadne tímy.</p> : null}
        <div id="team-list" className="grid gap-4">
          {data.teams.map((t) => (
            <TeamCard key={t.id} team={t} teamOptions={teamOptions} />
          ))}
        </div>
      </section>

      <section aria-labelledby="audit-h" className="flex flex-col gap-3" data-testid="audit-log">
        <h2 id="audit-h" className={h2}>
          Audit log
        </h2>
        <h3 className="font-pixel text-xs uppercase text-grey">
          Akcie organizátorov <span className="normal-case">(posledných {data.audit.actions.length})</span>
        </h3>
        <AuditTable entries={data.audit.actions} testId="audit-actions" />
        <h3 className="mt-2 font-pixel text-xs uppercase text-grey">Neúspešné prihlásenia</h3>
        <p className="text-xs" data-testid="audit-failed-24h">
          Za posledných 24 h:{" "}
          <strong className={data.audit.failedLast24h.attempts > 0 ? "text-pink" : "text-ink"}>
            {data.audit.failedLast24h.attempts}
          </strong>{" "}
          neúspešných pokusov z {data.audit.failedLast24h.sources} zariadení.
        </p>
        <AuditTable entries={data.audit.failures} testId="audit-failures" />
      </section>

      <section aria-labelledby="danger-h" className="border-4 border-[var(--red)] bg-shadow p-4 sm:p-6">
        <h2 id="danger-h" className="font-pixel text-xl uppercase text-pink">
          Danger zone
        </h2>
        <p className="mt-2 max-w-prose text-sm text-grey">
          Po skončení eventu (a vyhodnotení) vymaž všetky osobné údaje – registrácie, tímy, hráčov aj záznamy o
          prihláseniach. Akcia je nevratná. Najprv si stiahni export, ak ho ešte potrebuješ.
        </p>
        <ActionForm endpoint="/api/admin/wipe" className="mt-4 flex flex-wrap items-end gap-3" testId="wipe-form">
          <label className="flex flex-col gap-1 text-xs text-grey">
            Pre potvrdenie napíš <strong className="text-ink">VYMAZAŤ</strong>
            <input name="confirmText" autoComplete="off" required className={input} />
          </label>
          <SubmitButton variant="danger">Vymazať všetky dáta</SubmitButton>
        </ActionForm>
      </section>
    </main>
  );
}
