import type { AuditEntry } from "@/lib/admin-api";
import { fmtDateTime } from "./format";

export function AuditTable({ entries, testId }: { entries: AuditEntry[]; testId: string }) {
  if (entries.length === 0) {
    return (
      <p className="text-sm text-grey" data-testid={testId}>
        Zatiaľ žiadne záznamy.
      </p>
    );
  }
  return (
    <div className="overflow-x-auto border-2 border-dim">
      <table className="w-full min-w-[28rem] text-left text-xs" data-testid={testId}>
        <thead className="bg-navy font-pixel uppercase text-grey">
          <tr>
            <th scope="col" className="px-3 py-2">Čas</th>
            <th scope="col" className="px-3 py-2">Akcia</th>
            <th scope="col" className="px-3 py-2">Kto</th>
            <th scope="col" className="px-3 py-2">Zariadenie</th>
          </tr>
        </thead>
        <tbody>
          {entries.map((a) => (
            <tr key={a.id} className="border-t border-dim" data-action={a.action}>
              <td className="whitespace-nowrap px-3 py-1.5 text-grey">{fmtDateTime.format(a.createdAt)}</td>
              <td className="px-3 py-1.5">{a.label}</td>
              <td className="px-3 py-1.5">{a.user ?? "—"}</td>
              <td className="px-3 py-1.5 font-mono text-grey">{a.ip}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
