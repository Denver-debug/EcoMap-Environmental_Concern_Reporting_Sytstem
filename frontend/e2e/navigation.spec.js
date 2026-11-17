import { expect, test } from '@playwright/test'
import { authFile, settle } from './support'

/**
 * MENRO navigation with simulated GPS. The routing service is mocked at the
 * API boundary; these tests check what the page does with routes, GPS
 * updates, failures, and when location tracking starts and stops.
 */

const REPORT = 4
const START = { latitude: 12.965, longitude: 121.47, accuracy: 12 }

/** Count geolocation use so tests can prove tracking really stops. */
async function instrumentGeolocation(context) {
  await context.addInitScript(() => {
    const geo = navigator.geolocation
    const watch = geo.watchPosition.bind(geo)
    const clear = geo.clearWatch.bind(geo)
    const once = geo.getCurrentPosition.bind(geo)
    window.__geo = { active: new Set(), requests: 0 }
    geo.watchPosition = (success, failure, options) => {
      const id = watch(success, failure, options)
      window.__geo.active.add(id)
      return id
    }
    geo.clearWatch = (id) => {
      window.__geo.active.delete(id)
      clear(id)
    }
    geo.getCurrentPosition = (success, failure, options) => {
      window.__geo.requests += 1
      once(success, failure, options)
    }
  })
}

const activeWatches = (page) => page.evaluate(() => window.__geo.active.size)
const locationRequests = (page) => page.evaluate(() => window.__geo.requests)

/** A plausible route from wherever the officer is: east along a road, then north. */
async function mockRoutes(page, calls) {
  await page.route('**/api/menro/concerns/*/route?*', async (route) => {
    const url = new URL(route.request().url())
    const lat = Number(url.searchParams.get('from_lat'))
    const lng = Number(url.searchParams.get('from_lng'))
    calls.push({ lat, lng, profile: url.searchParams.get('profile') })
    await route.fulfill({
      json: {
        data: {
          provider: 'OSRM',
          profile: url.searchParams.get('profile') ?? 'driving',
          traffic_aware: false,
          attribution: 'Routing by OSRM',
          destination: { lat: lat + 0.01, lng: lng + 0.01 },
          routes: [
            {
              distance_m: 2310,
              duration_s: 313,
              geometry: { type: 'LineString', coordinates: [[lng, lat], [lng + 0.01, lat], [lng + 0.01, lat + 0.01]] },
              steps: [
                { instruction: 'Start on National Highway', distance_m: 1100, name: 'National Highway' },
                { instruction: 'Turn left onto Rizal Street', distance_m: 1210, name: 'Rizal Street' },
                { instruction: 'Arrive at the report location', distance_m: 0, name: null },
              ],
            },
            { distance_m: 2900, duration_s: 380, geometry: { type: 'LineString', coordinates: [[lng, lat], [lng + 0.01, lat + 0.01]] }, steps: [] },
          ],
        },
      },
    })
  })
}

test('an officer gets a road route, live updates reroute when off course, and tracking stops', async ({ browser }) => {
  test.setTimeout(150_000)
  const context = await browser.newContext({
    storageState: authFile('menroAdmin'),
    viewport: { width: 1440, height: 900 },
    geolocation: START,
    permissions: ['geolocation'],
  })
  await instrumentGeolocation(context)
  const page = await context.newPage()
  const calls = []
  await mockRoutes(page, calls)

  // A direct visit never asks for location by itself.
  await page.goto(`/menro/concerns/${REPORT}/navigate`)
  await settle(page)
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Directions to')
  await expect(page.getByText('Location not shared')).toBeVisible()
  expect(await locationRequests(page)).toBe(0)
  expect(calls).toHaveLength(0)

  await page.getByRole('button', { name: 'Find my location' }).click()
  await expect(page.getByText(/2\.3 km · about 5 min/)).toBeVisible()
  await expect(page.getByText('Estimated by OSRM. Does not include live traffic.')).toBeVisible()
  expect(calls[0]).toMatchObject({ lat: START.latitude, lng: START.longitude, profile: 'driving' })

  await page.getByText('Step-by-step directions (3)').click()
  await expect(page.getByText('Turn left onto Rizal Street')).toBeVisible()
  await page.getByRole('radio', { name: /Route 2/ }).check()
  await expect(page.getByText(/2\.9 km · about 6 min/)).toBeVisible()

  // Live navigation: one watch while active.
  await page.getByRole('button', { name: 'Start live navigation' }).click()
  await expect(page.getByText(/GPS active/)).toBeVisible()
  expect(await activeWatches(page)).toBe(1)

  // Clearly off the route (about 500 m north) for two fixes, after the
  // minimum gap between route requests, triggers exactly one new route.
  await page.waitForTimeout(15_500)
  await context.setGeolocation({ latitude: START.latitude + 0.0045, longitude: START.longitude + 0.002, accuracy: 10 })
  await page.waitForTimeout(1_500)
  await context.setGeolocation({ latitude: START.latitude + 0.0046, longitude: START.longitude + 0.0021, accuracy: 10 })
  await expect.poll(() => calls.length).toBe(2)
  expect(calls[1].lat).toBeCloseTo(START.latitude + 0.0046, 4)

  await page.getByRole('button', { name: 'Stop live navigation' }).click()
  expect(await activeWatches(page)).toBe(0)

  // Leaving the page also stops tracking.
  await page.getByRole('button', { name: 'Start live navigation' }).click()
  await expect.poll(() => activeWatches(page)).toBe(1)
  await page.getByRole('link', { name: /Back to ECO-/ }).click()
  await page.waitForURL(new RegExp(`/menro/concerns/${REPORT}$`))
  // The URL changes first; the page unmounts (clearing the watch) once the next page has loaded.
  await expect(page.getByRole('link', { name: 'Navigate to report' })).toBeVisible()
  await expect.poll(() => activeWatches(page), { timeout: 5_000 }).toBe(0)

  await context.close()
})

test('the report workspace opens directions and locates on request', async ({ browser }) => {
  const context = await browser.newContext({
    storageState: authFile('menroAdmin'),
    viewport: { width: 390, height: 844 },
    geolocation: START,
    permissions: ['geolocation'],
  })
  const page = await context.newPage()
  const calls = []
  await mockRoutes(page, calls)

  await page.goto(`/menro/concerns/${REPORT}`)
  await settle(page)
  await page.getByRole('link', { name: 'Navigate to report' }).click()
  await page.waitForURL(new RegExp(`/menro/concerns/${REPORT}/navigate$`))
  await expect(page.getByText(/2\.3 km · about 5 min/)).toBeVisible()
  expect(calls).toHaveLength(1)

  await context.close()
})

test('a routing failure explains itself and offers other map apps', async ({ browser }) => {
  const context = await browser.newContext({
    storageState: authFile('menroAdmin'),
    viewport: { width: 1024, height: 900 },
    geolocation: START,
    permissions: ['geolocation'],
  })
  const page = await context.newPage()
  await page.route('**/api/menro/concerns/*/route?*', (route) =>
    route.fulfill({ status: 503, json: { message: 'The routing service could not plan a route right now. Use an external map app for directions.' } }),
  )

  await page.goto(`/menro/concerns/${REPORT}/navigate`)
  await settle(page)
  await page.getByRole('button', { name: 'Find my location' }).click()
  await expect(page.getByText('The routing service could not plan a route right now.', { exact: false })).toBeVisible()
  const directions = page.getByRole('complementary', { name: 'Directions' })
  await expect(directions.getByRole('link', { name: 'Google Maps' })).toHaveAttribute('href', /google\.com\/maps\/dir\/\?api=1&destination=/)
  await expect(directions.getByRole('link', { name: 'OpenStreetMap' })).toHaveAttribute('href', /openstreetmap\.org\/directions/)

  await context.close()
})

test('a denied location permission still leaves a way to get directions', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('menroAdmin'), viewport: { width: 1024, height: 900 } })
  const page = await context.newPage()
  const calls = []
  await mockRoutes(page, calls)

  await page.goto(`/menro/concerns/${REPORT}/navigate`)
  await settle(page)
  await page.getByRole('button', { name: 'Find my location' }).click()
  await expect(page.getByText('Location permission denied')).toBeVisible()

  // Choose the start on the map instead.
  await page.getByText('Choose on map').click()
  const map = page.locator('.leaflet-container').first()
  const box = await map.boundingBox()
  await map.click({ position: { x: box.width * 0.3, y: box.height * 0.6 } })
  await expect(page.getByText(/2\.3 km · about 5 min/)).toBeVisible()
  expect(calls).toHaveLength(1)

  await context.close()
})
