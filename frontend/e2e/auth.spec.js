import { expect, test } from '@playwright/test'
import { ACCOUNTS, authFile, horizontalOverflow, settle, viewportFor } from './support'

/**
 * Sign-in and account creation through the real UI and API, plus the
 * municipality picker's loading, error, and empty states (mocked responses).
 */
const NEW_PASSWORD = 'Str0ng!e2e-pass'

/** Fill the first registration step and move on to the municipality step. */
async function openCommunityStep(page, email) {
  await page.getByLabel('Full name').fill('E2E Resident')
  await page.getByLabel('Email').fill(email)
  await page.getByRole('button', { name: 'Continue' }).click()
  await expect(page.getByRole('group', { name: 'Your community' })).toBeVisible()
}

async function signOut(page) {
  await page.getByRole('button', { name: 'Account menu' }).click()
  await page.getByRole('button', { name: 'Sign out' }).click()
  await page.waitForURL('**/login')
}

test.describe('sign in', () => {
  test('a demo account signs in, stays signed in after a reload, and signs out', async ({ page }) => {
    await page.goto('/login')
    await page.getByText('Try a demo account').click()
    await page.getByRole('button', { name: /^Community/ }).click()

    const login = page.waitForRequest((request) => request.url().endsWith('/api/auth/login'))
    await page.getByRole('button', { name: 'Sign in' }).click()
    expect((await login).postDataJSON()).toEqual({ email: ACCOUNTS.community, password: 'password', remember: true })

    await page.waitForURL('**/app')
    await page.reload()
    await settle(page)
    await expect(page).toHaveURL(/\/app$/)

    await signOut(page)
    await page.goto('/app')
    await page.waitForURL(/\/login\?redirect=%2Fapp/)
  })

  test('a wrong password shows an error and stays signed out', async ({ page }) => {
    await page.goto('/login')
    await page.locator('input[name=email]').fill(ACCOUNTS.district)
    await page.locator('input[name=password]').fill('not-the-password')
    await page.getByRole('button', { name: 'Sign in' }).click()

    await expect(page.getByText('These credentials do not match our records.')).toBeVisible()
    await expect(page).toHaveURL(/\/login$/)
  })

  test('an API that is down is reported as unavailable, not as a credentials problem', async ({ page }) => {
    await page.goto('/login')
    await page.locator('input[name=email]').fill(ACCOUNTS.district)
    await page.locator('input[name=password]').fill('password')

    // What the Vite proxy answers when the Laravel API is not running.
    await page.route('**/api/auth/login', (route) => route.fulfill({ status: 502, contentType: 'text/plain', body: '' }))
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.getByText(/EcoMap is temporarily unavailable.*Laravel API did not respond/)).toBeVisible()

    // A network failure while fetching the CSRF cookie.
    await page.route('**/sanctum/csrf-cookie', (route) => route.abort('connectionrefused'))
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page.getByText(/Unable to reach EcoMap/)).toBeVisible()
    await expect(page).toHaveURL(/\/login$/)
  })
})

test.describe('registration', () => {
  test('lists municipalities from the API, submits the chosen id, and the account can sign in', async ({ page }) => {
    const directory = page.waitForResponse((response) => response.url().endsWith('/api/municipalities'))
    await page.goto('/register')
    const municipalities = (await (await directory).json()).data
    expect(municipalities.length).toBeGreaterThan(0)

    const email = `e2e.resident.${Date.now()}@example.com`
    await openCommunityStep(page, email)

    const picker = page.getByRole('group', { name: 'Municipality' })
    for (const municipality of municipalities) {
      await expect(picker.getByText(municipality.name, { exact: true })).toBeVisible()
    }

    const gloria = municipalities.find((municipality) => municipality.slug === 'gloria')
    await picker.getByText(gloria.name, { exact: true }).click()
    await page.getByLabel('Barangay').selectOption({ label: 'Maligaya' })
    await page.getByRole('button', { name: 'Continue' }).click()

    await page.locator('input[name=password]').fill(NEW_PASSWORD)
    await page.locator('input[name=password_confirmation]').fill(NEW_PASSWORD)
    const register = page.waitForRequest((request) => request.url().endsWith('/api/auth/register'))
    await page.getByRole('button', { name: 'Create account' }).click()

    const payload = (await register).postDataJSON()
    expect(payload.municipality_id).toBe(gloria.id)
    expect(typeof payload.barangay_id).toBe('number')
    await page.waitForURL('**/app')

    await signOut(page)
    await page.locator('input[name=email]').fill(email)
    await page.locator('input[name=password]').fill(NEW_PASSWORD)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await page.waitForURL('**/app')

    const me = await page.evaluate(async () => (await fetch('/api/auth/me', { headers: { Accept: 'application/json' } })).json())
    expect(me.data.municipality.id).toBe(gloria.id)
    expect(me.data.roles.map((role) => role.slug)).toEqual(['community'])
  })

  test('shows loading, an error with a working retry, and an empty directory', async ({ page }) => {
    let release
    const held = new Promise((resolve) => {
      release = resolve
    })
    let mode = 'fail'
    await page.route('**/api/municipalities', async (route) => {
      if (mode === 'fail') {
        await held
        return route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Server Error' }) })
      }
      if (mode === 'empty') return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: [] }) })
      return route.continue()
    })

    await page.goto('/register')
    await openCommunityStep(page, 'e2e.states@example.com')
    await expect(page.getByRole('status', { name: 'Loading municipalities' })).toBeVisible()

    release()
    const alert = page.getByRole('alert').filter({ hasText: 'Municipalities could not be loaded' })
    await expect(alert).toBeVisible()
    await expect(alert).toContainText('Something went wrong on our side.')

    mode = 'live'
    await alert.getByRole('button', { name: 'Try again' }).click()
    await expect(page.getByRole('group', { name: 'Municipality' }).getByText('Gloria', { exact: true })).toBeVisible()

    mode = 'empty'
    await page.reload()
    await openCommunityStep(page, 'e2e.states@example.com')
    await expect(page.getByText('No municipalities yet')).toBeVisible()
    await page.getByRole('button', { name: 'Continue' }).click()
    await expect(page.getByRole('group', { name: 'Your community' })).toBeVisible()
  })

  for (const width of [320, 1440]) {
    test(`the municipality step fits at ${width}px`, async ({ page }) => {
      await page.setViewportSize(viewportFor(width))
      await page.goto('/register')
      await openCommunityStep(page, 'e2e.width@example.com')
      await expect(page.getByRole('group', { name: 'Municipality' }).getByText('Gloria', { exact: true })).toBeVisible()
      expect(await horizontalOverflow(page)).toBe(0)
    })
  }
})

test.describe('administrator account creation', () => {
  test.use({ storageState: authFile('systemAdmin') })

  test('a community account gets a municipality chosen from the directory', async ({ page }) => {
    const email = `e2e.admin-made.${Date.now()}@example.com`
    await page.goto('/admin/users')
    await settle(page)
    await page.getByRole('button', { name: 'Create account' }).click()

    const dialog = page.getByRole('dialog', { name: 'Create account' })
    await dialog.getByLabel('Full name').fill('E2E Admin-made Resident')
    await dialog.getByLabel('Email').fill(email)
    await dialog.getByLabel('Temporary password').fill(NEW_PASSWORD)
    await dialog.getByLabel('Role').selectOption('community')

    const municipality = dialog.getByLabel('Municipality')
    await expect(municipality.locator('option', { hasText: 'Gloria' })).toHaveCount(1)
    await municipality.selectOption({ label: 'Gloria' })
    await dialog.getByLabel('Barangay').selectOption({ label: 'Maligaya' })

    const create = page.waitForResponse((response) => response.url().endsWith('/api/admin/users') && response.request().method() === 'POST')
    await dialog.getByRole('button', { name: 'Create account' }).click()
    const response = await create
    expect(response.status()).toBe(201)

    const created = (await response.json()).data
    expect(created.municipality.name).toBe('Gloria')
    expect(created.barangay.name).toBe('Maligaya')
    expect(created.roles.map((role) => role.slug)).toEqual(['community'])
  })
})
