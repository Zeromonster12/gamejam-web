import { NextResponse, type NextRequest } from "next/server";
import { buildCsp } from "@/lib/csp";

const ADMIN_SESSION_COOKIE = process.env.ADMIN_SESSION_COOKIE || "__Host-gj_session";

export async function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const isAdmin = pathname === "/admin" || pathname.startsWith("/admin/");
  const isDev = process.env.NODE_ENV === "development";

  if (isAdmin) {
    const isLogin = pathname === "/admin/login";
    if (!isLogin && !request.cookies.has(ADMIN_SESSION_COOKIE)) {
      return withNoStore(NextResponse.redirect(new URL("/admin/login", request.url)));
    }

    const nonce = Buffer.from(crypto.getRandomValues(new Uint8Array(16))).toString("base64");
    const csp = buildCsp({ nonce, isDev });
    const requestHeaders = new Headers(request.headers);
    requestHeaders.set("x-nonce", nonce);
    requestHeaders.set("Content-Security-Policy", csp);
    const res = NextResponse.next({ request: { headers: requestHeaders } });
    res.headers.set("Content-Security-Policy", csp);
    return withNoStore(res);
  }

  const res = NextResponse.next();
  res.headers.set("Content-Security-Policy", buildCsp({ nonce: null, isDev }));
  return res;
}

function withNoStore(res: NextResponse) {
  res.headers.set("Cache-Control", "no-store, max-age=0");
  res.headers.set("X-Robots-Tag", "noindex, nofollow, noarchive");
  return res;
}

export const config = {
  matcher: [
    "/admin",
    "/admin/:path*",
    {
      source: "/((?!admin(?:/|$)|_next/static|_next/image|favicon.ico|partners/|fonts/|.*\\.(?:png|jpg|jpeg|gif|svg|webp|avif|ico|woff2?|txt|xml)$).*)",
      missing: [
        { type: "header", key: "next-router-prefetch" },
        { type: "header", key: "purpose", value: "prefetch" },
      ],
    },
  ],
};
