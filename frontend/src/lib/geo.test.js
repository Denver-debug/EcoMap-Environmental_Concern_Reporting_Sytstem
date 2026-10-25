import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { distanceToLineMeters, evaluateFix, formatDistance, formatDuration, hasArrived, haversineMeters, offRouteThreshold, toPoint } from './geo.js'

// A straight east–west road through Gloria, as GeoJSON [lng, lat] pairs.
const ROAD = [
  [121.46, 12.97],
  [121.47, 12.97],
  [121.48, 12.97],
]
// 0.001° of latitude is about 111 m.
const north = (metres) => ({ lat: 12.97 + metres / 111_195, lng: 121.475, accuracy: 10 })

describe('distances', () => {
  it('measures great-circle distance', () => {
    const metres = haversineMeters({ lat: 12.97, lng: 121.46 }, { lat: 12.97, lng: 121.47 })
    assert.ok(Math.abs(metres - 1084) < 5, `got ${metres}`)
  })

  it('measures how far a point is from a route line', () => {
    assert.ok(Math.abs(distanceToLineMeters(north(80), ROAD) - 80) < 1)
    assert.ok(distanceToLineMeters(north(0), ROAD) < 0.5)
    assert.equal(distanceToLineMeters(north(10), []), Infinity)
  })

  it('reads API coordinates and rejects invalid ones', () => {
    assert.deepEqual(toPoint('12.9731000', '121.4790000'), { lat: 12.9731, lng: 121.479 })
    assert.equal(toPoint(null, '121.47'), null)
    assert.equal(toPoint('95', '121.47'), null)
  })
})

describe('rerouting', () => {
  const base = { coordinates: ROAD, now: 100_000, lastRequestAt: 0, online: true }

  it('scales the off-route threshold with GPS accuracy, within limits', () => {
    assert.equal(offRouteThreshold(5), 50)
    assert.equal(offRouteThreshold(40), 80)
    assert.equal(offRouteThreshold(400), 150)
  })

  it('ignores ordinary GPS wobble near the route', () => {
    const result = evaluateFix({ ...base, fix: north(30), offRouteCount: 1 })
    assert.equal(result.reroute, false)
    assert.equal(result.offRouteCount, 0)
  })

  it('needs consecutive off-route fixes before asking again', () => {
    const first = evaluateFix({ ...base, fix: north(200) })
    assert.deepEqual([first.reroute, first.offRouteCount, first.reason], [false, 1, 'confirming'])

    const second = evaluateFix({ ...base, fix: north(210), offRouteCount: first.offRouteCount })
    assert.deepEqual([second.reroute, second.reason], [true, 'off-route'])
  })

  it('does not reroute on inaccurate fixes, offline, or too soon', () => {
    assert.equal(evaluateFix({ ...base, fix: { ...north(400), accuracy: 300 }, offRouteCount: 5 }).reason, 'inaccurate')
    assert.equal(evaluateFix({ ...base, fix: north(400), offRouteCount: 5, online: false }).reason, 'offline')
    assert.equal(evaluateFix({ ...base, fix: north(400), offRouteCount: 5, lastRequestAt: 95_000 }).reason, 'throttled')
  })
})

describe('arrival and formatting', () => {
  it('detects arrival within about 30 m', () => {
    const destination = { lat: 12.97, lng: 121.475 }
    assert.equal(hasArrived(north(20), destination), true)
    assert.equal(hasArrived(north(120), destination), false)
  })

  it('formats distances and durations for people', () => {
    assert.equal(formatDistance(2310), '2.3 km')
    assert.equal(formatDistance(84), '80 m')
    assert.equal(formatDuration(313), '5 min')
    assert.equal(formatDuration(4000), '1 h 7 min')
  })
})
