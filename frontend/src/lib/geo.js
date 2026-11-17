/**
 * Plain geographic helpers: no React, no Leaflet, so they run under
 * `node --test` as well as in the browser.
 */

const EARTH_RADIUS_M = 6_371_008.8
const toRadians = (degrees) => (degrees * Math.PI) / 180

export function isValidCoordinate(lat, lng) {
  return (
    typeof lat === 'number' && typeof lng === 'number' && Number.isFinite(lat) && Number.isFinite(lng) &&
    lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180
  )
}

/** Coordinates from API values, which arrive as strings ("12.9731000"). */
export function toPoint(lat, lng) {
  const point = { lat: Number(lat), lng: Number(lng) }
  return lat === null || lat === undefined || lat === '' || lng === null || lng === undefined || lng === '' || !isValidCoordinate(point.lat, point.lng)
    ? null
    : point
}

/** Great-circle distance in metres. */
export function haversineMeters(a, b) {
  const dLat = toRadians(b.lat - a.lat)
  const dLng = toRadians(b.lng - a.lng)
  const h = Math.sin(dLat / 2) ** 2 + Math.cos(toRadians(a.lat)) * Math.cos(toRadians(b.lat)) * Math.sin(dLng / 2) ** 2
  return 2 * EARTH_RADIUS_M * Math.asin(Math.min(1, Math.sqrt(h)))
}

export function roundCoordinate(value, decimals = 5) {
  const factor = 10 ** decimals
  return Math.round(Number(value) * factor) / factor
}

export function formatCoordinates(point, decimals = 5) {
  if (!point) return ''
  const lat = `${Math.abs(point.lat).toFixed(decimals)}° ${point.lat >= 0 ? 'N' : 'S'}`
  const lng = `${Math.abs(point.lng).toFixed(decimals)}° ${point.lng >= 0 ? 'E' : 'W'}`
  return `${lat}, ${lng}`
}

export function formatDistance(meters) {
  if (meters === null || meters === undefined || !Number.isFinite(meters)) return '—'
  if (meters < 950) return `${Math.max(10, Math.round(meters / 10) * 10)} m`
  return `${(meters / 1000).toFixed(meters < 9_950 ? 1 : 0)} km`
}

export function formatDuration(seconds) {
  if (seconds === null || seconds === undefined || !Number.isFinite(seconds)) return '—'
  const minutes = Math.max(1, Math.round(seconds / 60))
  if (minutes < 60) return `${minutes} min`
  const hours = Math.floor(minutes / 60)
  const rest = minutes % 60
  return rest ? `${hours} h ${rest} min` : `${hours} h`
}

/** "±12 m" for a GPS accuracy radius. */
export function formatAccuracy(meters) {
  if (meters === null || meters === undefined || !Number.isFinite(Number(meters))) return null
  const value = Number(meters)
  return value >= 1000 ? `±${(value / 1000).toFixed(1)} km` : `±${Math.round(value)} m`
}

/** Distance from the origin (0, 0) to the segment a–b, in the same units. */
function originToSegment(a, b) {
  const dx = b.x - a.x
  const dy = b.y - a.y
  const lengthSquared = dx * dx + dy * dy
  const t = lengthSquared === 0 ? 0 : Math.max(0, Math.min(1, -(a.x * dx + a.y * dy) / lengthSquared))
  return Math.hypot(a.x + t * dx, a.y + t * dy)
}

/**
 * Shortest distance in metres from a point to a route line given as GeoJSON
 * [lng, lat] pairs. Uses a local flat projection around the point, accurate
 * to well under 1% over the few kilometres that matter here.
 */
export function distanceToLineMeters(point, coordinates) {
  if (!coordinates?.length) return Infinity

  const cosLat = Math.cos(toRadians(point.lat))
  const project = ([lng, lat]) => ({
    x: toRadians(lng - point.lng) * cosLat * EARTH_RADIUS_M,
    y: toRadians(lat - point.lat) * EARTH_RADIUS_M,
  })

  let previous = project(coordinates[0])
  if (coordinates.length === 1) return Math.hypot(previous.x, previous.y)

  let best = Infinity
  for (let index = 1; index < coordinates.length; index += 1) {
    const current = project(coordinates[index])
    best = Math.min(best, originToSegment(previous, current))
    previous = current
  }
  return best
}

/**
 * When live navigation asks for a new route. GPS jitters, so one stray fix
 * never triggers a request: the officer must be clearly off the route for
 * consecutive fixes, the fix must be reasonably accurate, and requests are
 * spaced out to respect the routing service.
 */
export const REROUTE_RULES = {
  minOffRouteMeters: 50,
  maxOffRouteMeters: 150,
  accuracyFactor: 2,
  maxAccuracyMeters: 150,
  consecutiveFixes: 2,
  minIntervalMs: 15_000,
}

export const ARRIVAL_METERS = 30

export function offRouteThreshold(accuracy, rules = REROUTE_RULES) {
  return Math.min(rules.maxOffRouteMeters, Math.max(rules.minOffRouteMeters, rules.accuracyFactor * (accuracy ?? 0)))
}

/**
 * Judge one GPS fix against the current route.
 * @returns {{ reroute: boolean, offRoute: boolean, offRouteCount: number, distance: number|null, reason: string }}
 */
export function evaluateFix({ fix, coordinates, offRouteCount = 0, lastRequestAt = 0, now, online = true, rules = REROUTE_RULES }) {
  if (!coordinates?.length) return { reroute: false, offRoute: false, offRouteCount: 0, distance: null, reason: 'no-route' }
  if (fix.accuracy > rules.maxAccuracyMeters) return { reroute: false, offRoute: false, offRouteCount, distance: null, reason: 'inaccurate' }

  const distance = distanceToLineMeters(fix, coordinates)
  const offRoute = distance > offRouteThreshold(fix.accuracy, rules)
  const count = offRoute ? offRouteCount + 1 : 0

  if (!offRoute) return { reroute: false, offRoute, offRouteCount: count, distance, reason: 'on-route' }
  if (count < rules.consecutiveFixes) return { reroute: false, offRoute, offRouteCount: count, distance, reason: 'confirming' }
  if (!online) return { reroute: false, offRoute, offRouteCount: count, distance, reason: 'offline' }
  if (now - lastRequestAt < rules.minIntervalMs) return { reroute: false, offRoute, offRouteCount: count, distance, reason: 'throttled' }
  return { reroute: true, offRoute, offRouteCount: count, distance, reason: 'off-route' }
}

/** Close enough to call it arrived, allowing for modest GPS error. */
export function hasArrived(fix, destination) {
  return haversineMeters(fix, destination) <= Math.max(ARRIVAL_METERS, Math.min(fix.accuracy ?? 0, 50))
}
