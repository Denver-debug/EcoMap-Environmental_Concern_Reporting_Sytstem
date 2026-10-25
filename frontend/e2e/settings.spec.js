import { resolve } from 'node:path'
import { expect, test } from '@playwright/test'
import { authFile, settle, SPA_HEADERS } from './support'

/**
 * System settings: branding and colours persist and apply everywhere,
 * logos upload and remove, unreadable colours are refused, and only system
 * administrators can change anything. The system name is left alone so
 * other specs that mention it can run in parallel.
 */

const LOGO = resolve(import.meta.dirname, 'fixtures/sample-photo.jpg')
const TAGLINE = 'E2E: clean rivers, clear skies'
const API = 'http://127.0.0.1:5174/api'

async function brandColour(page) {
  return page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--color-brand-600').trim())
}

async function xsrf(context) {
  const cookie = (await context.cookies()).find((item) => item.name === 'XSRF-TOKEN')
  return cookie ? decodeURIComponent(cookie.value) : ''
}

test.afterAll(async ({ browser }) => {
  // Leave the platform as the other specs expect it.
  const context = await browser.newContext({ storageState: authFile('systemAdmin') })
  const page = await context.newPage()
  await page.goto('/admin')
  const token = await xsrf(context)
  for (const group of ['branding', 'theme']) {
    await context.request.post(`${API}/admin/settings/reset`, { headers: { ...SPA_HEADERS, 'X-XSRF-TOKEN': token }, data: { group } })
  }
  await context.request.delete(`${API}/admin/settings/assets/primary_logo`, { headers: { ...SPA_HEADERS, 'X-XSRF-TOKEN': token } })
  await context.close()
})

test('a system administrator changes branding and colours, and they persist', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('systemAdmin'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()

  await page.goto('/admin/settings')
  await settle(page)
  await expect(page.getByRole('heading', { level: 1, name: 'System settings' })).toBeVisible()

  await page.getByLabel('Tagline').fill(TAGLINE)
  await page.getByRole('button', { name: 'Save changes' }).click()
  await expect(page.getByText('Settings saved.')).toBeVisible()

  await page.getByRole('tab', { name: 'Theme' }).click()
  await page.getByLabel('Primary', { exact: true }).fill('#1d4ed8')
  await expect(page.getByRole('group', { name: 'Theme preview' })).toBeVisible()
  await page.getByRole('button', { name: 'Save changes' }).click()
  await expect(page.getByText('Settings saved.').first()).toBeVisible()

  await page.reload()
  await settle(page)
  expect(await brandColour(page)).toBe('#1d4ed8')
  await expect(page.getByText(TAGLINE).first()).toBeVisible()

  // A signed-out visitor sees the same branding.
  const guest = await browser.newContext({ viewport: { width: 1440, height: 900 } })
  const guestPage = await guest.newPage()
  await guestPage.goto('/login')
  await settle(guestPage)
  expect(await brandColour(guestPage)).toBe('#1d4ed8')
  await expect(guestPage.getByText(TAGLINE).first()).toBeVisible()
  await guest.close()

  // Restore the default colours.
  await page.getByRole('button', { name: 'Restore defaults' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Restore defaults' }).click()
  await expect(page.getByText('Theme restored to the defaults.')).toBeVisible()
  await expect.poll(() => brandColour(page)).toBe('#05825a')

  await context.close()
})

test('unreadable colours cannot be saved', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('systemAdmin'), viewport: { width: 1024, height: 900 } })
  const page = await context.newPage()
  await page.goto('/admin/settings?tab=theme')
  await settle(page)

  await page.getByLabel('Main text', { exact: true }).fill('#e5e5e5')
  await expect(page.getByText(/Text on the page background would be hard to read/)).toBeVisible()
  await expect(page.getByRole('button', { name: 'Save changes' })).toBeDisabled()

  await page.getByRole('button', { name: 'Cancel' }).click()
  await expect(page.getByRole('button', { name: 'Save changes' })).toBeDisabled()
  await expect(page.getByText(/would be hard to read/)).toHaveCount(0)

  await context.close()
})

test('logos upload, appear in the interface, and can be removed', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('systemAdmin'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  await page.goto('/admin/settings')
  await settle(page)

  const card = page.getByRole('listitem', { name: 'Primary logo', exact: true })
  await card.locator('input[type=file]').setInputFiles(LOGO)
  await expect(page.getByText('Primary logo updated.')).toBeVisible()
  await expect(card.getByText('Custom image (shown on light and dark).')).toBeVisible()

  // The sidebar falls back to the primary logo.
  await expect(page.locator('aside img[src*="/api/branding/primary_logo"]').first()).toBeVisible()

  await card.getByRole('button', { name: 'Remove' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Remove' }).click()
  await expect(page.getByText('Primary logo removed. The default is used again.')).toBeVisible()
  await expect(page.locator('img[src*="/api/branding/primary_logo"]')).toHaveCount(0)

  await context.close()
})

test('community members cannot reach or change system settings', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community'), viewport: { width: 390, height: 844 } })
  const page = await context.newPage()

  await page.goto('/admin/settings')
  await page.waitForURL(/\/app$/)

  const token = await xsrf(context)
  const read = await context.request.get(`${API}/admin/settings`, { headers: SPA_HEADERS })
  expect(read.status()).toBe(403)
  const write = await context.request.put(`${API}/admin/settings`, { headers: { ...SPA_HEADERS, 'X-XSRF-TOKEN': token }, data: { branding: { name: 'Hacked' } } })
  expect(write.status()).toBe(403)

  const publicSettings = await (await context.request.get(`${API}/settings`, { headers: SPA_HEADERS })).json()
  expect(publicSettings.data.branding.name).toBe('EcoMap')
  expect(publicSettings.data).not.toHaveProperty('notifications')

  await context.close()
})
