import { expect, test } from '@playwright/test'
import { authFile, mockJson, overrideSettings, settle, skipReportPrompts } from './support'

/**
 * Report location capture: device GPS (granted and denied), moving the pin
 * away from the device, the readable address, and the guard against
 * submitting without a location. Geolocation is simulated by Playwright.
 */

const DEVICE = { latitude: 12.9712, longitude: 121.4783, accuracy: 18 }
const ADDRESS = 'Rizal Street, Maligaya, Gloria, Oriental Mindoro'

async function fillReportBasics(page, description) {
  await page.getByText('Illegal Dumping', { exact: true }).click()
  await page.getByLabel('Description').fill(description)
  await page.getByLabel('I confirm this report is accurate.').check()
}

test('GPS places the concern pin; moving it keeps the device marker and saves the adjusted location', async ({ browser }) => {
  const context = await browser.newContext({
    storageState: authFile('community'),
    viewport: { width: 390, height: 844 },
    geolocation: DEVICE,
    permissions: ['geolocation'],
  })
  const page = await context.newPage()
  await overrideSettings(page, { map: { geocoding_available: true } })
  await mockJson(page, '**/api/geocode/reverse?*', { data: { label: ADDRESS, display_name: ADDRESS, attribution: 'Address from Nominatim' } })

  await page.goto('/app/report')
  await settle(page)
  await skipReportPrompts(page)
  await fillReportBasics(page, 'E2E location test: burning plastic waste beside the drainage canal.')

  await page.getByRole('button', { name: 'Use my current location' }).click()
  await expect(page.getByText('Device location found (±18 m).')).toBeVisible()
  await expect(page.getByText('Concern location: 12.97120° N, 121.47830° E')).toBeVisible()
  await expect(page.getByText('Your device location (±18 m)')).toBeVisible()
  await expect(page.getByText(ADDRESS)).toBeVisible()
  await expect(page.getByText('Your device', { exact: true })).toBeVisible()

  // The problem is across the road: tap elsewhere on the map.
  const map = page.locator('.leaflet-container').first()
  const box = await map.boundingBox()
  await map.click({ position: { x: box.width * 0.7, y: box.height * 0.3 } })
  await expect(page.getByText('Adjusted from your device location')).toBeVisible()
  await expect(page.getByText('Concern location: 12.97120° N, 121.47830° E')).toHaveCount(0)
  await expect(page.getByText(ADDRESS)).toBeVisible()

  await page.getByRole('button', { name: 'Submit concern' }).click()
  await page.waitForURL(/\/app\/reports\/\d+$/)
  await expect(page.getByText('Device location, adjusted on map')).toBeVisible()
  await expect(page.getByText(ADDRESS)).toBeVisible()

  await context.close()
})

test('the arrival prompt fills the pin, municipality, barangay, and street from the device location', async ({ browser }) => {
  const context = await browser.newContext({
    storageState: authFile('community'),
    viewport: { width: 390, height: 844 },
    geolocation: DEVICE,
    permissions: ['geolocation'],
  })
  const page = await context.newPage()
  await overrideSettings(page, { map: { geocoding_available: true } })
  await mockJson(page, '**/api/geocode/reverse?*', { data: { label: ADDRESS, display_name: ADDRESS, attribution: 'Address from Nominatim' } })

  await page.goto('/app/report')
  await settle(page)
  const camera = page.getByRole('dialog', { name: 'Take a photo' })
  await expect(camera).toBeVisible()
  await camera.getByRole('button', { name: 'Close dialog' }).click()

  const prompt = page.getByRole('dialog', { name: 'Use your current location?' })
  await prompt.getByRole('button', { name: 'Use my location' }).click()
  await expect(prompt).toBeHidden()

  await expect(page.getByLabel('Municipality').locator('option:checked')).toHaveText('Gloria')
  // Seeded barangays have centroids only, so the nearest one is suggested.
  await expect(page.getByLabel('Barangay').locator('option:checked')).toHaveText('Bulaklakan')
  await expect(page.getByText('Closest match to your location. Change it if it is wrong.')).toBeVisible()
  await expect(page.getByLabel('Location details')).toHaveValue('Rizal Street')
  await expect(page.getByText('Concern location: 12.97120° N, 121.47830° E')).toBeVisible()

  await context.close()
})

test('a denied location permission explains how to continue', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 1024, height: 900 } })
  const page = await context.newPage()
  await page.goto('/app/report')
  await settle(page)
  await skipReportPrompts(page)

  await page.getByRole('button', { name: 'Use my current location' }).click()
  await expect(page.getByText(/Location permission was denied/)).toBeVisible()
  await expect(page.getByText(/tap the map to place the pin instead/)).toBeVisible()

  await context.close()
})

test('a report cannot be sent without a location', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 390, height: 844 } })
  const page = await context.newPage()
  let posted = false
  page.on('request', (request) => {
    if (request.method() === 'POST' && request.url().endsWith('/api/reports')) posted = true
  })

  await page.goto('/app/report')
  await settle(page)
  await skipReportPrompts(page)
  await fillReportBasics(page, 'E2E location test: a report submitted before choosing a location.')
  await page.getByRole('button', { name: 'Submit concern' }).click()

  await expect(page.getByRole('alert').filter({ hasText: 'Set the concern location first' })).toBeVisible()
  expect(page.url()).toMatch(/\/app\/report$/)
  expect(posted).toBe(false)

  await context.close()
})
