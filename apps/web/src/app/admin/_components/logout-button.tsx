"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { adminRequest } from "@/lib/admin-client";

export function LogoutButton({ className }: { className: string }) {
  const [busy, setBusy] = useState(false);
  const router = useRouter();
  return (
    <button
      type="button"
      className={className}
      data-testid="logout"
      disabled={busy}
      onClick={async () => {
        setBusy(true);
        await adminRequest("POST", "/api/admin/logout");
        router.replace("/admin/login");
        router.refresh();
      }}
    >
      Odhlásiť
    </button>
  );
}
