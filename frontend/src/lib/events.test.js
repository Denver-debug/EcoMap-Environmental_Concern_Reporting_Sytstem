import assert from 'node:assert/strict'
import { test } from 'node:test'
import { dateParts, eventSchedule, formatTicket, mapLink, parseTicket, ticketPayload } from './events.js'

test('formats ticket codes in two groups', () => {
  assert.equal(formatTicket('K7QM4D2P'), 'K7QM-4D2P')
  assert.equal(formatTicket('k7qm-4d2p'), 'K7QM-4D2P')
})

test('encodes a ticket for its QR code', () => {
  assert.equal(ticketPayload('k7qm-4d2p'), 'ecomap:ticket:K7QM4D2P')
})

test('reads scanned and typed tickets', () => {
  assert.equal(parseTicket('ecomap:ticket:K7QM4D2P'), 'K7QM4D2P')
  assert.equal(parseTicket('  ECOMAP:TICKET:k7qm-4d2p '), 'K7QM4D2P')
  assert.equal(parseTicket('k7qm 4d2p'), 'K7QM4D2P')
})

test('ignores QR codes that are not EcoMap tickets', () => {
  assert.equal(parseTicket('https://example.com/K7QM4D2P'), null)
  assert.equal(parseTicket('WIFI:S:home;T:WPA;P:secret;;'), null)
  assert.equal(parseTicket('abc'), null)
  assert.equal(parseTicket(''), null)
})

test('builds the calendar tile in the municipality time zone', () => {
  // 23:30 UTC on 14 Nov is 7:30 AM on 15 Nov in Manila.
  assert.deepEqual(dateParts('2026-11-14T23:30:00Z', 'Asia/Manila'), { month: 'Nov', day: '15', weekday: 'Sun' })
})

test('shows one date for a same-day event and both for a multi-day one', () => {
  assert.equal(eventSchedule('2026-11-14T22:00:00Z', '2026-11-15T01:00:00Z', 'Asia/Manila'), 'Sun, Nov 15 · 6:00 AM – 9:00 AM')
  assert.match(eventSchedule('2026-11-14T22:00:00Z', '2026-11-16T01:00:00Z', 'Asia/Manila'), /^Sun, Nov 15 · 6:00 AM – Mon, Nov 16 · 9:00 AM$/)
})

test('links to the event pin on OpenStreetMap', () => {
  assert.equal(mapLink({ lat: 12.97, lng: 121.48 }), 'https://www.openstreetmap.org/?mlat=12.97&mlon=121.48#map=17/12.97/121.48')
  assert.equal(mapLink(null), null)
})
