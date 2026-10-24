import { defineConfig, devices } from '@playwright/test'

/**
 * End-to-end tests run against an isolated stack:
 *  - Laravel on 127.0.0.1:8010 using backend/.env.e2e (database ecomap_e2e)
 *  - Vite on 127.0.0.1:5174 proxying /api and /sanctum to it
 * The global setup rebuilds that database and signs in once per role, so the
 * development database is never touched.
 */
export const API_ORIGIN = 'http://127.0.0.1:8010'
export const APP_ORIGIN = 'http://127.0.0.1:5174'

export default defineConfig({
  testDir: './e2e',
  timeout: 120_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 2,
  retries: 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  globalSetup: './e2e/global-setup.js',
  use: {
    baseURL: APP_ORIGIN,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...devices['Desktop Chrome'],
  },
  webServer: [
    {
      command: 'php artisan serve --host=127.0.0.1 --port=8010',
      cwd: '../backend',
      env: { APP_ENV: 'e2e' },
      url: `${API_ORIGIN}/up`,
      reuseExistingServer: false,
      timeout: 60_000,
    },
    {
      command: 'npx vite --host 127.0.0.1 --port 5174 --strictPort',
      env: { VITE_API_PROXY_TARGET: API_ORIGIN },
      url: APP_ORIGIN,
      reuseExistingServer: false,
      timeout: 60_000,
    },
  ],
})
