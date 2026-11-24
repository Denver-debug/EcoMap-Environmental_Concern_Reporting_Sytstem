import { expect, test } from '@playwright/test'
import { ACCOUNTS, authFile, horizontalOverflow, overrideSettings, settle, viewportFor } from './support'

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
    expect((await login).postDataJSON()).toEqual({ email: ACCOUNTS.community, password: 'password', remember: false })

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

    await expect(page.getByText(/^Incorrect password\. \d+ attempts? left/)).toBeVisible()
    await expect(page).toHaveURL(/\/login$/)
  })

  test('an unknown email is reported on the email field', async ({ page }) => {
    await page.goto('/login')
    await page.locator('input[name=email]').fill('nobody@ecomap.test')
    await page.locator('input[name=password]').fill('password')
    await page.getByRole('button', { name: 'Sign in' }).click()

    await expect(page.getByText('No account uses this email address.', { exact: false })).toBeVisible()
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
    // A new account can browse, but must confirm its email before reporting.
    await expect(page.getByRole('region', { name: 'Verify your email' })).toContainText(email)

    // The first visit starts the walkthrough; skipping it is remembered for the next sign-in.
    const walkthrough = page.getByRole('dialog', { name: 'Welcome to EcoMap' })
    await walkthrough.getByRole('button', { name: 'Skip tour' }).click()
    await expect(walkthrough).toBeHidden()

    await signOut(page)
    await page.locator('input[name=email]').fill(email)
    await page.locator('input[name=password]').fill(NEW_PASSWORD)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await page.waitForURL('**/app')

    const me = await page.evaluate(async () => (await fetch('/api/auth/me', { headers: { Accept: 'application/json' } })).json())
    expect(me.data.municipality.id).toBe(gloria.id)
    expect(me.data.roles.map((role) => role.slug)).toEqual(['community'])
    expect(me.data.completed_tours).toEqual(['community'])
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

  test('a community account gets a municipality chosen from the directory and an invitation, not a password', async ({ page }) => {
    const email = `e2e.admin-made.${Date.now()}@example.com`
    await page.goto('/admin/users')
    await settle(page)
    await page.getByRole('button', { name: 'Create account' }).click()

    const dialog = page.getByRole('dialog', { name: 'Create account' })
    await dialog.getByLabel('Full name').fill('E2E Admin-made Resident')
    await dialog.getByLabel('Email').fill(email)
    await expect(dialog.getByLabel(/password/i)).toHaveCount(0)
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
    expect(created.invitation_pending).toBe(true)
  })
})

test.describe('password reset', () => {
  test('a reset code is requested without revealing whether the account exists', async ({ page }) => {
    await page.goto('/login')
    await page.locator('input[name=email]').fill('nobody@example.com')
    await page.getByRole('link', { name: 'Forgot password?' }).click()

    await expect(page.locator('input[name=email]')).toHaveValue('nobody@example.com')
    await page.getByRole('button', { name: 'Send reset code' }).click()
    const dialog = page.getByRole('dialog', { name: 'Choose a new password' })
    await expect(dialog).toBeVisible()
    await expect(dialog.getByText(/If an account uses nobody@example\.com/)).toBeVisible()
    await expect(dialog.locator('input[name=code]')).toBeFocused()

    await dialog.getByRole('button', { name: 'Close dialog' }).click()
    await expect(dialog).toBeHidden()
  })

  test('the emailed code and a new password lead back to sign-in', async ({ page }) => {
    let sent
    await page.route('**/api/auth/reset-password', async (route) => {
      sent = route.request().postDataJSON()
      await route.fulfill({ json: { data: null, message: 'Your password has been reset.', status: 200 } })
    })

    await page.goto('/forgot-password?email=ana%40example.com')
    await page.getByRole('button', { name: 'Already have a code?' }).click()
    const dialog = page.getByRole('dialog', { name: 'Choose a new password' })
    await dialog.locator('input[name=code]').fill('482 913')
    await expect(dialog.locator('input[name=code]')).toHaveValue('482913')
    await dialog.locator('input[name=password]').fill(NEW_PASSWORD)
    await dialog.locator('input[name=password_confirmation]').fill(NEW_PASSWORD)
    await dialog.getByRole('button', { name: 'Save new password' }).click()

    await page.waitForURL('**/login?reset=1')
    await expect(page.getByText('Your password has been reset. Sign in with your new password.')).toBeVisible()
    expect(sent).toMatchObject({ code: '482913', email: 'ana@example.com', password: NEW_PASSWORD })
  })
})

test.describe('email verification', () => {
  test('the emailed link confirms the address, or explains an expired one', async ({ page }) => {
    await page.route('**/api/auth/email/verify/**', (route) =>
      route.request().url().includes('signature=good')
        ? route.fulfill({ json: { data: { email_verified: true }, message: 'Verified.', status: 200 } })
        : route.fulfill({ status: 403, json: { message: 'Invalid signature.' } }),
    )

    await page.goto('/verify-email/1/abc?expires=1&signature=good')
    await expect(page.getByRole('heading', { name: 'Email verified' })).toBeVisible()

    await page.goto('/verify-email/1/abc?expires=1&signature=bad')
    await expect(page.getByRole('heading', { name: 'This link did not work' })).toBeVisible()
  })
})

test.describe('Google sign-in', () => {
  test('the button appears once Google is configured', async ({ page }) => {
    await overrideSettings(page, { auth: { google: true, firebase: { api_key: 'test', auth_domain: 'ecomap-test.firebaseapp.com', project_id: 'ecomap-test' } } })
    await page.goto('/login?redirect=%2Fapp%2Fmap')

    await expect(page.getByRole('button', { name: 'Continue with Google' })).toBeEnabled()
  })

  test('in development, an unconfigured Google button says what to set up', async ({ page }) => {
    await page.goto('/login')

    await expect(page.getByRole('button', { name: 'Continue with Google' })).toBeDisabled()
    await expect(page.getByText(/Google sign-in is not set up yet/)).toBeVisible()
  })

  test('a refused Google sign-in comes back as a message', async ({ page }) => {
    await page.goto('/login?error=account_suspended')
    await expect(page.getByText('This account is suspended. Contact your MENRO office.')).toBeVisible()
  })

  test('a resident without a municipality is asked to choose one first', async ({ browser }) => {
    const context = await browser.newContext({ storageState: authFile('community') })
    const page = await context.newPage()
    await page.route('**/api/auth/me', async (route) => {
      const response = await route.fetch()
      const body = await response.json()
      await route.fulfill({ response, json: { data: { ...body.data, municipality: null, profile_complete: false } } })
    })

    await page.goto('/app/map')
    await page.waitForURL(/\/welcome\?redirect=%2Fapp%2Fmap/)
    await expect(page.getByRole('heading', { name: 'Choose your community' })).toBeVisible()

    await context.close()
  })
})
