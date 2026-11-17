import { expect, test } from '@playwright/test'
import { authFile, settle } from './support'

/**
 * The optional 3D view: it loads on request, can return to a flat view and
 * to the 2D map, and falls back to 2D when the 3D style or WebGL is missing.
 * The real 3D style is fetched from its public host.
 */

const REPORT_PAGE = '/app/reports/1'

test('the 3D view opens on request and returns to the 2D map', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  const maplibreRequests = []
  page.on('request', (request) => {
    if (/Map3D-|maplibre-gl/.test(request.url())) maplibreRequests.push(request.url())
  })

  await page.goto(REPORT_PAGE)
  await settle(page)
  // MapLibre is not downloaded until someone asks for 3D.
  expect(maplibreRequests).toHaveLength(0)

  await page.getByRole('radio', { name: '3D view' }).click()
  await expect(page.locator('canvas.maplibregl-canvas')).toBeVisible({ timeout: 30_000 })
  await expect(page.getByText('Loading 3D map…')).toHaveCount(0, { timeout: 30_000 })
  await expect(page.getByRole('button', { name: 'Fly to report' })).toBeVisible()
  await page.getByRole('button', { name: 'Top-down' }).click()
  expect(maplibreRequests.length).toBeGreaterThan(0)

  await page.getByRole('radio', { name: '2D map' }).click()
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await expect(page.locator('canvas.maplibregl-canvas')).toHaveCount(0)

  await context.close()
})

test('a 3D style that cannot load falls back to the 2D map', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 1024, height: 900 } })
  const page = await context.newPage()
  await page.route('https://tiles.openfreemap.org/styles/**', (route) => route.fulfill({ status: 500, body: 'unavailable' }))

  await page.goto(REPORT_PAGE)
  await settle(page)
  await page.getByRole('radio', { name: '3D view' }).click()

  await expect(page.getByText(/3D view unavailable/)).toBeVisible({ timeout: 30_000 })
  await expect(page.locator('.leaflet-container')).toBeVisible()

  await context.close()
})

test('without WebGL there is no 3D option', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 390, height: 844 } })
  await context.addInitScript(() => {
    const original = HTMLCanvasElement.prototype.getContext
    HTMLCanvasElement.prototype.getContext = function (type, ...rest) {
      return /webgl/.test(type) ? null : original.call(this, type, ...rest)
    }
  })
  const page = await context.newPage()

  await page.goto(REPORT_PAGE)
  await settle(page)
  await expect(page.locator('.leaflet-container')).toBeVisible()
  await expect(page.getByRole('radio', { name: '3D view' })).toHaveCount(0)

  await context.close()
})
