/**
 * Geometry for the environmental risk grid returned by the API. Cell
 * (i, j) is centered on (i × lat_step, j × lng_step); "baseline" lists the
 * empty cells inside the municipality boundary as [i, firstJ, lastJ] rows.
 * Pure functions, so they run under `node --test`.
 */

export const RISK_LEVELS = ['low', 'moderate', 'high', 'severe']

/** [[south, west], [north, east]] of cell (i, j), as Leaflet expects. */
export function cellBounds(grid, i, j) {
  return [
    [(i - 0.5) * grid.lat_step, (j - 0.5) * grid.lng_step],
    [(i + 0.5) * grid.lat_step, (j + 0.5) * grid.lng_step],
  ]
}

/**
 * Every cell to draw: baseline cells first (as "low"), then scored cells
 * from lowest to highest score so the most serious draw on top. Baseline
 * cells that also have reports are drawn once, as scored cells.
 */
export function gridRectangles(grid) {
  if (!grid) return []

  const cells = grid.cells ?? []
  const scored = new Set(cells.map((cell) => `${cell.i}:${cell.j}`))
  const rectangles = []

  for (const [i, first, last] of grid.baseline ?? []) {
    for (let j = first; j <= last; j += 1) {
      if (!scored.has(`${i}:${j}`)) rectangles.push({ key: `${i}:${j}`, bounds: cellBounds(grid, i, j), level: 'low', cell: null })
    }
  }

  const ordered = [...cells].sort((a, b) => a.score - b.score)
  for (const cell of ordered) rectangles.push({ key: `${cell.i}:${cell.j}`, bounds: cellBounds(grid, cell.i, cell.j), level: cell.level, cell })

  return rectangles
}

/** Corners around every drawn cell, or null when there is nothing to draw. */
export function gridExtent(grid) {
  const rectangles = gridRectangles(grid)
  if (!rectangles.length) return null

  let [south, west, north, east] = [Infinity, Infinity, -Infinity, -Infinity]
  for (const { bounds } of rectangles) {
    south = Math.min(south, bounds[0][0])
    west = Math.min(west, bounds[0][1])
    north = Math.max(north, bounds[1][0])
    east = Math.max(east, bounds[1][1])
  }

  return [
    [south, west],
    [north, east],
  ]
}

const LEVEL_LABELS = { low: 'Low', moderate: 'Moderate', high: 'High', severe: 'Severe' }

export function levelLabel(level) {
  return LEVEL_LABELS[level] ?? 'Low'
}

/** One line for a cell's tooltip and the screen-reader summary. */
export function describeCell(cell) {
  const reports = `${cell.count} ${cell.count === 1 ? 'report' : 'reports'}`
  const open = cell.open === 0 ? 'all resolved' : `${cell.open} open`
  const parts = [`${levelLabel(cell.level)} concern`, `${reports}, ${open}`]

  if (cell.top_category) parts.push(`mostly ${cell.top_category}`)
  if (cell.barangay) parts.push(`Brgy. ${cell.barangay}`)

  return parts.join(' · ')
}

/** The highest-scoring cells, for summaries. */
export function topCells(grid, limit = 3) {
  return [...(grid?.cells ?? [])].sort((a, b) => b.score - a.score).slice(0, limit)
}

/** The highest-scoring cells at level high or severe: the ones worth flagging. */
export function hotspots(grid, limit = 3) {
  return topCells(grid, Infinity)
    .filter((cell) => cell.level === 'high' || cell.level === 'severe')
    .slice(0, limit)
}

/** Center of a cell as [lat, lng]. */
export function cellCenter(grid, cell) {
  return [cell.i * grid.lat_step, cell.j * grid.lng_step]
}

/** "Brgy. Maligaya" or a fallback when the reports named no barangay. */
export function cellPlace(cell) {
  return cell.barangay ? `Brgy. ${cell.barangay}` : 'Unnamed area'
}

/** "3 reports · 2 open · mostly Illegal Dumping" */
export function cellFacts(cell) {
  const parts = [`${cell.count} ${cell.count === 1 ? 'report' : 'reports'}`, cell.open === 0 ? 'all resolved' : `${cell.open} open`]
  if (cell.top_category) parts.push(`mostly ${cell.top_category}`)
  return parts.join(' · ')
}
