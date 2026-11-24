import { resolve } from 'node:path'
import { expect, test } from '@playwright/test'
import { ACCOUNTS, authFile, settle, skipReportPrompts, SPA_HEADERS } from './support'

const PHOTO = resolve(import.meta.dirname, 'fixtures/sample-photo.jpg')

/**
 * The core workflow across roles, through the real UI and API:
 * a resident reports on a phone, the MENRO administrator verifies and
 * assigns, field staff respond and resolve with evidence, and the resident
 * sees the resolution and a single +25 EcoPoints credit.
 */
test('a report moves from submission to resolution across roles', async ({ browser }) => {
  // 1. Resident submits a report on a phone-sized screen.
  const resident = await browser.newContext({ storageState: authFile('community'), viewport: { width: 390, height: 844 } })
  const residentPage = await resident.newPage()
  await residentPage.goto('/app/report')
  await settle(residentPage)
  await skipReportPrompts(residentPage)

  await residentPage.getByText('Illegal Dumping', { exact: true }).click()
  await residentPage.getByLabel('Description').fill('E2E test: sacks of household waste dumped beside the barangay road drainage.')
  await residentPage.getByLabel('Barangay').selectOption({ label: 'Maligaya' })
  await residentPage.getByLabel('Location details').fill('Roadside drainage near the chapel')
  await residentPage.getByRole('button', { name: 'Enter coordinates' }).click()
  await residentPage.getByLabel('Latitude').fill('12.9712')
  await residentPage.getByLabel('Longitude').fill('121.4783')
  await residentPage.locator('input[type=file]').setInputFiles(PHOTO)
  await expect(residentPage.getByRole('img', { name: 'Selected photo 1' })).toBeVisible()
  await residentPage.getByLabel('I confirm this report is accurate.').check()
  await residentPage.getByRole('button', { name: 'Submit concern' }).click()

  await residentPage.waitForURL(/\/app\/reports\/\d+$/)
  const reportId = residentPage.url().split('/').pop()
  await expect(residentPage.getByText('Submitted', { exact: true }).first()).toBeVisible()
  await expect(residentPage.getByText('No reward until MENRO verifies this report.')).toBeVisible()

  // 2. MENRO administrator verifies and assigns.
  const admin = await browser.newContext({ storageState: authFile('menroAdmin'), viewport: { width: 1440, height: 900 } })
  const adminPage = await admin.newPage()
  await adminPage.goto(`/menro/concerns/${reportId}`)
  await settle(adminPage)
  await expect(adminPage.getByText('E2E test: sacks of household waste')).toBeVisible()

  await adminPage.getByRole('button', { name: 'Start verification' }).click()
  await expect(adminPage.getByRole('button', { name: 'Verify report' })).toBeVisible()
  await adminPage.getByLabel('Verification note (MENRO only)').fill('Photo and pin checked.')
  await adminPage.getByRole('button', { name: 'Verify report' }).click()

  await expect(adminPage.getByRole('button', { name: 'Assign report' })).toBeVisible()
  const assignee = adminPage.getByLabel('Assign to')
  const joel = await assignee.locator('option', { hasText: 'Joel Mendoza' }).first().getAttribute('value')
  await assignee.selectOption(joel)
  await adminPage.getByRole('button', { name: 'Assign report' }).click()
  await expect(adminPage.getByText('Assigned by Maria Santos')).toBeVisible()

  // 3. Assigned staff responds, starts work, and resolves with evidence.
  const staff = await browser.newContext({ storageState: authFile('menroStaff'), viewport: { width: 1024, height: 900 } })
  const staffPage = await staff.newPage()
  await staffPage.goto(`/menro/concerns/${reportId}`)
  await settle(staffPage)

  await staffPage.getByLabel('Action note').fill('Site inspected; collection scheduled with barangay personnel.')
  await staffPage.getByRole('button', { name: 'Save response note' }).click()
  await expect(staffPage.getByRole('button', { name: 'Confirm resolution' })).toBeVisible()

  await staffPage.getByLabel('Resolution description').fill('Waste collected for proper disposal; drainage cleared and flowing.')
  await staffPage.locator('input[type=file]').last().setInputFiles(PHOTO)
  await staffPage.getByLabel('Evidence shows the completed work').check()
  await staffPage.getByLabel('Location and completion details confirmed').check()
  await staffPage.getByRole('button', { name: 'Confirm resolution' }).click()
  await expect(staffPage.getByRole('heading', { name: 'Resolution', exact: true })).toBeVisible()

  // 4. The resident sees the resolution and exactly one verification credit.
  await residentPage.reload()
  await settle(residentPage)
  await expect(residentPage.getByText('Resolved', { exact: true }).first()).toBeVisible()
  await expect(residentPage.getByText('Waste collected for proper disposal; drainage cleared and flowing.')).toBeVisible()
  await expect(residentPage.getByText('+25 from this report · Credited once on verification.')).toBeVisible()

  // 5. The resident says the concern persists; the administrator keeps it resolved with a reply.
  await residentPage.getByLabel('What do you still see?').fill('E2E test: new sacks appeared at the same drainage.')
  await residentPage.getByRole('button', { name: 'Tell MENRO' }).click()
  await expect(residentPage.getByText('MENRO is reviewing your follow-up.')).toBeVisible()

  await adminPage.reload()
  await settle(adminPage)
  await expect(adminPage.getByRole('heading', { name: 'Reporter says it persists' })).toBeVisible()
  await adminPage.getByRole('button', { name: 'Keep resolved' }).click()
  await adminPage.getByLabel('Reply to the reporter').fill('Checked on site: the new sacks are on private land and the owner will clear them.')
  await adminPage.getByRole('button', { name: 'Send reply' }).click()
  await expect(adminPage.getByText('Kept resolved')).toBeVisible()

  await residentPage.reload()
  await settle(residentPage)
  await expect(residentPage.getByText('MENRO kept the report resolved.')).toBeVisible()

  await Promise.all([resident.close(), admin.close(), staff.close()])
})

test('GIS & analytics prints as a report without the app chrome', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('menroAdmin'), viewport: { width: 1440, height: 900 } })
  const page = await context.newPage()
  await page.goto('/menro/analytics')
  await settle(page)

  const report = page.getByRole('article', { name: 'Printable report' })
  await expect(page.getByRole('button', { name: 'Print report' })).toBeVisible()
  await expect(report).toBeHidden()

  await page.emulateMedia({ media: 'print' })
  await expect(report.getByRole('heading', { name: /^Environmental concern report · / })).toBeVisible()
  await expect(report.getByRole('heading', { name: 'Recurring locations' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Print report' })).toBeHidden()
  await expect(page.getByRole('link', { name: /^Notifications/ })).toBeHidden()

  await context.close()
})

test('community members cannot open the MENRO workspace', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('community') })
  const page = await context.newPage()

  await page.goto('/menro')
  await expect(page).toHaveURL(/\/app$/)

  const response = await page.request.get('/api/menro/concerns', { headers: SPA_HEADERS })
  expect(response.status()).toBe(403)

  const anonymous = await page.request.get('/api/menro/concerns', { headers: { Accept: 'text/html' } })
  expect(anonymous.status()).toBe(401)

  await context.close()
})

test('a MENRO administrator cannot read another municipality\'s report', async ({ browser }) => {
  const context = await browser.newContext({ storageState: authFile('menroAdmin') })
  const page = await context.newPage()
  await page.goto('/menro')

  // Demo Town reports are seeded last; find one through the system administrator.
  const adminContext = await browser.newContext({ storageState: authFile('systemAdmin') })
  const adminPage = await adminContext.newPage()
  await adminPage.goto('/admin')
  const demoTown = (await (await adminPage.request.get('/api/municipalities', { headers: SPA_HEADERS })).json()).data.find((item) => item.slug === 'demo-town')
  const foreign = (await (await adminPage.request.get(`/api/menro/concerns?municipality_id=${demoTown.id}&per_page=1`, { headers: SPA_HEADERS })).json()).data[0]

  const response = await page.request.get(`/api/menro/concerns/${foreign.id}`, { headers: SPA_HEADERS })
  expect(response.status()).toBe(404)

  await page.goto(`/menro/concerns/${foreign.id}`)
  await expect(page.getByText('We could not find that record.')).toBeVisible()

  await Promise.all([context.close(), adminContext.close()])
})

test('signing out ends the session and returns to the sign-in page', async ({ browser }) => {
  // Sign in fresh so the shared stored sessions stay valid for other tests.
  const context = await browser.newContext()
  const page = await context.newPage()
  await page.goto('/login')
  await page.locator('input[name=email]').fill(ACCOUNTS.community)
  await page.locator('input[name=password]').fill('password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/app$/)

  await page.getByRole('button', { name: /Account menu/ }).click()
  await page.getByRole('button', { name: 'Sign out' }).click()
  await expect(page).toHaveURL(/\/login$/)
  await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible()

  await page.goto('/app')
  await expect(page).toHaveURL(/\/login\?redirect=/)

  await context.close()
})
