import { defineConfig, devices } from '@playwright/test'

export default defineConfig({
  testDir: './e2e',
  workers: 1,
  fullyParallel: false,
  timeout: 120_000,
  reporter: 'list',
  expect: { timeout: 10_000 },
  use: {
    baseURL: process.env.AUTOSPHERE_E2E_URL || 'http://127.0.0.1:5173',
    channel: process.env.AUTOSPHERE_BROWSER_CHANNEL || undefined,
    trace: 'retain-on-failure',
  },
  projects: [{ name: 'desktop Chromium', use: { ...devices['Desktop Chrome'] } }],
})
