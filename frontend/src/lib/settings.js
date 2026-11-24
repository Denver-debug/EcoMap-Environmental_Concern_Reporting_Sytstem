/**
 * Platform settings as the browser sees them. The API's /settings response
 * is authoritative; these defaults mirror the server's so pages render
 * sensibly before it arrives (or if it cannot be reached).
 */

const SNAPSHOT_KEY = 'ecomap.settings'

const OSM_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'

export const DEFAULT_SETTINGS = {
  branding: {
    name: 'EcoMap',
    short_name: 'EcoMap',
    tagline: 'Report. Respond. Restore.',
    description: 'Report, track, and respond to environmental concerns with your MENRO office.',
    browser_title: null,
    organization: null,
    footer_text: null,
    contact_email: null,
    contact_phone: null,
    welcome_message: null,
    assets: { primary_logo: null, secondary_logo: null, login_logo: null, sidebar_logo: null, favicon: null },
  },
  theme: {},
  appearance: { default_mode: 'system' },
  map: {
    default_center: { lat: 12.88, lng: 121.77 },
    default_zoom: 9,
    default_layer: 'street',
    layers: [{ id: 'street', label: 'Street', url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', attribution: OSM_ATTRIBUTION, max_native_zoom: 19 }],
    enable_3d: false,
    three_d: null,
    geocoding_available: false,
    default_municipality_id: null,
  },
  navigation: { routing_enabled: true, routing_available: false, live_enabled: true, default_profile: 'driving' },
  reports: { require_photo: false, max_photos: 5, max_photo_mb: 5, min_description_length: 15 },
  features: { challenges: true, gamification: true, events: true, gallery: true, pets: true, public_risk_map: true },
  auth: { google: false, password: { min_length: 12, max_length: 64 }, captcha: null },
  announcement: { enabled: false, message: null, tone: 'info' },
  pagination: { per_page: 15 },
}

function isObject(value) {
  return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/** Deep-merge server values over defaults; arrays and scalars replace. */
export function mergeSettings(base, override) {
  if (!isObject(override)) return base
  const merged = { ...base }
  Object.entries(override).forEach(([key, value]) => {
    merged[key] = isObject(value) && isObject(base?.[key]) ? mergeSettings(base[key], value) : value
  })
  return merged
}

/** The last settings this browser saw, so branding paints immediately. */
export function readSnapshot() {
  try {
    const raw = window.localStorage.getItem(SNAPSHOT_KEY)
    const parsed = raw ? JSON.parse(raw) : null
    return isObject(parsed?.settings) ? parsed : null
  } catch {
    return null
  }
}

/** Persist the settings plus anything the boot script in index.html needs. */
export function writeSnapshot(settings, extra = {}) {
  try {
    const previous = readSnapshot() ?? {}
    window.localStorage.setItem(SNAPSHOT_KEY, JSON.stringify({ ...previous, ...extra, settings }))
  } catch {
    // Storage can be full or blocked; the snapshot is only an optimization.
  }
}

export function updateSnapshot(extra) {
  const snapshot = readSnapshot()
  if (snapshot) writeSnapshot(snapshot.settings, extra)
}
