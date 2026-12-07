import { EVENT } from "@/lib/event";
import type { Insights } from "@/lib/insights";
import { h2 } from "../ui";
import { Empty } from "./shared";

export function CoverageSection({ coverage }: { coverage: Insights["coverage"] }) {
  const { roles, teams, summary } = coverage;
  return (
    <section aria-labelledby="coverage-h" className="flex flex-col gap-4" data-testid="coverage">
      <h2 id="coverage-h" className={h2}>
        Pokrytie rolí v tímoch
      </h2>
      <p className="max-w-prose text-xs text-grey">
        Koľko členov tímu uviedlo dané zameranie. Ružová <strong className="text-pink">0</strong> znamená, že rola v
        tíme chýba. Spodný riadok ukazuje nepriradených sólistov, ktorí by ju vedeli doplniť.
      </p>
      {teams.length === 0 ? (
        <Empty>Zatiaľ žiadne tímy.</Empty>
      ) : (
        <div className="overflow-x-auto border-2 border-dim">
          <table className="w-full min-w-[40rem] text-left text-xs">
            <thead className="bg-navy font-pixel uppercase text-grey">
              <tr>
                <th scope="col" className="px-3 py-2">Tím</th>
                <th scope="col" className="px-3 py-2 text-right">Hráči</th>
                {roles.map((r) => (
                  <th key={r.key} scope="col" className="px-3 py-2 text-center">
                    {r.label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {teams.map((t) => (
                <tr key={t.id} className="border-t border-dim" data-testid="coverage-row" data-team-name={t.name}>
                  <th scope="row" className="px-3 py-1.5 font-bold">
                    {t.name}
                  </th>
                  <td
                    className={`px-3 py-1.5 text-right tabular-nums ${t.size < EVENT.team.min ? "text-pink" : ""}`}
                    title={t.size < EVENT.team.min ? "pod minimom" : undefined}
                  >
                    {t.size}/{EVENT.team.max}
                  </td>
                  {roles.map((r) => (
                    <td key={r.key} className="px-3 py-1.5 text-center tabular-nums" data-role={r.key}>
                      {t.counts[r.key] > 0 ? (
                        t.counts[r.key]
                      ) : (
                        <>
                          <strong className={t.size > 0 ? "text-pink" : "font-normal text-dim"}>0</strong>
                          <span className="sr-only"> – chýba</span>
                        </>
                      )}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
            <tfoot className="border-t-4 border-dim bg-window text-grey">
              <tr>
                <th scope="row" colSpan={2} className="px-3 py-1.5 text-left font-normal">
                  Tímov bez tejto roly
                </th>
                {roles.map((r) => (
                  <td key={r.key} className={`px-3 py-1.5 text-center tabular-nums ${summary[r.key].teamsMissing ? "text-pink" : ""}`}>
                    {summary[r.key].teamsMissing}
                  </td>
                ))}
              </tr>
              <tr className="border-t border-dim">
                <th scope="row" colSpan={2} className="px-3 py-1.5 text-left font-normal">
                  Nepriradení s touto rolou
                </th>
                {roles.map((r) => (
                  <td key={r.key} className={`px-3 py-1.5 text-center tabular-nums ${summary[r.key].unassigned ? "text-lime" : ""}`}>
                    {summary[r.key].unassigned}
                  </td>
                ))}
              </tr>
            </tfoot>
          </table>
        </div>
      )}
    </section>
  );
}
