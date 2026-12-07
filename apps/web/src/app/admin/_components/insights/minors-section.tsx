import type { Insights } from "@/lib/insights";
import { ADULT_AGE } from "@/lib/validation";
import { h2 } from "../ui";
import { Empty } from "./shared";

export function MinorsSection({ minors }: { minors: Insights["minors"] }) {
  return (
    <section id="mladistvi" aria-labelledby="minors-h" className="flex scroll-mt-6 flex-col gap-4" data-testid="minors">
      <h2 id="minors-h" className={h2}>
        Mladiství <span className="text-grey">({minors.length})</span>
      </h2>
      <p className="max-w-prose text-xs text-grey">
        Pri príchode treba od každého podpísaný súhlas zákonného zástupcu – zoznam na kontrolu pri registrácii na mieste.
      </p>
      {minors.length === 0 ? (
        <Empty>Žiadni hráči pod {ADULT_AGE} rokov.</Empty>
      ) : (
        <div className="overflow-x-auto border-2 border-dim">
          <table className="w-full min-w-[40rem] text-left text-xs" data-testid="minors-table">
            <thead className="bg-navy font-pixel uppercase text-grey">
              <tr>
                <th scope="col" className="px-3 py-2">Hráč</th>
                <th scope="col" className="px-3 py-2">Vek</th>
                <th scope="col" className="px-3 py-2">Tím</th>
                <th scope="col" className="px-3 py-2">Zákonný zástupca</th>
                <th scope="col" className="px-3 py-2">Kontakt</th>
                <th scope="col" className="px-3 py-2">Súhlas vo formulári</th>
              </tr>
            </thead>
            <tbody>
              {minors.map((p) => (
                <tr key={p.id} className="border-t border-dim align-top">
                  <td className="whitespace-nowrap px-3 py-1.5 font-bold">
                    {p.firstName} {p.lastName}
                  </td>
                  <td className="px-3 py-1.5 tabular-nums">{p.age}</td>
                  <td className="px-3 py-1.5">{p.teamName ?? <span className="text-grey">nepriradený</span>}</td>
                  <td className="px-3 py-1.5">{p.guardianName ?? "—"}</td>
                  <td className="break-words px-3 py-1.5">{p.guardianContact ?? "—"}</td>
                  <td className={`px-3 py-1.5 ${p.guardianConsent ? "text-lime" : "text-pink"}`}>
                    {p.guardianConsent ? "áno" : "chýba"}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
