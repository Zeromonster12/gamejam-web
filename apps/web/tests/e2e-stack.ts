import { execFileSync } from "node:child_process";
import path from "node:path";

const ROOT = path.resolve(__dirname, "../../..");
export const E2E_BASE_URL = "http://localhost:8080";
export const E2E_ADMIN_EMAIL = "e2e-organizator@example.com";
export const E2E_ADMIN_PASSWORD = "e2e-admin-heslo-123456";

function compose(args: string[], input?: string): string {
  return execFileSync(
    "docker",
    ["compose", "-p", "gamejam-e2e", "--env-file", path.join(ROOT, "docker/e2e.env"), "-f", path.join(ROOT, "docker-compose.yml"), ...args],
    { cwd: ROOT, input, stdio: input === undefined ? ["ignore", "pipe", "inherit"] : ["pipe", "pipe", "inherit"], encoding: "utf8" },
  );
}

async function waitFor(url: string, timeoutMs: number) {
  const until = Date.now() + timeoutMs;
  while (Date.now() < until) {
    try {
      const res = await fetch(url);
      if (res.ok) return;
    } catch {
    }
    await new Promise((r) => setTimeout(r, 1000));
  }
  throw new Error(`E2E stack nenabehol: ${url}`);
}

export async function startStack() {
  if (!process.env.E2E_KEEP_STACK) compose(["down", "-v", "--remove-orphans"]);
  compose(["up", "-d", ...(process.env.E2E_NO_BUILD ? [] : ["--build"]), "caddy", "web", "api"]);
  await waitFor(`${E2E_BASE_URL}/api/health`, 180_000);
  await waitFor(`${E2E_BASE_URL}/robots.txt`, 120_000);
  compose(["exec", "-T", "api", "php", "artisan", "admin:create", E2E_ADMIN_EMAIL, "--name=E2E Organizátor", "--password-stdin"], E2E_ADMIN_PASSWORD);
}

export function stopStack() {
  if (process.env.E2E_KEEP_STACK) return;
  compose(["down", "-v", "--remove-orphans"]);
}
