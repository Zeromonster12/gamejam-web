export const fmtDate = new Intl.DateTimeFormat("sk-SK", { timeZone: "Europe/Bratislava", dateStyle: "long" });
export const fmtDateTime = new Intl.DateTimeFormat("sk-SK", {
  timeZone: "Europe/Bratislava",
  dateStyle: "short",
  timeStyle: "medium",
});
