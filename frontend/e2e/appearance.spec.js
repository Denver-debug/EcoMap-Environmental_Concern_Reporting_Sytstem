import { resolve } from 'node:path'
import { expect, test } from '@playwright/test'
import { authFile, horizontalOverflow, screenshotDir, settle, SPA_HEADERS } from './support'

/**
 * Light, dark, and device appearance: choosing, persistence (account and
 * device), precedence, and a dark-mode pass over key screens for every role.
 */

const API = 'http://127.0.0.1:5174/api'
const theme = (page) => page.evaluate(() => document.documentElement.dataset.theme)

async function xsrf(context) {
  const cookie = (await context.cookies()).find((item) => item.name === 'XSRF-TOKEN')
  return cookie ? decodeURIComponent(cookie.value) : ''
}

async function resetAppearance(browser, role) {
  const context = await browser.newContext({ storageState: authFile(role) })
  const page = await context.newPage()
  await page.goto('/')
  await context.request.patch(`${API}/profile/appearance`, { headers: { ...SPA_HEADERS, 'X-XSRF-TOKEN': await xsrf(context) }, data: { appearance: null } })
  await context.close()
}

test.describe('appearance preferences', () => {
  test.afterAll(async ({ browser }) => {
    await resetAppearance(browser, 'menroStaff')
  })

  test('a signed-in choice is saved to the account and survives a reload', async ({ browser }) => {
    const context = await browser.newContext({ storageState: authFile('menroStaff'), viewport: { width: 1440, height: 900 }, colorScheme: 'light' })
    const page = await context.newPage()
    await page.goto('/menro')
    await settle(page)
    expect(await theme(page)).toBe('light')

    await page.getByRole('button', { name: /^Appearance:/ }).click()
    // The page switches at once; the account is saved in the background.
    const saved = page.waitForResponse((response) => response.url().includes('/api/profile/appearance') && response.ok())
    await page.getByRole('menuitemradio', { name: /Dark/ }).click()
    await expect.poll(() => theme(page)).toBe('dark')
    await saved

    const me = await (await context.request.get(`${API}/auth/me`, { headers: SPA_HEADERS })).json()
    expect(me.data.appearance).toBe('dark')

    await page.reload()
    expect(await theme(page)).toBe('dark')

    // A fresh browser on another device follows the saved account choice.
    const other = await browser.newContext({ storageState: authFile('menroStaff'), viewport: { width: 390, height: 844 }, colorScheme: 'light' })
    const otherPage = await other.newPage()
    await otherPage.goto('/menro')
    await expect.poll(() => theme(otherPage)).toBe('dark')
    await other.close()

    await context.close()
  })

  test('guests keep a device choice, and "match device" follows the system', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, colorScheme: 'dark' })
    const page = await context.newPage()
    await page.goto('/')
    await settle(page)
    // Default is "match device", and the emulated device is dark.
    expect(await theme(page)).toBe('dark')

    await page.getByRole('button', { name: /^Appearance:/ }).click()
    await page.getByRole('menuitemradio', { name: /Light/ }).click()
    await expect.poll(() => theme(page)).toBe('light')

    await page.goto('/login')
    // Set by the boot script before React loads: no flash of the other mode.
    expect(await theme(page)).toBe('light')

    await page.emulateMedia({ colorScheme: 'light' })
    await page.getByRole('button', { name: /^Appearance:/ }).click()
    await page.getByRole('menuitemradio', { name: /Match device/ }).click()
    expect(await theme(page)).toBe('light')
    await page.emulateMedia({ colorScheme: 'dark' })
    await expect.poll(() => theme(page)).toBe('dark')

    await context.close()
  })

  test('the menu works from the keyboard', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, colorScheme: 'light' })
    const page = await context.newPage()
    await page.goto('/')
    await settle(page)

    await page.getByRole('button', { name: /^Appearance:/ }).focus()
    await page.keyboard.press('Enter')
    await expect(page.getByRole('menu', { name: 'Appearance' })).toBeVisible()
    await page.keyboard.press('ArrowUp')
    await page.keyboard.press('Enter')
    await expect.poll(() => theme(page)).toBe('dark')
    await page.getByRole('button', { name: /^Appearance:/ }).click()
    await page.keyboard.press('Escape')
    await expect(page.getByRole('menu', { name: 'Appearance' })).toHaveCount(0)

    await context.close()
  })
})

const DARK_ROUTES = {
  guest: ['/', '/login', '/register'],
  community: ['/app', '/app/report', '/app/map', '/app/reports/1', '/app/missions', '/app/profile'],
  menroAdmin: ['/menro', '/menro/concerns', '/menro/concerns/4', '/menro/analytics', '/menro/concerns/4/navigate'],
  systemAdmin: ['/admin', '/admin/users', '/admin/settings', '/admin/settings?tab=theme'],
}

for (const [role, routes] of Object.entries(DARK_ROUTES)) {
  test(`dark mode: ${role} screens render without errors or overflow`, async ({ browser }) => {
    test.setTimeout(240_000)
    for (const width of [390, 1440]) {
      const context = await browser.newContext({
        ...(role === 'guest' ? {} : { storageState: authFile(role) }),
        viewport: { width, height: width < 768 ? 844 : 900 },
        colorScheme: 'dark',
      })
      const page = await context.newPage()
      const errors = []
      page.on('pageerror', (error) => errors.push(error.message))

      for (const route of routes) {
        await page.goto(route)
        await settle(page)
        expect(await theme(page), `${route} at ${width}px`).toBe('dark')
        await expect(page.locator('main h1, main [role="heading"][aria-level="1"]').first()).toBeVisible()
        expect(await horizontalOverflow(page), `${route} overflows at ${width}px`).toBe(0)
        const slug = route.replace(/[/?=]+/g, '-').replace(/^-|-$/g, '') || 'home'
        await page.screenshot({ path: resolve(screenshotDir, `dark-${role}-${slug}-${width}.png`), fullPage: width < 768 ? false : true })
      }

      expect(errors, `${role} page errors`).toEqual([])
      await context.close()
    }
  })
}
