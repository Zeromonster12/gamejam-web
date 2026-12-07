import rules from "./gamejam.json";
import legal from "./legal.json";

export const LEGAL = legal;
export const CONSENT_VERSION = legal.version;

export function monthsLabel(n: number): string {
  if (n === 1) return "1 mesiac";
  if (n >= 2 && n <= 4) return `${n} mesiace`;
  return `${n} mesiacov`;
}

export const RETENTION_LABEL = monthsLabel(rules.event.dataRetentionMonthsAfterEvent);

const VARS: Record<string, string> = {
  event: rules.event.name,
  dataController: rules.event.dataController,
  contactEmail: rules.event.contactEmail,
  retention: RETENTION_LABEL,
};

export function legalText(template: string): string {
  return template.replace(/\{(\w+)\}/g, (m, key: string) => VARS[key] ?? m);
}
