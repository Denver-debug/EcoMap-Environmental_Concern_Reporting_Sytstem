import assert from 'node:assert/strict'
import { test } from 'node:test'
import { homePath, isLocalPath } from './routes.js'

test('sends each signed-in user to their own area', () => {
  assert.equal(homePath({ home: 'menro', profile_complete: true }), '/menro')
  assert.equal(homePath({ home: 'community', profile_complete: true }), '/app')
  assert.equal(homePath(null), '/app')
})

test('asks residents without a municipality to finish their profile first', () => {
  assert.equal(homePath({ home: 'community', profile_complete: false }), '/welcome')
})

test('accepts only paths inside the application', () => {
  assert.equal(isLocalPath('/app/reports?page=2'), true)
  assert.equal(isLocalPath('//evil.example'), false)
  assert.equal(isLocalPath('/\\evil.example'), false)
  assert.equal(isLocalPath('https://evil.example'), false)
  assert.equal(isLocalPath(undefined), false)
})
