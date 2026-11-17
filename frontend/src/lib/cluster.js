/**
 * Screen-grid marker clustering. Markers are projected to pixels at the
 * current zoom and bucketed into square cells; each busy cell becomes one
 * cluster at the centroid of its members. Pure functions, so they run under
 * `node --test`.
 */

/** Below this many markers, or at street level, every marker is shown. */
export const CLUSTER_MIN_MARKERS = 30
export const CLUSTER_MAX_ZOOM = 17

export function shouldCluster(count, zoom, { minMarkers = CLUSTER_MIN_MARKERS, maxZoom = CLUSTER_MAX_ZOOM } = {}) {
  return count >= minMarkers && zoom < maxZoom
}

function summarize(members) {
  let lat = 0
  let lng = 0
  let south = Infinity
  let west = Infinity
  let north = -Infinity
  let east = -Infinity

  for (const member of members) {
    lat += member.lat
    lng += member.lng
    south = Math.min(south, member.lat)
    north = Math.max(north, member.lat)
    west = Math.min(west, member.lng)
    east = Math.max(east, member.lng)
  }

  const sameSpot = south === north && west === east

  return {
    // Reports at exactly one point cannot be separated by zooming in.
    type: sameSpot ? 'stack' : 'cluster',
    lat: lat / members.length,
    lng: lng / members.length,
    count: members.length,
    members,
    bounds: { south, west, north, east },
  }
}

/**
 * Group markers sharing exactly the same position (public maps round
 * coordinates, so neighbours can coincide). Others pass through singly.
 */
export function groupIdentical(markers) {
  const spots = new Map()

  for (const marker of markers) {
    const key = `${marker.lat},${marker.lng}`
    const spot = spots.get(key)
    if (spot) spot.push(marker)
    else spots.set(key, [marker])
  }

  return [...spots.values()].map((members) => (members.length === 1 ? { type: 'single', marker: members[0] } : summarize(members)))
}

/**
 * @param markers  objects with numeric lat and lng
 * @param project  (marker) => { x, y } in screen pixels at the current zoom
 */
export function clusterByGrid(markers, { project, cellSize = 64 }) {
  const cells = new Map()

  for (const marker of markers) {
    const point = project(marker)
    const key = `${Math.floor(point.x / cellSize)}:${Math.floor(point.y / cellSize)}`
    const cell = cells.get(key)
    if (cell) cell.push(marker)
    else cells.set(key, [marker])
  }

  return [...cells.values()].map((members) => (members.length === 1 ? { type: 'single', marker: members[0] } : summarize(members)))
}
