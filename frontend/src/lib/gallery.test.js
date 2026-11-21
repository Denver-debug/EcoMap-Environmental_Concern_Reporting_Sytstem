import assert from 'node:assert/strict'
import { test } from 'node:test'
import { beforeAfterPair, coverMedia, ordinal } from './gallery.js'

const image = (id, role) => ({ id, type: 'image', role, thumbnail_url: `/thumb/${id}` })

test('covers a clean-up with its after photo, not the before photo', () => {
  assert.equal(coverMedia({ media: [image(1, 'before'), image(2, 'after')] }).id, 2)
  assert.equal(coverMedia({ media: [image(3, 'photo')] }).id, 3)
})

test('falls back to a video still, and to nothing for a video without one', () => {
  assert.equal(coverMedia({ media: [{ id: 4, type: 'video', role: 'photo', thumbnail_url: '/still' }] }).id, 4)
  assert.equal(coverMedia({ media: [{ id: 5, type: 'video', role: 'photo', thumbnail_url: null }] }), null)
  assert.equal(coverMedia({}), null)
})

test('pairs before and after photos only when both exist', () => {
  assert.deepEqual(beforeAfterPair({ media: [image(1, 'before'), image(2, 'after')] }), { before: image(1, 'before'), after: image(2, 'after') })
  assert.equal(beforeAfterPair({ media: [image(2, 'after')] }), null)
})

test('names places in English', () => {
  assert.deepEqual([1, 2, 3, 4, 11, 12, 13, 21, 22, 101].map(ordinal), ['1st', '2nd', '3rd', '4th', '11th', '12th', '13th', '21st', '22nd', '101st'])
})
