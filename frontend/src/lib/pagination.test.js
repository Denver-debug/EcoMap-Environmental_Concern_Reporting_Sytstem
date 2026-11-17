import assert from 'node:assert/strict'
import { test } from 'node:test'
import { paginate } from './pagination.js'

const letters = ['a', 'b', 'c', 'd', 'e']

test('returns one page and paginator meta', () => {
  const { items, meta } = paginate(letters, 2, 2)
  assert.deepEqual(items, ['c', 'd'])
  assert.deepEqual(meta, { current_page: 2, last_page: 3, per_page: 2, total: 5 })
})

test('shows the last page when the list shrinks below the current page', () => {
  const { items, meta } = paginate(letters.slice(0, 3), 3, 2)
  assert.deepEqual(items, ['c'])
  assert.equal(meta.current_page, 2)
})

test('treats an empty or missing list as one empty page', () => {
  assert.deepEqual(paginate([], 4, 10), { items: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } })
  assert.deepEqual(paginate(undefined, 1, 10).items, [])
})
