import type { Insights } from "@/lib/insights";
import { ADULT_AGE } from "@/lib/validation";
import { Badge, h2 } from "../ui";
import { Empty } from "./shared";

export function AllergiesSection({ allergies }: { allergies: Insights["allergies"] }) {
  const { people, items } = allergies;
  return (
    <section id="alergie" aria-labelledby="alergie-h" className="flex scroll-mt-6 flex-col gap-4" data-testid="allergies">
      <h2 id="alergie-h" className={h2}>
        Strava a alergie <span className="text-grey">({people.length})</span>
      </h2>
      <p className="max-w-prose text-xs text-grey">
        Údaje o zdraví – len pre organizátorov a catering. Pre catering použi „Export strava/alergie“ (bez kontaktov),
        snímky obrazovky ďalej neposielaj.
      </p>
      {people.length === 0 ? (
        <Empty>Nikto zatiaľ neuviedol alergie ani špeciálnu stravu.</Empty>
      ) : (
        <>
          {items.length > 0 ? (
            <div>
              <h3 className="font-pixel text-xs uppercase text-grey">Najčastejšie položky (orientačne podľa textu)</h3>
              <ul className="mt-2 flex flex-wrap gap-2" data-testid="allergy-items">
                {items.slice(0, 20).map((i) => (
                  <li key={i.label} className="border-2 border-[var(--gold)] bg-window px-2 py-1 text-xs">
                    {i.label} <span className="font-pixel text-[var(--gold)]">×{i.count}</span>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}
          <div className="overflow-x-auto border-2 border-dim">
            <table className="w-full min-w-[32rem] text-left text-xs" data-testid="allergies-table">
              <thead className="bg-navy font-pixel uppercase text-grey">
                <tr>
                  <th scope="col" className="px-3 py-2">Hráč</th>
                  <th scope="col" className="px-3 py-2">Tím</th>
                  <th scope="col" className="px-3 py-2">Vek</th>
                  <th scope="col" className="px-3 py-2">Alergie / strava</th>
                </tr>
              </thead>
              <tbody>
                {people.map((p) => (
                  <tr key={p.id} className="border-t border-dim align-top">
                    <td className="whitespace-nowrap px-3 py-1.5 font-bold">
                      {p.firstName} {p.lastName}
                    </td>
                    <td className="px-3 py-1.5">{p.teamName ?? <span className="text-grey">nepriradený</span>}</td>
                    <td className="px-3 py-1.5 tabular-nums">
                      {p.age} {p.age < ADULT_AGE ? <Badge tone="pink">&lt;{ADULT_AGE}</Badge> : null}
                    </td>
                    <td className="whitespace-pre-line break-words px-3 py-1.5 text-[var(--gold)]">{p.allergies}</td>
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
