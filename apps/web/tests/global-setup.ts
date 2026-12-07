import { startStack } from "./e2e-stack";

export default async function globalSetup() {
  await startStack();
}
