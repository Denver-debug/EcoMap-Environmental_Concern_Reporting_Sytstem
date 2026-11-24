import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))

/** Development demo accounts seeded by DemoSeeder (password: "password"). */
export const ACCOUNTS = {
  community: 'ana.reyes@ecomap.test',
  menroAdmin: 'maria.santos@ecomap.test',
  menroStaff: 'joel.mendoza@ecomap.test',
  district: 'district@ecomap.test',
  systemAdmin: 'admin@ecomap.test',
}

export const VIEWPORTS = [320, 375, 390, 768, 1024, 1440]

/**
 * Headers the SPA sends; Sanctum only uses the session cookie for requests
 * that come from a stateful (frontend) origin.
 */
export const SPA_HEADERS = { Accept: 'application/json', Referer: 'http://127.0.0.1:5174/' }

export const authFile = (role) => resolve(here, '.auth', `${role}.json`)

export const screenshotDir = resolve(here, 'screenshots')

export function viewportFor(width) {
  return { width, height: width < 768 ? 844 : width < 1024 ? 1024 : 900 }
}

/**
 * Wait until the page has settled: network idle, no loading spinners, and
 * map tiles given a moment to paint.
 */
export async function settle(page) {
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForFunction(() => !document.querySelector('[role="status"] .animate-spin'), null, { timeout: 15_000 }).catch(() => {})
  await page.waitForTimeout(400)
}

/**
 * The report form opens the camera on arrival, then asks to use the device
 * location. Close both to reach the form itself.
 */
export async function skipReportPrompts(page) {
  const camera = page.getByRole('dialog', { name: 'Take a photo' })
  if (await camera.isVisible().catch(() => false)) await camera.getByRole('button', { name: 'Close dialog' }).click()
  const prompt = page.getByRole('dialog', { name: 'Use your current location?' })
  await prompt.getByRole('button', { name: 'Not now' }).click({ timeout: 5_000 }).catch(() => {})
}

function deepMerge(base, patch) {
  if (!patch || typeof patch !== 'object' || Array.isArray(patch)) return patch
  const merged = { ...base }
  for (const [key, value] of Object.entries(patch)) merged[key] = deepMerge(base?.[key], value)
  return merged
}

/**
 * Serve the real public settings with some values changed, e.g. to turn on
 * address lookup that the e2e environment keeps off.
 */
export async function overrideSettings(page, patch) {
  await page.route('**/api/settings', async (route) => {
    const response = await route.fetch()
    const body = await response.json()
    await route.fulfill({ response, json: { ...body, data: deepMerge(body.data, patch) } })
  })
}

/** Answer an API route with fixed JSON (a stand-in for an external service). */
export async function mockJson(page, pattern, body, status = 200) {
  await page.route(pattern, (route) => route.fulfill({ status, json: body }))
}

/** Horizontal page overflow in CSS pixels (0 means none). */
export async function horizontalOverflow(page) {
  return page.evaluate(() => Math.max(0, document.documentElement.scrollWidth - window.innerWidth))
}
