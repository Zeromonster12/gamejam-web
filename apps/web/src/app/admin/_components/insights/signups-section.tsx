import type { Insights } from "@/lib/insights";
import { h2 } from "../ui";
import { Empty, plural, PLAYERS } from "./shared";

export function SignupsSection({ signups }: { signups: Insights["signups"] }) {
  const { buckets, unit, last7Days } = signups;
  const total = buckets.reduce((s, b) => s + b.count, 0);
  const max = Math.max(1, ...buckets.map((b) => b.count));
  const peak = buckets.reduce<(typeof buckets)[number] | null>((best, b) => (!best || b.count > best.count ? b : best), null);
  return (
    <section aria-labelledby="signups-h" className="flex flex-col gap-4" data-testid="signups">
      <h2 id="signups-h" className={h2}>
        Registrácie v čase
      </h2>
      <p className="text-xs text-grey">
        Prihlásení hráči {unit === "day" ? "podľa dňa" : "podľa týždňa (posledných 26 týždňov)"}. Za posledných 7 dní:{" "}
        <strong className="text-ink" data-testid="signups-7d">
          {last7Days}
        </strong>
        {peak && peak.count > 0 ? (
          <>
            {" "}
            · najviac {peak.count} {plural(peak.count, PLAYERS)} ({peak.label})
          </>
        ) : null}
      </p>
      {buckets.length === 0 ? (
        <Empty>Zatiaľ žiadne registrácie.</Empty>
      ) : (
        <figure className="flex flex-col gap-1">
          <div className="flex h-36 gap-2">
            <div className="flex w-6 flex-col justify-between text-right font-pixel text-[10px] text-grey" aria-hidden>
              <span>{max}</span>
              <span>0</span>
            </div>
            <ol className="flex h-full flex-1 items-end gap-[2px] border-b-2 border-l-2 border-dim">
              {buckets.map((b) => (
                <li
                  key={b.key}
                  className="group flex h-full min-w-0 max-w-12 flex-1 items-end"
                  title={`${b.label}: ${b.count} ${plural(b.count, PLAYERS)}`}
                >
                  <span
                    className="block w-full bg-lime group-hover:bg-pink"
                    style={{ height: `${(b.count / max) * 100}%`, minHeight: b.count > 0 ? 2 : 0 }}
                    aria-hidden
                  />
                  <span className="sr-only">
                    {b.label}: {b.count}
                  </span>
                </li>
              ))}
            </ol>
          </div>
          <div className="flex justify-between pl-8 text-[10px] text-grey" aria-hidden>
            <span>{buckets[0].label}</span>
            {buckets.length > 1 ? <span>{buckets[buckets.length - 1].label}</span> : null}
          </div>
          <figcaption className="sr-only">
            Registrácie {unit === "day" ? "podľa dňa" : "podľa týždňa"}, spolu {total}.
          </figcaption>
        </figure>
      )}
    </section>
  );
}
