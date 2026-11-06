import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { cellBounds, cellCenter, cellFacts, cellPlace, describeCell, gridExtent, gridRectangles, hotspots, topCells } from './riskGrid.js'

const grid = {
  lat_step: 0.5,
  lng_step: 0.25,
  cells: [
    { i: 2, j: 4, score: 6.5, level: 'high', count: 3, open: 3, top_category: 'Illegal Dumping', barangay: 'Poblacion' },
    { i: 0, j: 0, score: 1, level: 'low', count: 1, open: 0, top_category: null, barangay: null },
  ],
  baseline: [
    [2, 3, 5],
    [3, 4, 4],
  ],
}

describe('cellBounds', () => {
  it('centers cell (i, j) on (i × lat_step, j × lng_step)', () => {
    assert.deepEqual(cellBounds(grid, 2, 4), [
      [0.75, 0.875],
      [1.25, 1.125],
    ])
  })
})

describe('gridRectangles', () => {
  it('draws baseline cells once, then scored cells from lowest to highest', () => {
    const rectangles = gridRectangles(grid)

    assert.deepEqual(
      rectangles.map((rectangle) => [rectangle.key, rectangle.level]),
      [
        ['2:3', 'low'],
        ['2:5', 'low'],
        ['3:4', 'low'],
        ['0:0', 'low'],
        ['2:4', 'high'],
      ],
    )
    assert.equal(rectangles.at(-1).cell.count, 3)
    assert.equal(rectangles[0].cell, null)
  })

  it('handles a missing grid', () => {
    assert.deepEqual(gridRectangles(undefined), [])
    assert.equal(gridExtent(undefined), null)
  })
})

describe('gridExtent', () => {
  it('spans every drawn cell', () => {
    assert.deepEqual(gridExtent(grid), [
      [-0.25, -0.125],
      [1.75, 1.375],
    ])
  })
})

describe('describeCell', () => {
  it('summarizes a cell in words', () => {
    assert.equal(describeCell(grid.cells[0]), 'High concern · 3 reports, 3 open · mostly Illegal Dumping · Brgy. Poblacion')
    assert.equal(describeCell(grid.cells[1]), 'Low concern · 1 report, all resolved')
  })

  it('names the place and the facts separately for lists and captions', () => {
    assert.equal(cellPlace(grid.cells[0]), 'Brgy. Poblacion')
    assert.equal(cellPlace(grid.cells[1]), 'Unnamed area')
    assert.equal(cellFacts(grid.cells[0]), '3 reports · 3 open · mostly Illegal Dumping')
  })

  it('flags only high and severe cells as hotspots, worst first', () => {
    assert.deepEqual(
      hotspots(grid).map((cell) => cell.score),
      [6.5],
    )
    assert.deepEqual(cellCenter(grid, grid.cells[0]), [1, 1])
  })

  it('lists the highest-scoring cells first', () => {
    assert.deepEqual(
      topCells(grid, 1).map((cell) => cell.score),
      [6.5],
    )
  })
})
