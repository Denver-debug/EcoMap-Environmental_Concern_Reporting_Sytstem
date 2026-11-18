import assert from 'node:assert/strict'
import { test } from 'node:test'
import { findTarget, placeCard } from './walkthrough.js'

const box = (left, top, width, height) => ({ left, top, width, height, right: left + width, bottom: top + height })
const card = { width: 320, height: 200 }
const desktop = { width: 1440, height: 900 }
const phone = { width: 375, height: 812 }

test('centres the card when a step points at nothing', () => {
  assert.deepEqual(placeCard(null, card, desktop), { side: 'center', top: 350, left: 560 })
})

test('opens below a header control and keeps the card on screen', () => {
  const bell = box(1340, 20, 40, 40)
  const place = placeCard(bell, card, desktop)
  assert.equal(place.side, 'bottom')
  assert.equal(place.top, 72)
  assert.equal(place.left, 1440 - 320 - 16)
})

test('opens above the bottom navigation on phones', () => {
  const report = box(150, 750, 75, 62)
  const place = placeCard(report, card, phone)
  assert.equal(place.side, 'top')
  assert.equal(place.top, 750 - 12 - 200)
  assert.equal(place.left, 150 + 37.5 - 160)
})

test('follows the preferred sides, e.g. beside the staff sidebar', () => {
  const item = box(16, 400, 224, 44)
  const place = placeCard(item, card, desktop, ['right', 'bottom'])
  assert.equal(place.side, 'right')
  assert.equal(place.left, 252)
  assert.equal(place.top, 400 + 22 - 100)
})

test('pins the card to the bottom when no side has room', () => {
  const tall = box(0, 0, 375, 812)
  const place = placeCard(tall, card, phone)
  assert.equal(place.side, 'center')
  assert.equal(place.top, 812 - 200 - 16)
})

test('picks the first target that is on screen', () => {
  const hidden = { getClientRects: () => [] }
  const shown = { getClientRects: () => [{}] }
  const root = {
    querySelectorAll: (selector) => ({ '.desktop': [hidden], '.phone': [hidden, shown] })[selector] ?? [],
  }

  assert.equal(findTarget(['.desktop', '.phone'], root), shown)
  assert.equal(findTarget('.desktop', root), null)
  assert.equal(findTarget(undefined, root), null)
})
