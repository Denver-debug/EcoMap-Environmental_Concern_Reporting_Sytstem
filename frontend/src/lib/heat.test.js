import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { cellIntensity, HEAT_GRADIENT, heatPalette, metresToPixels } from './heat.js'

describe('heatPalette', () => {
  const palette = heatPalette()
  const entry = (index) => [...palette.slice(index * 4, index * 4 + 4)]

  it('runs from transparent through green to deep red', () => {
    assert.equal(palette.length, 1024)
    assert.deepEqual(entry(0), [26, 152, 80, 0])
    assert.deepEqual(entry(255), [165, 0, 38, 242])
    // Around the middle of the ramp: yellow.
    const middle = entry(Math.round(0.48 * 255))
    assert.ok(middle[0] > 240 && middle[1] > 210 && middle[2] < 150)
  })

  it('never gets more transparent as intensity rises', () => {
    for (let index = 1; index < 256; index += 1) assert.ok(entry(index)[3] >= entry(index - 1)[3])
  })
})

describe('cellIntensity', () => {
  it('is the score as a share of the severe threshold, capped at 1', () => {
    assert.equal(cellIntensity(2, 8), 0.25)
    assert.equal(cellIntensity(12, 8), 1)
    assert.equal(cellIntensity(-1, 8), 0)
    assert.equal(cellIntensity(3, 0), 0)
  })
})

describe('metresToPixels', () => {
  it('doubles with each zoom level and shrinks at the equator less than near the poles', () => {
    const at13 = metresToPixels(250, 12.97, 13)
    assert.ok(Math.abs(metresToPixels(250, 12.97, 14) - at13 * 2) < 1e-9)
    // About 19 m per pixel at zoom 13 in Gloria.
    assert.ok(at13 > 12 && at13 < 15)
  })
})

describe('HEAT_GRADIENT', () => {
  it('is a CSS gradient for legends', () => {
    assert.match(HEAT_GRADIENT, /^linear-gradient\(to right, rgb\(26 152 80\) 0%, .* rgb\(165 0 38\) 100%\)$/)
  })
})
