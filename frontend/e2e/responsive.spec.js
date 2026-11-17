import { expect, test } from '@playwright/test'
import { authFile, horizontalOverflow, screenshotDir, settle, VIEWPORTS, viewportFor } from './support'

/**
 * Every key screen for every role (and signed-out visitors), at every
 * supported width: the page must render without errors and without
 * horizontal overflow. Screenshots are kept in e2e/screenshots for visual
 * review.
 */
const AREAS = {
  guest: ['/', '/login', '/register'],
  community: ['/app', '/app/report', '/app/reports', '/app/reports/1', '/app/map', '/app/missions', '/app/missions/1', '/app/profile', '/app/notifications'],
  menroAdmin: ['/menro', '/menro/concerns', '/menro/concerns/4', '/menro/verification', '/menro/analytics', '/menro/municipality', '/menro/participation', '/menro/challenges', '/menro/challenges/1', '/menro/challenges/new'],
  menroStaff: ['/menro', '/menro/response', '/menro/account'],
  district: ['/district', '/district/analytics'],
  systemAdmin: ['/admin', '/admin/municipalities', '/admin/municipalities/new', '/admin/users', '/admin/catalog', '/admin/points', '/admin/audit', '/admin/challenges'],
}

for (const [role, paths] of Object.entries(AREAS)) {
  test.describe(`${role} screens`, () => {
    test.use({ storageState: role === 'guest' ? { cookies: [], origins: [] } : authFile(role) })

    for (const width of VIEWPORTS) {
      test(`render without overflow at ${width}px`, async ({ page }) => {
        const errors = []
        page.on('pageerror', (error) => errors.push(error.message))
        await page.setViewportSize(viewportFor(width))

        for (const path of paths) {
          await page.goto(path)
          await settle(page)

          await expect(page.locator('main h1').first(), `${path} has a heading`).toBeVisible()
          expect(await horizontalOverflow(page), `${path} overflows horizontally at ${width}px`).toBe(0)

          await page.screenshot({ path: `${screenshotDir}/${role}-${width}-${path.replace(/\W+/g, '_')}.png` })
        }

        expect(errors, 'uncaught page errors').toEqual([])
      })
    }
  })
}
