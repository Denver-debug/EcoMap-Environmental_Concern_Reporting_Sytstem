/**
 * Eco event helpers shared by the resident and staff screens. A ticket QR
 * code carries "ecomap:ticket:<CODE>"; staff can also type the code, with
 * or without the dash.
 */

const DEFAULT_TIMEZONE = 'Asia/Manila'
const LOCALE = 'en-PH'
const TICKET_PREFIX = 'ecomap:ticket:'

function normalizeTicket(value) {
  return String(value ?? '')
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, '')
}

/** K7QM4D2P → K7QM-4D2P, easier to read aloud and type. */
export function formatTicket(code) {
  const clean = normalizeTicket(code)
  return clean.length === 8 ? `${clean.slice(0, 4)}-${clean.slice(4)}` : clean
}

/** Text encoded in the resident's QR code. */
export function ticketPayload(code) {
  return `${TICKET_PREFIX}${normalizeTicket(code)}`
}

/**
 * The ticket code inside scanned or typed text, or null when the text is
 * not an EcoMap ticket (another app's QR code, a URL).
 */
export function parseTicket(text) {
  const raw = String(text ?? '').trim()
  let value = raw

  if (raw.toLowerCase().startsWith(TICKET_PREFIX)) value = raw.slice(TICKET_PREFIX.length)
  else if (raw.includes(':')) return null

  const code = normalizeTicket(value)
  return /^[A-Z0-9]{6,16}$/.test(code) ? code : null
}

/** Shown when an event is not cancelled; the phase comes from the server. */
export const PHASES = {
  upcoming: { label: 'Upcoming', tone: 'water' },
  ongoing: { label: 'Happening now', tone: 'success' },
  ended: { label: 'Ended', tone: 'neutral' },
}

/** Calendar tile parts in the municipality's time zone: { month: 'Nov', day: '15', weekday: 'Sat' }. */
export function dateParts(value, timeZone = DEFAULT_TIMEZONE) {
  const date = new Date(value)
  const part = (options) => new Intl.DateTimeFormat(LOCALE, { ...options, timeZone }).format(date)
  return { month: part({ month: 'short' }), day: part({ day: 'numeric' }), weekday: part({ weekday: 'short' }) }
}

/**
 * "Sat, Nov 15 · 6:00 AM – 9:00 AM" for a same-day event, otherwise both ends
 * with their dates.
 */
export function eventSchedule(startsAt, endsAt, timeZone = DEFAULT_TIMEZONE) {
  const start = new Date(startsAt)
  const end = new Date(endsAt)
  const day = (date) => new Intl.DateTimeFormat(LOCALE, { weekday: 'short', day: 'numeric', month: 'short', timeZone }).format(date)
  const time = (date) => new Intl.DateTimeFormat(LOCALE, { hour: 'numeric', minute: '2-digit', timeZone }).format(date)

  if (day(start) === day(end)) {
    return `${day(start)} · ${time(start)} – ${time(end)}`
  }

  return `${day(start)} · ${time(start)} – ${day(end)} · ${time(end)}`
}

/** OpenStreetMap link for the event pin, for directions in any map app. */
export function mapLink(location) {
  if (!location) return null
  return `https://www.openstreetmap.org/?mlat=${location.lat}&mlon=${location.lng}#map=17/${location.lat}/${location.lng}`
}
