import { expect, test } from '@playwright/test'
import { authFile, settle } from './support'

/**
 * Map controls on real pages: base layer switching, full screen, marker
 * clustering on the seeded demo reports, and colouring by category.
 */

test('the community map switches base layers and remembers the choice', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  await page.goto('/app/map')
  await settle(page)

  const tile = page.locator('img.leaflet-tile').first()
  await expect(tile).toHaveAttribute('src', /tile\.openstreetmap\.org/)

  await page.getByRole('button', { name: 'Map style' }).click()
  // Choosing a style closes the menu, so click rather than check().
  await page.getByRole('radio', { name: 'Satellite' }).click()
  await expect(page.getByRole('radio', { name: 'Satellite' })).toHaveCount(0)
  await expect(page.locator('img.leaflet-tile').first()).toHaveAttribute('src', /arcgisonline/)

  await page.reload()
  await settle(page)
  await expect(page.locator('img.leaflet-tile').first()).toHaveAttribute('src', /arcgisonline/)

  await context.close()
})

test('a map opens full screen and closes with Escape', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 390, height: 844 } })
  const page = await context.newPage()
  await page.goto('/app/map')
  await settle(page)

  await page.getByRole('button', { name: 'Full screen map' }).click()
  const exit = page.getByRole('button', { name: 'Exit full screen' })
  await expect(exit).toBeVisible()
  const box = await page.locator('.map-shell').boundingBox()
  expect(box.height).toBeGreaterThanOrEqual(800)

  await page.keyboard.press('Escape')
  await expect(page.getByRole('button', { name: 'Full screen map' })).toBeVisible()

  await context.close()
})

test('dense demo reports cluster on the MENRO dashboard and spread out on zoom', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('menroAdmin'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  await page.goto('/menro')
  await settle(page)

  // Tile URLs carry the zoom level: .../{z}/{x}/{y}.png
  const zoom = () =>
    page.locator('img.leaflet-tile').evaluateAll((tiles) => Math.max(0, ...tiles.map((tile) => Number(tile.src.match(/\/(\d+)\/\d+\/\d+\.png/)?.[1] ?? 0))))

  const clusters = page.locator('.map-cluster:not(.map-cluster--stack)')
  await expect(clusters.first()).toBeVisible()
  const before = await zoom()

  // Selecting a cluster zooms in to its reports.
  await clusters.first().click()
  await settle(page)
  await expect.poll(zoom).toBeGreaterThan(before)
  await expect(page.locator('.report-marker').first()).toBeVisible()

  // Markers expose reference, category, and status as text.
  await expect(page.locator('.leaflet-marker-icon[title*="ECO-"]').first()).toBeVisible()

  await context.close()
})

test('markers can be coloured by category with a matching legend', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  await page.goto('/app/map')
  await settle(page)

  await expect(page.getByText('Awaiting verification').or(page.getByText('Verified / in response')).first()).toBeVisible()
  await page.getByRole('radio', { name: 'Category' }).click()
  await expect(page.getByText("Each marker's symbol still shows its status.")).toBeVisible()

  await context.close()
})
