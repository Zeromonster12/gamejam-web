import { EVENT } from "@/lib/event";
import type { Insights } from "@/lib/insights";
import { h2 } from "../ui";
import { BarList, Empty, num, plural, PLAYERS, SCHOOLS, TEAMS, UNASSIGNED } from "./shared";

export function FocusSection({ participants, focus }: { participants: number; focus: Insights["focus"] }) {
  return (
    <section aria-labelledby="focus-h" className="flex flex-col gap-4" data-testid="focus-chart">
      <h2 id="focus-h" className={h2}>
        Zameranie hráčov
      </h2>
      <p className="text-xs text-grey">Hráč môže mať viac zameraní, súčet preto nesedí s počtom hráčov.</p>
      {participants === 0 ? (
        <Empty />
      ) : (
        <BarList
          unit={PLAYERS}
          rows={focus.map((f) => ({
            label: f.label,
            value: f.total,
            note: f.unassigned ? `z toho ${f.unassigned} ${plural(f.unassigned, UNASSIGNED)}` : undefined,
          }))}
        />
      )}
    </section>
  );
}

export function TeamSizesSection({ teams, teamHealth }: { teams: number; teamHealth: Insights["teamHealth"] }) {
  return (
    <section aria-labelledby="sizes-h" className="flex flex-col gap-4" data-testid="team-sizes">
      <h2 id="sizes-h" className={h2}>
        Veľkosť tímov
      </h2>
      <p className="text-xs text-grey">
        Tím môže mať {EVENT.team.min}–{EVENT.team.max} hráčov. Plných tímov: {teamHealth.full}.
      </p>
      {teams === 0 ? (
        <Empty>Zatiaľ žiadne tímy.</Empty>
      ) : (
        <BarList
          unit={TEAMS}
          rows={teamHealth.sizes
            .filter((s) => s.size > 0 || s.count > 0)
            .map((s) => ({
              label: `${s.size} ${plural(s.size, PLAYERS)}`,
              value: s.count,
              note: s.size < EVENT.team.min ? "pod minimom" : s.size >= EVENT.team.max ? "plný tím" : undefined,
            }))}
        />
      )}
    </section>
  );
}

export function AgeSection({ ages }: { ages: Insights["ages"] }) {
  return (
    <section aria-labelledby="age-h" className="flex flex-col gap-4" data-testid="age-chart">
      <h2 id="age-h" className={h2}>
        Vek
      </h2>
      {ages === null ? (
        <Empty />
      ) : (
        <>
          <p className="text-xs text-grey">
            Najmladší <strong className="text-ink">{ages.min}</strong> · medián{" "}
            <strong className="text-ink">{num(ages.median)}</strong> · najstarší{" "}
            <strong className="text-ink">{ages.max}</strong>
          </p>
          <BarList unit={PLAYERS} rows={ages.bands.map((b) => ({ label: `${b.label} r.`, value: b.count }))} />
        </>
      )}
    </section>
  );
}

export function SchoolsSection({
  participants,
  schoolTypes,
  schools,
}: {
  participants: number;
  schoolTypes: Insights["schoolTypes"];
  schools: Insights["schools"];
}) {
  return (
    <section aria-labelledby="schools-h" className="flex flex-col gap-4" data-testid="schools">
      <h2 id="schools-h" className={h2}>
        Školy
      </h2>
      {participants === 0 ? (
        <Empty />
      ) : (
        <>
          <BarList unit={PLAYERS} rows={schoolTypes.map((s) => ({ label: s.label, value: s.count }))} />
          <div className="overflow-x-auto border-2 border-dim">
            <table className="w-full text-left text-xs">
              <caption className="bg-navy px-3 py-2 text-left font-pixel uppercase text-grey">
                Najčastejšie školy ({schools.distinct} {plural(schools.distinct, SCHOOLS)} spolu)
              </caption>
              <thead className="sr-only">
                <tr>
                  <th scope="col">Škola</th>
                  <th scope="col">Hráči</th>
                </tr>
              </thead>
              <tbody>
                {schools.top.map((s) => (
                  <tr key={s.name} className="border-t border-dim">
                    <td className="px-3 py-1.5">{s.name}</td>
                    <td className="w-12 px-3 py-1.5 text-right font-pixel tabular-nums">{s.count}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      )}
    </section>
  );
}
