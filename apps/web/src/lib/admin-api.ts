import "server-only";

import { headers } from "next/headers";
import { redirect } from "next/navigation";
import { apiUrl } from "./api-server";
import { computeInsights, type Insights } from "./insights";
import type { FOCUS_OPTIONS, SCHOOL_TYPES } from "./validation";
import { ADULT_AGE } from "./validation";

export type AdminParticipant = {
  id: string;
  teamId: string | null;
  origin: "team" | "solo";
  isLeader: boolean;
  firstName: string;
  lastName: string;
  email: string | null;
  age: number;
  schoolType: (typeof SCHOOL_TYPES)[number];
  schoolName: string;
  focus: (typeof FOCUS_OPTIONS)[number][];
  focusNote: string | null;
  allergies: string | null;
  guardianName: string | null;
  guardianContact: string | null;
  guardianConsent: boolean;
  createdAt: Date;
};

export type AdminTeam = {
  id: string;
  name: string;
  origin: "registration" | "admin";
  notes: string | null;
  createdAt: Date;
  members: AdminParticipant[];
};

export type AuditEntry = {
  id: string;
  action: string;
  label: string;
  ip: string;
  user: string | null;
  createdAt: Date;
};

export type AdminOverview = {
  registrationOpen: boolean;
  audit: { actions: AuditEntry[]; failures: AuditEntry[]; failedLast24h: { attempts: number; sources: number } };
  retention: { deadline: Date; over: boolean };
  teams: AdminTeam[];
  solo: AdminParticipant[];
  stats: { teams: number; participants: number; unassigned: number; minors: number; allergies: number };
};

export type AdminUser = { id: number; name: string; email: string };

type Raw<T> = Omit<T, "createdAt"> & { createdAt: string };
type RawOverview = {
  registrationOpen: boolean;
  retention: { deadline: string; over: boolean };
  teams: Raw<Omit<AdminTeam, "members">>[];
  participants: Raw<AdminParticipant>[];
  audit: { actions: Raw<AuditEntry>[]; failures: Raw<AuditEntry>[]; failedLast24h: { attempts: number; sources: number } };
};

class Unauthorized extends Error {}

function siteOrigin(): string {
  return (process.env.SITE_URL || "http://localhost").replace(/\/+$/, "");
}

const SESSION_COOKIE = process.env.ADMIN_SESSION_COOKIE || "__Host-gj_session";

function hasSessionCookie(cookie: string): boolean {
  return cookie.split(";").some((c) => c.trim().startsWith(`${SESSION_COOKIE}=`));
}

async function adminFetch(path: string): Promise<Response> {
  const h = await headers();
  const cookie = h.get("cookie") ?? "";
  if (!hasSessionCookie(cookie)) throw new Unauthorized();
  const forwardedFor = h.get("x-forwarded-for");
  const res = await fetch(apiUrl(path), {
    cache: "no-store",
    signal: AbortSignal.timeout(10_000),
    headers: {
      Accept: "application/json",
      Cookie: cookie,
      Referer: `${siteOrigin()}/admin`,
      ...(forwardedFor ? { "X-Forwarded-For": forwardedFor } : {}),
    },
  });
  if (res.status === 401 || res.status === 419) throw new Unauthorized();
  if (!res.ok) throw new Error(`admin api ${path}: HTTP ${res.status}`);
  return res;
}

const toDate = <T extends { createdAt: string }>(r: T) => ({ ...r, createdAt: new Date(r.createdAt) });

async function loadOverview(): Promise<RawOverview> {
  try {
    return (await (await adminFetch("/api/admin/overview")).json()) as RawOverview;
  } catch (err) {
    if (err instanceof Unauthorized) redirect("/admin/login");
    throw err;
  }
}

export async function getAdminUser(): Promise<AdminUser | null> {
  try {
    const body = (await (await adminFetch("/api/admin/me")).json()) as { user?: AdminUser };
    return body.user ?? null;
  } catch (err) {
    if (err instanceof Unauthorized) return null;
    throw err;
  }
}

export async function getAdminOverview(): Promise<AdminOverview> {
  const raw = await loadOverview();
  const people = raw.participants.map(toDate);
  const byTeam = new Map<string, AdminParticipant[]>();
  const solo: AdminParticipant[] = [];
  for (const p of people) {
    if (p.teamId) {
      const list = byTeam.get(p.teamId) ?? [];
      list.push(p);
      byTeam.set(p.teamId, list);
    } else solo.push(p);
  }
  return {
    registrationOpen: raw.registrationOpen,
    retention: { deadline: new Date(raw.retention.deadline), over: raw.retention.over },
    audit: {
      actions: raw.audit.actions.map(toDate),
      failures: raw.audit.failures.map(toDate),
      failedLast24h: raw.audit.failedLast24h,
    },
    teams: raw.teams.map((t) => ({ ...toDate(t), members: byTeam.get(t.id) ?? [] })),
    solo,
    stats: {
      teams: raw.teams.length,
      participants: people.length,
      unassigned: solo.length,
      minors: people.filter((p) => p.age < ADULT_AGE).length,
      allergies: people.filter((p) => !!p.allergies).length,
    },
  };
}

export async function getAdminInsights(): Promise<Insights> {
  const raw = await loadOverview();
  const people = raw.participants.map(toDate).sort((a, b) => a.createdAt.getTime() - b.createdAt.getTime());
  return computeInsights(
    raw.teams.map((t) => ({ id: t.id, name: t.name })),
    people,
  );
}
