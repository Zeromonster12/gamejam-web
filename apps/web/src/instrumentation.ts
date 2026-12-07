export async function register() {
  if (process.env.NEXT_RUNTIME !== "nodejs") return;
  if (process.env.NODE_ENV !== "production") return;
  if (process.env.NEXT_PHASE === "phase-production-build") return;

  if (!process.env.API_INTERNAL_URL) {
    console.warn("[config] API_INTERNAL_URL nie je nastavené – používam http://localhost:8000 (v Dockeri http://api:8000).");
  }
  if (!process.env.SITE_URL) {
    console.warn("[config] SITE_URL nie je nastavené – admin volania do API použijú http://localhost ako Referer.");
  }
}
