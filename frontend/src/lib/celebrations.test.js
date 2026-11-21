import assert from 'node:assert/strict'
import { test } from 'node:test'
import { confettiPieces, happenedWithin, newlyEarned, settled, stepPiece } from './celebrations.js'

/** Deterministic generator so the pieces are the same on every run. */
function seeded(seed = 7) {
  let state = seed
  return () => {
    state = (state * 16807) % 2147483647
    return (state - 1) / 2147483646
  }
}

test('launches every piece upward from the bottom of the screen in the given colours', () => {
  const pieces = confettiPieces(50, 400, 800, ['#111111', '#222222'], seeded())
  assert.equal(pieces.length, 50)
  for (const piece of pieces) {
    assert.ok(piece.vy < 0, 'moves up first')
    assert.ok(piece.y > 800)
    assert.ok(['#111111', '#222222'].includes(piece.color))
  }
})

test('gravity brings the pieces back down until they settle below the screen', () => {
  let pieces = confettiPieces(20, 400, 800, ['#05825a'], seeded(3))
  let elapsed = 0
  while (!settled(pieces, 800, elapsed) && elapsed < 10) {
    pieces = pieces.map((piece) => stepPiece(piece, 1 / 60))
    elapsed += 1 / 60
  }
  assert.ok(elapsed < 10, 'settles within ten seconds')
  assert.ok(elapsed > 0.6)
})

test('is not settled before the pieces have had time to rise', () => {
  const pieces = confettiPieces(5, 400, 800, ['#05825a'], seeded())
  assert.equal(settled(pieces, 800, 0), false)
})

test('finds badges earned since the last visit, newest first', () => {
  const badges = [
    { id: 1, earned_at: '2026-11-01T00:00:00Z' },
    { id: 2, earned_at: '2026-11-20T00:00:00Z' },
    { id: 3, earned_at: null },
    { id: 4, earned_at: '2026-11-21T00:00:00Z' },
  ]
  assert.deepEqual(newlyEarned([1], badges).map((badge) => badge.id), [4, 2])
  assert.deepEqual(newlyEarned([1, 2, 4], badges), [])
})

test('celebrates only recent events', () => {
  const now = Date.parse('2026-11-21T12:00:00Z')
  assert.equal(happenedWithin('2026-11-20T12:00:00Z', 14, now), true)
  assert.equal(happenedWithin('2026-10-01T12:00:00Z', 14, now), false)
  assert.equal(happenedWithin(null, 14, now), false)
  assert.equal(happenedWithin('not a date', 14, now), false)
})
