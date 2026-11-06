import { expect, test } from '@playwright/test'
import { authFile, settle } from './support'

/**
 * Map controls on real pages: base layer switching, full screen, marker
 * clustering on the seeded demo reports, colouring by category, and the
 * environmental risk heatmap.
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

for (const { role, path, endpoint } of [
  { role: 'community', path: '/app/map', endpoint: '/api/map/risk-grid' },
  { role: 'menroAdmin', path: '/menro', endpoint: '/api/menro/map/risk-grid' },
]) {
  test(`the ${role} map switches to the risk heatmap and explains its levels`, async ({ browser }) => {
    const context = await browser.newContext({ storageState: authFile(role), viewport: { width: 1440, height: 900 } })
    const page = await context.newPage()
    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    await page.goto(path)
    await settle(page)

    const grid = page.waitForResponse((response) => new URL(response.url()).pathname === endpoint)
    await page.getByRole('radio', { name: 'Risk heatmap' }).click()
    expect((await grid).ok()).toBe(true)

    // Each level with its score range, e.g. "Low below 2", "Severe 8+".
    await expect(page.getByRole('list', { name: 'Risk levels' }).getByRole('listitem')).toHaveText([/^Low/, /^Moderate/, /^High/, /^Severe/])
    await expect(page.locator('.report-marker')).toHaveCount(0)

    // A smooth heat surface by default; the grid style draws square cells instead.
    await expect(page.locator('canvas.risk-heat')).toHaveCount(1)
    await page.getByRole('radio', { name: 'Grid', exact: true }).click()
    await expect(page.locator('canvas.risk-heat')).toHaveCount(0)
    await page.getByRole('radio', { name: 'Heat', exact: true }).click()

    // Seeded reports cluster, so there are areas to list; Show flies there and explains it.
    await page.getByRole('button', { name: /^Show .* on the map$/ }).first().click()
    await expect(page.locator('.leaflet-tooltip.risk-tooltip')).toBeVisible()

    // The choice is remembered for this map.
    await page.reload()
    await settle(page)
    await expect(page.getByRole('radio', { name: 'Risk heatmap' })).toBeChecked()
    expect(errors).toEqual([])

    await context.close()
  })
}

test('the landing page loads the live risk map only when its tab is opened', async ({ browser }) => {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', (error) => errors.push(error.message))
  await page.goto('/')
  await settle(page)

  await expect(page.locator('.leaflet-container')).toHaveCount(0)
  const settings = await page.evaluate(async () => (await (await fetch('/api/settings')).json()).data)

  const grid = page.waitForResponse((response) => /^\/api\/municipalities\/\d+\/risk-grid$/.test(new URL(response.url()).pathname))
  await page.getByRole('tab', { name: 'Live risk map' }).click()
  const response = await grid
  expect(response.ok()).toBe(true)
  // The default office, never the offshore demonstration town (which showed only sea).
  expect(new URL(response.url()).pathname).toBe(`/api/municipalities/${settings.map.default_municipality_id}/risk-grid`)

  await expect(page.locator('.leaflet-container')).toBeVisible()
  await expect.poll(() => page.locator('img.leaflet-tile-loaded').count()).toBeGreaterThan(0)
  await expect(page.getByText('Loading map…')).toHaveCount(0)
  await expect(page.locator('canvas.risk-heat')).toHaveCount(1)
  await expect(page.getByText('Gloria at a glance')).toBeVisible()
  await expect(page.getByRole('list', { name: 'Risk levels' }).first()).toBeVisible()
  // The illustration's floating cards stay out of the way of the live map.
  await expect(page.getByText('+25 EcoPoints')).toBeHidden()
  // The tour moves on to the first hotspot without errors.
  await expect(page.getByText(/^Area 1 of \d+/)).toBeVisible({ timeout: 10_000 })
  expect(errors).toEqual([])

  await context.close()
})
