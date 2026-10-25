import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { categoryColor, markerFill, markerHtml, STATUS_GLYPHS, statusGroup } from './markers.js'

describe('statusGroup', () => {
  it('groups workflow statuses for the legend', () => {
    assert.equal(statusGroup('submitted').id, 'awaiting')
    assert.equal(statusGroup({ value: 'in_progress' }).id, 'active')
    assert.equal(statusGroup('resolved').id, 'resolved')
    assert.equal(statusGroup('duplicate').id, 'closed')
  })
})

describe('markerFill', () => {
  it('follows the status by default and the category on request', () => {
    const marker = { status: { value: 'resolved' }, category: { slug: 'water-pollution', color: '#1570b3' } }

    assert.equal(markerFill(marker), '#05825a')
    assert.equal(markerFill(marker, 'category'), '#1570b3')
  })

  it('gives uncoloured categories a stable fallback', () => {
    const category = { slug: 'mangrove-cutting', color: null }
    assert.equal(categoryColor(category), categoryColor({ ...category }))
    assert.match(categoryColor(category), /^#[0-9a-f]{6}$/)
  })
})

describe('markerHtml', () => {
  it('draws a status glyph so colour is never the only cue', () => {
    const html = markerHtml({ status: { value: 'rejected' }, category: {} })
    assert.ok(html.includes(STATUS_GLYPHS.rejected))
    assert.ok(html.includes('report-marker--closed'))
  })

  it('refuses anything but a hex colour in the style attribute', () => {
    const html = markerHtml({ status: 'verified', category: { color: 'red;background:url(x)' } }, 'category')
    assert.ok(!html.includes('url('))
  })
})
