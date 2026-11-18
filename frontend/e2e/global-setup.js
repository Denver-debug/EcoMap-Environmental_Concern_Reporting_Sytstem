import { execSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from '@playwright/test'
import { ACCOUNTS, authFile } from './support'

const here = dirname(fileURLToPath(import.meta.url))
const backend = resolve(here, '../../backend')

/**
 * backend/.env.e2e is derived from backend/.env with an isolated database,
 * so APP_KEY and local settings are reused but no development data is.
 */
function writeE2eEnvironment() {
  const source = readFileSync(resolve(backend, '.env'), 'utf8')
  const overrides = {
    APP_ENV: 'e2e',
    APP_DEBUG: 'false',
    APP_URL: 'http://127.0.0.1:8010',
    DB_DATABASE: 'ecomap_e2e',
    FRONTEND_URL: 'http://127.0.0.1:5174',
    SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:5174,localhost:5174',
    SESSION_DOMAIN: 'null',
    ECOMAP_SEED_DEMO: 'true',
    // No calls to public map services from tests: specs mock these routes,
    // and anything unmocked fails fast instead of reaching the internet.
    ECOMAP_GEOCODER_DRIVER: 'none',
    ECOMAP_OSRM_DRIVING_URL: 'http://127.0.0.1:9',
    ECOMAP_OSRM_WALKING_URL: 'http://127.0.0.1:9',
    // Verification and reset emails go to the log, even when development
    // uses a real mail server; Google sign-in stays off (specs mock it).
    MAIL_MAILER: 'log',
    FIREBASE_API_KEY: '',
    FIREBASE_PROJECT_ID: '',
    // No breach-check or bot-check calls; demo staff sign in without an
    // authenticator app (specs that cover two-factor mock the API).
    AUTH_PASSWORD_BREACH_CHECK: 'false',
    TURNSTILE_SITE_KEY: '',
    TURNSTILE_SECRET_KEY: '',
    ECOMAP_STAFF_TWO_FACTOR: 'false',
    // Saved sign-ins stay confirmed for the whole run, so a long run never
    // meets the "confirm it is you" prompt at random.
    AUTH_PASSWORD_TIMEOUT: '86400',
  }

  let content = source
  for (const [key, value] of Object.entries(overrides)) {
    const line = `${key}=${value}`
    content = new RegExp(`^${key}=.*$`, 'm').test(content) ? content.replace(new RegExp(`^${key}=.*$`, 'm'), line) : `${content.trimEnd()}\n${line}\n`
  }

  writeFileSync(resolve(backend, '.env.e2e'), content)
}

export default async function globalSetup(config) {
  writeE2eEnvironment()

  execSync('php artisan config:clear', { cwd: backend, stdio: 'inherit' })
  execSync('php artisan migrate:fresh --seed --force --env=e2e', { cwd: backend, stdio: 'inherit' })

  const baseURL = config.projects[0].use.baseURL
  const browser = await chromium.launch()

  for (const [role, email] of Object.entries(ACCOUNTS)) {
    const context = await browser.newContext({ baseURL })
    const page = await context.newPage()
    await page.goto('/login')
    await page.locator('input[name=email]').fill(email)
    await page.locator('input[name=password]').fill('password')
    await page.getByRole('button', { name: 'Sign in' }).click()
    await page.waitForURL((url) => !url.pathname.startsWith('/login'))

    // Seeded accounts have seen every walkthrough, so none covers what a spec clicks.
    await page.evaluate(async (tours) => {
      const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
      for (const tour of tours) {
        await fetch('/api/profile/tours', {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
          body: JSON.stringify({ tour }),
        })
      }
    }, ['community', 'menro', 'admin', 'district'])

    const file = authFile(role)
    if (!existsSync(dirname(file))) mkdirSync(dirname(file), { recursive: true })
    await context.storageState({ path: file })
    await context.close()
  }

  await browser.close()
}
