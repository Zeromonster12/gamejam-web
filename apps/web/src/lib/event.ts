import rules from "./gamejam.json";

export const EVENT = {
  name: rules.event.name,
  presenter: "Hra bez HRAníc",
  tagline: "Tímy študentov. 24 hodín. Jedna hra.",
  subTagline: "Naprogramuj. Otestuj. Vyhraj.",
  startsAt: rules.event.startsAt,
  endsAt: rules.event.endsAt,
  dateLabel: rules.event.dateLabel,
  startLabel: rules.event.startLabel,
  durationLabel: "24 h non-stop",
  venue: "Študentské centrum Zobor",
  venueCity: "Nitra",
  prizes: { main: 500, others: [350, 250, 150] },
  currency: "€",
  team: rules.team,
  contactEmail: rules.event.contactEmail,
  dataController: rules.event.dataController,
  partners: [
    { name: "Hra bez HRAníc", src: "/partners/hra-bez-hranic.png", width: 700, height: 425 },
    { name: "Fakulta prírodných vied a informatiky UKF", src: "/partners/fpvai.png", width: 700, height: 205 },
    { name: "Univerzita Konštantína Filozofa v Nitre", src: "/partners/ukf.png", width: 700, height: 262 },
  ],
} as const;

export const COLORS = {
  bg: "#1c141e",
  card: "#261b2e",
  window: "#211933",
  shadow: "#0c080e",
  ink: "#f3e4f2",
  grey: "#9a849c",
  dim: "#55425a",
  pink: "#f24ed6",
  violet: "#9d2ce8",
  lime: "#a0d14f",
  navy: "#231c4a",
  floor: "#f3e4f2",
  dot: "#e7cbe5",
  red: "#be1634",
  gold: "#cc821a",
} as const;
