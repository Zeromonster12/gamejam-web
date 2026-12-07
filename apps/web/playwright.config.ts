import fs from "node:fs";
import { defineConfig, devices } from "@playwright/test";

const systemChromium = ["/opt/pw-browsers/chromium_headless_shell", "/opt/pw-browsers/chromium"].find((p) =>
  fs.existsSync(p),
);
const executablePath = process.env.PW_CHROMIUM_PATH ?? systemChromium;

export default defineConfig({
  testDir: "./tests",
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 60_000,
  reporter: [["list"]],
  globalSetup: "./tests/global-setup.ts",
  globalTeardown: "./tests/global-teardown.ts",
  use: {
    baseURL: "http://localhost:8080",
    trace: "retain-on-failure",
    launchOptions: executablePath ? { executablePath } : undefined,
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
});
