import { createHash } from "node:crypto";

export const REACT_SHELL_INLINE_SCRIPTS = ["requestAnimationFrame(function(){$RT=performance.now()});"];

const shellHashes = REACT_SHELL_INLINE_SCRIPTS.map(
  (s) => `'sha256-${createHash("sha256").update(s).digest("base64")}'`,
).join(" ");

export function buildCsp({ nonce, isDev }: { nonce: string | null; isDev: boolean }): string {
  const script = nonce ? `'self' 'nonce-${nonce}' ${shellHashes}` : `'self' 'unsafe-inline'`;
  const directives = [
    `default-src 'self'`,
    `script-src ${script}${isDev ? " 'unsafe-eval'" : ""}`,
    `style-src 'self' 'unsafe-inline'`,
    `img-src 'self' blob: data:`,
    `font-src 'self'`,
    `connect-src 'self'${isDev ? " ws: wss:" : ""}`,
    `media-src 'self'`,
    `object-src 'none'`,
    `base-uri 'self'`,
    `form-action 'self'`,
    `frame-ancestors 'none'`,
    `frame-src 'none'`,
    `worker-src 'self' blob:`,
    `manifest-src 'self'`,
  ];
  if (!isDev) directives.push("upgrade-insecure-requests");
  return directives.join("; ");
}
