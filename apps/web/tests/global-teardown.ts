import { stopStack } from "./e2e-stack";

export default async function globalTeardown() {
  stopStack();
}
