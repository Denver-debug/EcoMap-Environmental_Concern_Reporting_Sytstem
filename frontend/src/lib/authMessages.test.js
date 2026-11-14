import assert from 'node:assert/strict'
import { test } from 'node:test'
import { accountReturnMessage, authErrorMessage } from './authMessages.js'

test('explains known sign-in errors', () => {
  assert.match(authErrorMessage('account_suspended'), /suspended/)
  assert.match(authErrorMessage('google_cancelled'), /cancelled/)
})

test('never echoes an unknown code from the URL', () => {
  assert.equal(authErrorMessage('<script>alert(1)</script>'), 'Sign-in did not finish. Please try again.')
  assert.equal(authErrorMessage(null), null)
})

test('explains why Google sent a signed-in user back', () => {
  assert.match(accountReturnMessage('google_mismatch'), /not the one linked/)
  assert.match(accountReturnMessage('google_in_use'), /another account/)
  assert.equal(accountReturnMessage('<img src=x>'), 'Google did not finish. Please try again.')
  assert.equal(accountReturnMessage(''), null)
})
