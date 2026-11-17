import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { passwordChecks, passwordLevel, passwordProblem } from './passwordPolicy.js'

describe('passwordChecks', () => {
  it('labels the length rule with the policy minimum', () => {
    assert.equal(passwordChecks('', { min_length: 14, max_length: 64 })[0].label, '14+ characters')
  })

  it('treats non-ASCII letters and punctuation like the API does', () => {
    const checks = Object.fromEntries(passwordChecks('Ñandú-Ñandú-2026').map((check) => [check.id, check.passed]))
    assert.deepEqual(checks, { length: true, case: true, number: true, symbol: true })
  })
})

describe('passwordLevel', () => {
  it('is too short below the minimum, however varied', () => {
    assert.equal(passwordLevel('Abcdef1!'), 0)
  })

  it('stays weak or fair while a rule is missed', () => {
    assert.equal(passwordLevel('alllowercaseletters'), 1)
    assert.equal(passwordLevel('NoSymbols1234abc'), 2)
  })

  it('is good when every rule is met and strong with length to spare', () => {
    assert.equal(passwordLevel('Valid!Pass01'), 3)
    assert.equal(passwordLevel('Valid!Passw0rd-2026'), 4)
  })
})

describe('passwordProblem', () => {
  it('explains the first broken rule', () => {
    assert.equal(passwordProblem('short'), 'Use at least 12 characters.')
    assert.equal(passwordProblem(`Aa1!${'x'.repeat(61)}`), 'Use at most 64 characters.')
    assert.equal(passwordProblem('lowercase-only-123'), 'Use upper and lowercase letters, a number, and a symbol.')
  })

  it('is null for a password that meets the policy', () => {
    assert.equal(passwordProblem('Valid!Passw0rd-2026'), null)
  })
})
