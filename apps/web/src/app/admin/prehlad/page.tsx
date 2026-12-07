import type { Metadata } from "next";
import { Suspense } from "react";
import { getAdminInsights } from "@/lib/admin-api";
import { EVENT } from "@/lib/event";
import { ADULT_AGE } from "@/lib/validation";
import { AllergiesSection } from "../_components/insights/allergies-section";
import { AgeSection, FocusSection, SchoolsSection, TeamSizesSection } from "../_components/insights/breakdowns";
import { CoverageSection } from "../_components/insights/coverage-section";
import { MinorsSection } from "../_components/insights/minors-section";
import { num } from "../_components/insights/shared";
import { SignupsSection } from "../_components/insights/signups-section";
import { linkBtn, Stat } from "../_components/ui";

export const metadata: Metadata = { title: `Prehľad – Admin – ${EVENT.name}` };

export default function InsightsPage() {
  return (
    <Suspense
      fallback={
        <main className="mx-auto max-w-6xl px-4 py-10">
          <p className="font-pixel text-sm uppercase text-grey" role="status">
            Načítavam prehľad…
          </p>
        </main>
      }
    >
      <Overview />
    </Suspense>
  );
}

async function Overview() {
  const d = await getAdminInsights();
  const { totals, teamHealth } = d;

  return (
    <main className="mx-auto flex max-w-6xl flex-col gap-10 px-4 py-6 sm:py-10">
      <header className="flex flex-wrap items-end justify-between gap-4 border-b-4 border-violet pb-4">
        <div>
          <p className="font-pixel text-xs uppercase tracking-widest text-lime">{EVENT.name}</p>
          <h1 className="font-pixel text-3xl uppercase text-pink sm:text-4xl">Prehľad</h1>
          <p className="mt-1 text-xs text-grey">Súhrn registrácií pre organizátorov, aktuálny k času načítania stránky.</p>
        </div>
        <nav aria-label="Admin navigácia" className="flex flex-wrap gap-2">
          <a href="/admin" className={linkBtn} data-testid="back-to-admin">
            ← Správa tímov
          </a>
          <a href="/api/admin/export?type=diet" download className={linkBtn}>
            Export strava/alergie
          </a>
        </nav>
      </header>

      <section aria-labelledby="kpi-h">
        <h2 id="kpi-h" className="sr-only">
          Kľúčové čísla
        </h2>
        <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4" data-testid="insights-stats">
          <Stat label="Hráči" value={totals.participants} testId="ins-participants" />
          <Stat label="Tímy" value={totals.teams} testId="ins-teams" />
          <Stat label="Nepriradení sólisti" value={totals.unassigned} accent href="/admin#solo-h" testId="ins-unassigned" />
          <Stat label={`Tímy pod minimom (< ${EVENT.team.min})`} value={teamHealth.belowMin} accent testId="ins-below-min" />
          <Stat label="Priemerná veľkosť tímu" value={teamHealth.avgSize === null ? "—" : num(teamHealth.avgSize)} />
          <Stat label={`Mladiství (< ${ADULT_AGE})`} value={totals.minors} href="#mladistvi" testId="ins-minors" />
          <Stat label="S alergiami / stravou" value={totals.allergies} href="#alergie" testId="ins-allergies" />
          <Stat label="Bez e-mailu" value={totals.withoutEmail} testId="ins-no-email" />
        </dl>
      </section>

      <AllergiesSection allergies={d.allergies} />
      <CoverageSection coverage={d.coverage} />

      <div className="grid gap-10 lg:grid-cols-2">
        <FocusSection participants={totals.participants} focus={d.focus} />
        <TeamSizesSection teams={totals.teams} teamHealth={teamHealth} />
        <AgeSection ages={d.ages} />
        <SchoolsSection participants={totals.participants} schoolTypes={d.schoolTypes} schools={d.schools} />
      </div>

      <SignupsSection signups={d.signups} />
      <MinorsSection minors={d.minors} />
    </main>
  );
}
