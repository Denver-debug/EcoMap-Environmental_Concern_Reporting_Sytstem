import { resolve } from 'node:path'
import { expect, test } from '@playwright/test'
import { authFile, horizontalOverflow, screenshotDir, settle, viewportFor } from './support'

const PASSWORD = 'Str0ng!e2e-pass'

/** A new resident, signed in on this page, who has not seen any walkthrough. */
async function signUpResident(page) {
  await page.goto('/login')
  const status = await page.evaluate(async ({ email, password }) => {
    await fetch('/sanctum/csrf-cookie', { credentials: 'include' })
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }
    const municipalities = (await (await fetch('/api/municipalities', { headers })).json()).data
    const gloria = municipalities.find((municipality) => municipality.slug === 'gloria') ?? municipalities[0]
    const response = await fetch('/api/auth/register', {
      method: 'POST',
      headers,
      body: JSON.stringify({ name: 'E2E Walkthrough Resident', email, password, password_confirmation: password, municipality_id: gloria.id }),
    })
    return response.status
  }, { email: `e2e.walkthrough.${Date.now()}@example.com`, password: PASSWORD })
  expect(status).toBe(201)
}

/** The step card fits inside the viewport: its close button (top right) and skip button (bottom left). */
async function expectCardOnScreen(page, width) {
  // Let the card finish moving to its new place.
  await page.waitForTimeout(400)
  const dialog = page.getByRole('dialog')
  const close = await dialog.getByRole('button', { name: 'Close walkthrough' }).boundingBox()
  const skip = await dialog.getByRole('button', { name: 'Skip tour' }).boundingBox()
  expect(skip.x).toBeGreaterThanOrEqual(0)
  expect(close.x + close.width).toBeLessThanOrEqual(width)
  expect(close.y).toBeGreaterThanOrEqual(0)
  expect(skip.y + skip.height).toBeLessThanOrEqual(page.viewportSize().height)
}

const completedTours = (page) =>
  page.evaluate(async () => (await (await fetch('/api/auth/me', { headers: { Accept: 'application/json' } })).json()).data.completed_tours)

test.describe('first-visit walkthrough', () => {
  test('a new resident is walked through the app once, and can replay it from the account menu', async ({ page }) => {
    await page.setViewportSize(viewportFor(1440))
    await signUpResident(page)
    await page.goto('/app')

    const walkthrough = page.getByRole('dialog', { name: 'Welcome to EcoMap' })
    await expect(walkthrough).toBeVisible()
    await expect(walkthrough).toContainText('Step 1 of')

    await walkthrough.getByRole('button', { name: 'Next' }).click()
    await expect(page.getByRole('dialog', { name: 'Report a concern' })).toBeVisible()
    await expectCardOnScreen(page, 1440)
    await page.screenshot({ path: resolve(screenshotDir, 'walkthrough-1440.png') })
    // The arrow keys move between steps too.
    await page.keyboard.press('ArrowRight')
    await expect(page.getByRole('dialog', { name: 'Explore the map' })).toBeVisible()
    await page.keyboard.press('ArrowLeft')
    await expect(page.getByRole('dialog', { name: 'Report a concern' })).toBeVisible()

    let dialog = page.getByRole('dialog')
    while (!(await dialog.getByRole('button', { name: 'Get started' }).isVisible())) {
      await dialog.getByRole('button', { name: 'Next' }).click()
      dialog = page.getByRole('dialog')
    }
    await expect(page.getByRole('dialog', { name: "You're all set" })).toBeVisible()
    await dialog.getByRole('button', { name: 'Get started' }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await expect.poll(() => completedTours(page)).toEqual(['community'])

    await page.reload()
    await settle(page)
    await expect(page.getByRole('dialog')).toHaveCount(0)

    await page.getByRole('button', { name: 'Account menu' }).click()
    await page.getByRole('button', { name: 'Take the tour' }).click()
    await expect(page.getByRole('dialog', { name: 'Welcome to EcoMap' })).toBeVisible()
    await page.keyboard.press('Escape')
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  test('on a phone it points at the bottom navigation and fits the screen', async ({ page }) => {
    await page.setViewportSize(viewportFor(320))
    await signUpResident(page)
    await page.goto('/app')

    const walkthrough = page.getByRole('dialog', { name: 'Welcome to EcoMap' })
    await expect(walkthrough).toBeVisible()
    await expectCardOnScreen(page, 320)
    await walkthrough.getByRole('button', { name: 'Next' }).click()
    await expect(page.getByRole('dialog', { name: 'Report a concern' })).toBeVisible()
    await expectCardOnScreen(page, 320)
    expect(await horizontalOverflow(page)).toBe(0)
    await page.screenshot({ path: resolve(screenshotDir, 'walkthrough-320.png') })

    // Steps for links that only the desktop header has are left out.
    await page.getByRole('dialog').getByRole('button', { name: 'Skip tour' }).click()
    await expect.poll(() => completedTours(page)).toEqual(['community'])
  })

  test.describe('staff', () => {
    test.use({ storageState: authFile('menroStaff') })

    test('MENRO staff can replay the workspace walkthrough', async ({ page }) => {
      await page.setViewportSize(viewportFor(1440))
      await page.goto('/menro')
      await settle(page)
      await expect(page.getByRole('dialog')).toHaveCount(0)

      await page.getByRole('button', { name: 'Account menu' }).click()
      await page.getByRole('button', { name: 'Take the tour' }).click()
      const walkthrough = page.getByRole('dialog', { name: 'Welcome to the MENRO workspace' })
      await expect(walkthrough).toBeVisible()
      await walkthrough.getByRole('button', { name: 'Next' }).click()
      await expect(page.getByRole('dialog', { name: 'Your jurisdiction' })).toBeVisible()
      await page.getByRole('dialog').getByRole('button', { name: 'Next' }).click()
      // Sidebar steps open beside the sidebar.
      await expect(page.getByRole('dialog', { name: 'Concern management' })).toBeVisible()
      await expectCardOnScreen(page, 1440)
      await page.screenshot({ path: resolve(screenshotDir, 'walkthrough-menro-1440.png') })
      await page.getByRole('dialog').getByRole('button', { name: 'Skip tour' }).click()
      await expect(page.getByRole('dialog')).toHaveCount(0)
    })
  })
})
