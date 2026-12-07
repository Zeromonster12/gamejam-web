"use client";

import { useEffect, useState } from "react";
import { EVENT } from "@/lib/event";
import { fetchRegistrationState, type RegistrationState } from "@/lib/registration-api";
import { PixelWindow } from "@/components/PixelWindow";
import { Reveal } from "@/components/Reveal";
import { RegistrationForm } from "./RegistrationForm";

type GateState = { status: "loading" } | { status: "error" } | { status: "ready"; state: RegistrationState };

function RegistrationGate() {
  const [gate, setGate] = useState<GateState>({ status: "loading" });

  useEffect(() => {
    let active = true;
    fetchRegistrationState()
      .then((state) => active && setGate({ status: "ready", state }))
      .catch(() => active && setGate({ status: "error" }));
    return () => {
      active = false;
    };
  }, []);

  if (gate.status === "loading") return <Loading />;
  if (gate.status === "error") return <Unavailable />;
  if (!gate.state.open || !gate.state.formToken) return <Closed />;
  return <RegistrationForm formToken={gate.state.formToken} />;
}

function Unavailable() {
  return (
    <PixelWindow tab="Error" tabTone="pink" tone="pink" className="form-window closed">
      <div className="closed-body">
        <h2 className="closed-title" tabIndex={-1} data-focus-target="">
          Registrácia je dočasne nedostupná
        </h2>
        <p>Skús obnoviť stránku o chvíľu.</p>
        <p>
          Ak problém pretrváva, napíš nám na{" "}
          <a href={`mailto:${EVENT.contactEmail}`} className="floor-link">
            {EVENT.contactEmail}
          </a>
          .
        </p>
      </div>
    </PixelWindow>
  );
}

function Closed() {
  return (
    <PixelWindow tab="Game over" tabTone="pink" tone="pink" className="form-window closed">
      <div className="closed-body">
        <h2 className="closed-title" tabIndex={-1} data-focus-target="">
          Registrácia uzavretá
        </h2>
        <p>Kapacita je naplnená alebo registrácia skončila. Ďakujeme za záujem!</p>
        <p>
          Máš otázku? Napíš nám na{" "}
          <a href={`mailto:${EVENT.contactEmail}`} className="floor-link">
            {EVENT.contactEmail}
          </a>
          .
        </p>
      </div>
    </PixelWindow>
  );
}

function Loading() {
  return (
    <PixelWindow tab="Loading" className="form-window form-window--loading">
      <div className="loading-body" role="status">
        <span className="saving-bar" aria-hidden="true">
          {Array.from({ length: 12 }, (_, i) => (
            <span key={i} style={{ animationDelay: `${i * 0.08}s` }} />
          ))}
        </span>
        <span className="sr-only">Načítavam registračný formulár…</span>
      </div>
    </PixelWindow>
  );
}

export function RegistrationSection() {
  return (
    <section id="registracia" className="registration" aria-label="Registrácia" tabIndex={-1}>
      <Reveal>
        <RegistrationGate />
      </Reveal>
    </section>
  );
}
