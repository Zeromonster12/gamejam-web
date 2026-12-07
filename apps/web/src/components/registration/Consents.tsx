import { LEGAL, legalText } from "@/lib/legal";
import { CheckField } from "./controls";

export function Consents({
  solo,
  gdprConsent,
  healthConsent,
  askHealth,
  errors,
  onGdpr,
  onHealth,
}: {
  solo: boolean;
  gdprConsent: boolean;
  healthConsent: boolean;
  askHealth: boolean;
  errors: Record<string, string>;
  onGdpr: (v: boolean) => void;
  onHealth: (v: boolean) => void;
}) {
  return (
    <fieldset className="consents">
      <legend className="section-legend">
        <span className="section-legend-tag">Súhlasy</span>
      </legend>

      <CheckField path="gdprConsent" checked={gdprConsent} onChecked={onGdpr} error={errors.gdprConsent}>
        {legalText(LEGAL.consent.gdpr)}
        {!solo ? ` ${legalText(LEGAL.consent.gdprTeam)}` : null}
      </CheckField>

      <PrivacyDetails />

      {askHealth ? (
        <div className="unfold">
          <div className="unfold-inner">
            <CheckField path="healthConsent" checked={healthConsent} onChecked={onHealth} error={errors.healthConsent}>
              {legalText(LEGAL.consent.health)}
            </CheckField>
          </div>
        </div>
      ) : null}
    </fieldset>
  );
}

function PrivacyDetails() {
  return (
    <details className="gdpr">
      <summary>{LEGAL.privacy.title}</summary>
      <div className="gdpr-body">
        {LEGAL.privacy.items.map((item) => {
          const text = legalText(item.text);
          return (
            <p key={item.label}>
              <strong>{item.label}:</strong> {"email" in item && item.email ? <a href={`mailto:${text}`}>{text}</a> : text}
            </p>
          );
        })}
      </div>
    </details>
  );
}

export function SubmitRow({ pending, solo }: { pending: boolean; solo: boolean }) {
  return (
    <div className="submit-row">
      <button type="submit" className="btn-start" disabled={pending} aria-describedby={pending ? "saving" : undefined}>
        <span className="btn-start-cursor" aria-hidden="true" />
        {pending ? "Saving…" : solo ? "Zaregistrovať sa" : "Zaregistrovať tím"}
      </button>
      <div id="saving" className={`saving ${pending ? "saving--on" : ""}`} role="status" aria-live="polite">
        {pending ? (
          <>
            <span className="saving-label">Saving…</span>
            <span className="saving-bar" aria-hidden="true">
              {Array.from({ length: 12 }, (_, i) => (
                <span key={i} style={{ animationDelay: `${i * 0.08}s` }} />
              ))}
            </span>
            <span className="sr-only">Ukladám registráciu, chvíľu strpenia.</span>
          </>
        ) : null}
      </div>
    </div>
  );
}
