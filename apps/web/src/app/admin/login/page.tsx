import { Suspense } from "react";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { getAdminUser } from "@/lib/admin-api";
import { LoginForm } from "./login-form";

export default function AdminLoginPage() {
  return (
    <main className="mx-auto flex min-h-dvh max-w-md flex-col justify-center px-4 py-10">
      <div className="border-4 border-violet bg-window p-6 shadow-[6px_6px_0_var(--shadow)]">
        <p className="font-pixel text-xs uppercase tracking-widest text-lime">GameJam 2027</p>
        <h1 className="mb-6 font-pixel text-2xl uppercase text-pink">Admin login</h1>
        <Suspense fallback={<p className="text-sm text-grey">Načítavam…</p>}>
          <DynamicLogin />
        </Suspense>
      </div>
    </main>
  );
}

async function DynamicLogin() {
  await connection();
  let user = null;
  try {
    user = await getAdminUser();
  } catch {
    return (
      <p role="alert" className="text-sm text-pink" data-testid="login-unavailable">
        Prihlásenie je dočasne nedostupné. Skús obnoviť stránku o chvíľu.
      </p>
    );
  }
  if (user) redirect("/admin");
  return <LoginForm />;
}
