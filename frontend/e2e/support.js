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

/** Horizontal page overflow in CSS pixels (0 means none). */
export async function horizontalOverflow(page) {
  return page.evaluate(() => Math.max(0, document.documentElement.scrollWidth - window.innerWidth))
}
