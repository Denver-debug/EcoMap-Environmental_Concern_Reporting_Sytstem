import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { deviceLabel, isMobileAgent } from './devices.js'

describe('deviceLabel', () => {
  it('names common browsers and systems', () => {
    assert.equal(deviceLabel('Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36'), 'Chrome on Android')
    assert.equal(deviceLabel('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'), 'Safari on iOS')
    assert.equal(deviceLabel('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 Edg/130.0'), 'Edge on Windows')
    assert.equal(deviceLabel('Mozilla/5.0 (Macintosh; Intel Mac OS X 14.6; rv:132.0) Gecko/20100101 Firefox/132.0'), 'Firefox on macOS')
  })

  it('falls back when the agent is missing or unfamiliar', () => {
    assert.equal(deviceLabel(null), 'Unknown device')
    assert.equal(deviceLabel('curl/8.4.0'), 'Unknown device')
  })
})

describe('isMobileAgent', () => {
  it('tells phones from desktops', () => {
    assert.equal(isMobileAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X)'), true)
    assert.equal(isMobileAgent('Mozilla/5.0 (Windows NT 10.0; Win64; x64)'), false)
  })
})
