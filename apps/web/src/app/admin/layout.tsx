import type { Metadata } from "next";
import { connection } from "next/server";

export const metadata: Metadata = {
  title: "Admin – GameJam 2027",
  robots: { index: false, follow: false, nocache: true, googleBot: { index: false, follow: false } },
  referrer: "same-origin",
};

export const instant = false;

export default async function AdminLayout({ children }: LayoutProps<"/admin">) {
  await connection();
  return <div className="min-h-dvh bg-bg text-ink font-mono">{children}</div>;
}
