/**
 * Helpers for the GIS & analytics map: where each barangay sits, how its
 * report count is shaded, and comparisons with the previous period. Pure
 * functions, so they run under `node --test`.
 */

/**
 * Report-count shades, light to dark (ColorBrewer YlOrRd). The darkest is
 * the barangay with the most reports in the period; the count is always
 * written beside the colour, so colour is never the only cue.
 */
export const BARANGAY_SHADES = ['#ffffb2', '#fecc5c', '#fd8d3c', '#f03b20', '#bd0026']

/** Index into BARANGAY_SHADES for `count` out of `max`; -1 when there are no reports. */
export function shadeIndex(count, max) {
  if (!(count > 0) || !(max > 0)) return -1
  return Math.max(0, Math.min(BARANGAY_SHADES.length - 1, Math.ceil((count / max) * BARANGAY_SHADES.length) - 1))
}

export function shadeColor(count, max) {
  const index = shadeIndex(count, max)
  return index < 0 ? null : BARANGAY_SHADES[index]
}

function isCoordinate(value) {
  return Array.isArray(value) && value.length >= 2 && Number.isFinite(value[0]) && Number.isFinite(value[1])
}

/** [[south, west], [north, east]] around every position in a GeoJSON object, or null. */
export function geojsonBounds(geojson) {
  let south = Infinity
  let west = Infinity
  let north = -Infinity
  let east = -Infinity

  const visit = (value) => {
    if (!Array.isArray(value)) return
    if (isCoordinate(value)) {
      // GeoJSON positions are [longitude, latitude].
      const [lng, lat] = value
      south = Math.min(south, lat)
      north = Math.max(north, lat)
      west = Math.min(west, lng)
      east = Math.max(east, lng)
      return
    }
    value.forEach(visit)
  }

  const walk = (node) => {
    if (!node || typeof node !== 'object') return
    if (node.type === 'FeatureCollection') node.features?.forEach(walk)
    else if (node.type === 'Feature') walk(node.geometry)
    else if (node.type === 'GeometryCollection') node.geometries?.forEach(walk)
    else visit(node.coordinates)
  }

  walk(geojson)

  return Number.isFinite(south)
    ? [
        [south, west],
        [north, east],
      ]
    : null
}

/** Weighted mean position per barangay name, from items with { barangay, lat, lng }. */
function meanPositions(items, weightOf) {
  const sums = new Map()
  for (const item of items ?? []) {
    const weight = weightOf(item)
    if (!item.barangay || !Number.isFinite(item.lat) || !Number.isFinite(item.lng) || !(weight > 0)) continue
    const sum = sums.get(item.barangay) ?? { lat: 0, lng: 0, n: 0 }
    sum.lat += item.lat * weight
    sum.lng += item.lng * weight
    sum.n += weight
    sums.set(item.barangay, sum)
  }
  return new Map([...sums].map(([name, sum]) => [name, { lat: sum.lat / sum.n, lng: sum.lng / sum.n }]))
}

/**
 * Each mapped barangay with its counts for the period and where to draw
 * it: its boundary, else its configured centroid, else the average
 * position of its reports on the map (staff), else of its recurring
 * locations (`hotspots`, aggregates anyone with analytics access sees),
 * flagged as approximate. Barangays with no location at all are left out;
 * `unmapped` counts those that had reports.
 */
export function barangayPlaces(barangays, rows, markers = [], hotspots = []) {
  const counts = new Map((rows ?? []).filter((row) => row.id !== null && row.id !== undefined).map((row) => [Number(row.id), row]))
  const fromMarkers = meanPositions(markers, () => 1)
  const fromHotspots = meanPositions(hotspots, (spot) => spot.count)

  const places = []
  let unmapped = 0

  for (const barangay of barangays ?? []) {
    const row = counts.get(Number(barangay.id))
    const count = row?.count ?? 0
    const resolved = row?.resolved ?? 0
    const bounds = barangay.boundary ? geojsonBounds(barangay.boundary) : null
    const centroid = barangay.centroid && Number.isFinite(barangay.centroid.lat) && Number.isFinite(barangay.centroid.lng) ? barangay.centroid : null
    const point = centroid ?? fromMarkers.get(barangay.name) ?? fromHotspots.get(barangay.name) ?? null

    if (!bounds && !point) {
      if (count > 0) unmapped += 1
      continue
    }

    places.push({
      id: barangay.id,
      name: barangay.name,
      count,
      resolved,
      boundary: bounds ? barangay.boundary : null,
      bounds,
      point,
      approximate: !bounds && !centroid,
    })
  }

  return { places, unmapped, max: Math.max(0, ...places.map((place) => place.count)) }
}

/** Points that frame every place, for the map's "fit" button. */
export function placesExtent(places) {
  return (places ?? []).flatMap((place) => (place.bounds ? place.bounds : place.point ? [[place.point.lat, place.point.lng]] : []))
}

/** Whole days covered by an ISO period ({ from, to }), at least 1. */
export function periodDays(period) {
  const from = Date.parse(period?.from ?? '')
  const to = Date.parse(period?.to ?? '')
  if (!Number.isFinite(from) || !Number.isFinite(to) || to < from) return null
  return Math.max(1, Math.round((to - from) / 86_400_000))
}

/** Resolved share of accepted reports (rejected and duplicates left out), as a percentage, or null. */
/** What the analytics map can show; reports and risk scores need MENRO access. */
export const ANALYTICS_MAP_MODES = [
  { value: 'markers', staffOnly: true },
  { value: 'risk', staffOnly: true },
  { value: 'barangays', staffOnly: false },
]

/** The map modes a viewer may use, in toolbar order. */
export function availableModes(isStaff) {
  return ANALYTICS_MAP_MODES.filter((mode) => isStaff || !mode.staffOnly).map((mode) => mode.value)
}

export function resolutionRate(totals) {
  if (!totals) return null
  const accepted = totals.total - totals.rejected - totals.duplicate
  return accepted > 0 ? (totals.resolved / accepted) * 100 : null
}
