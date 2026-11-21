import assert from 'node:assert/strict'
import { test } from 'node:test'
import { claimPayload, parseClaimCode, stockLabel } from './rewards.js'

test('encodes a claim code for its QR code', () => {
  assert.equal(claimPayload('k7qm-4d2p'), 'ecomap:reward:K7QM4D2P')
})

test('reads scanned and typed claim codes', () => {
  assert.equal(parseClaimCode('ecomap:reward:K7QM4D2P'), 'K7QM4D2P')
  assert.equal(parseClaimCode(' ECOMAP:REWARD:k7qm-4d2p '), 'K7QM4D2P')
  assert.equal(parseClaimCode('k7qm 4d2p'), 'K7QM4D2P')
})

test('ignores event tickets and other QR codes', () => {
  assert.equal(parseClaimCode('ecomap:ticket:K7QM4D2P'), null)
  assert.equal(parseClaimCode('https://example.com/K7QM4D2P'), null)
  assert.equal(parseClaimCode('abc'), null)
})

test('describes the stock left', () => {
  assert.equal(stockLabel({ stock: null, remaining: null }), null)
  assert.equal(stockLabel({ stock: 20, remaining: 0 }), 'Out of stock')
  assert.equal(stockLabel({ stock: 20, remaining: 7 }), '7 of 20 left')
})
