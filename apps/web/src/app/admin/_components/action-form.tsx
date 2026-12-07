"use client";

import { useActionState, type ReactNode } from "react";
import { useFormStatus } from "react-dom";
import { useRouter } from "next/navigation";
import { adminRequest, formToJson, type AdminResult } from "@/lib/admin-client";

export function ActionForm({
  endpoint,
  method = "POST",
  children,
  className,
  id,
  testId,
}: {
  endpoint: string;
  method?: "POST" | "PUT" | "DELETE";
  children: ReactNode;
  className?: string;
  id?: string;
  testId?: string;
}) {
  const router = useRouter();
  const [state, formAction] = useActionState(async (_prev: AdminResult | null, fd: FormData) => {
    const res = await adminRequest(method, endpoint, formToJson(fd));
    if (res.status === 401) {
      router.replace("/admin/login");
      return res;
    }
    if (res.ok) router.refresh();
    return res;
  }, null);
  return (
    <form action={formAction} className={className} id={id} data-testid={testId}>
      {children}
      <p
        role="status"
        aria-live="polite"
        className={`min-h-0 text-xs empty:hidden ${state?.ok ? "text-lime" : "text-pink"}`}
      >
        {state?.message ?? ""}
      </p>
    </form>
  );
}

export function SubmitButton({
  children,
  variant = "default",
  className = "",
  ...rest
}: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: "default" | "primary" | "danger" }) {
  const { pending } = useFormStatus();
  const styles =
    variant === "primary"
      ? "border-lime bg-lime text-bg hover:bg-ink hover:border-ink"
      : variant === "danger"
        ? "border-[var(--red)] bg-[var(--red)] text-ink hover:bg-pink hover:border-pink"
        : "border-violet bg-window text-ink hover:border-pink";
  return (
    <button
      type="submit"
      disabled={pending || rest.disabled}
      aria-busy={pending}
      className={`border-2 px-3 py-1.5 font-pixel text-xs uppercase tracking-wide shadow-[3px_3px_0_var(--shadow)] transition-colors disabled:cursor-wait disabled:opacity-60 ${styles} ${className}`}
      {...rest}
    >
      {pending ? "…" : children}
    </button>
  );
}
