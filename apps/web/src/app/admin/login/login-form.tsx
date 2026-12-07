"use client";

import { useActionState } from "react";
import { useRouter } from "next/navigation";
import { adminRequest } from "@/lib/admin-client";
import { SubmitButton } from "../_components/action-form";

const input = "border-2 border-violet bg-bg px-3 py-2 font-mono text-ink outline-none focus:border-lime";

type LoginState = { ok: false; message: string; email: string } | null;

export function LoginForm() {
  const router = useRouter();
  const [state, formAction] = useActionState(async (_prev: LoginState, fd: FormData): Promise<LoginState> => {
    const email = String(fd.get("email") ?? "");
    const res = await adminRequest("POST", "/api/admin/login", { email, password: String(fd.get("password") ?? "") });
    if (res.ok) {
      router.replace("/admin");
      return null;
    }
    return { ok: false, message: res.message || "Prihlásenie zlyhalo.", email };
  }, null);
  const invalid = state && !state.ok;
  return (
    <form action={formAction} className="flex flex-col gap-4" noValidate>
      <label htmlFor="email" className="font-pixel text-sm uppercase text-grey">
        E-mail
      </label>
      <input
        id="email"
        name="email"
        type="email"
        required
        autoComplete="username"
        maxLength={254}
        defaultValue={state?.email}
        aria-invalid={invalid ? true : undefined}
        aria-describedby={invalid ? "login-error" : undefined}
        className={input}
      />
      <label htmlFor="password" className="font-pixel text-sm uppercase text-grey">
        Heslo
      </label>
      <input
        id="password"
        name="password"
        type="password"
        required
        autoComplete="current-password"
        maxLength={256}
        aria-invalid={invalid ? true : undefined}
        aria-describedby={invalid ? "login-error" : undefined}
        className={input}
      />
      {invalid ? (
        <p id="login-error" role="alert" className="text-sm text-pink">
          {state.message}
        </p>
      ) : null}
      <SubmitButton variant="primary" className="self-start">
        Prihlásiť
      </SubmitButton>
    </form>
  );
}
