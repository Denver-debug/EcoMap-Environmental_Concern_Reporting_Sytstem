import assert from 'node:assert/strict'
import { test } from 'node:test'
import { authErrorMessage } from './authMessages.js'

test('explains known sign-in errors', () => {
  assert.match(authErrorMessage('account_suspended'), /suspended/)
  assert.match(authErrorMessage('google_cancelled'), /cancelled/)
})

test('never echoes an unknown code from the URL', () => {
  assert.equal(authErrorMessage('<script>alert(1)</script>'), 'Sign-in did not finish. Please try again.')
  assert.equal(authErrorMessage(null), null)
})
