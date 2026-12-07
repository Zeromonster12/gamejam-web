import type { ReactNode } from "react";

export type Forms = readonly [one: string, few: string, many: string];
export const PLAYERS: Forms = ["hráč", "hráči", "hráčov"];
export const TEAMS: Forms = ["tím", "tímy", "tímov"];
export const SCHOOLS: Forms = ["škola", "školy", "škôl"];
export const UNASSIGNED: Forms = ["nepriradený", "nepriradení", "nepriradených"];

export function plural(n: number, [one, few, many]: Forms): string {
  if (n === 1) return one;
  if (n >= 2 && n <= 4) return few;
  return many;
}

export const num = (n: number) => n.toLocaleString("sk-SK", { maximumFractionDigits: 1 });

export function Empty({ children = "Zatiaľ žiadne registrácie." }: { children?: ReactNode }) {
  return <p className="text-sm text-grey">{children}</p>;
}

export function BarList({ rows, unit }: { rows: { label: string; value: number; note?: string }[]; unit: Forms }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <ul className="flex flex-col gap-2">
      {rows.map((r) => (
        <li
          key={r.label}
          className="grid grid-cols-[minmax(0,11rem)_1fr_2.5rem] items-center gap-3 text-xs"
          title={`${r.label}: ${r.value} ${plural(r.value, unit)}${r.note ? ` (${r.note})` : ""}`}
        >
          <span className="min-w-0 text-ink">
            {r.label}
            {r.note ? <span className="block text-grey">{r.note}</span> : null}
          </span>
          <span className="h-3 bg-window" aria-hidden>
            <span className="block h-full bg-lime" style={{ width: `${(r.value / max) * 100}%` }} />
          </span>
          <span className="text-right font-pixel text-sm tabular-nums text-ink">{r.value}</span>
        </li>
      ))}
    </ul>
  );
}
