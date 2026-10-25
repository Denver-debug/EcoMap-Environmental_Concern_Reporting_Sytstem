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
