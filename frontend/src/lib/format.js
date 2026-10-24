const DEFAULT_TIMEZONE = 'Asia/Manila'
const LOCALE = 'en-PH'

function toDate(value) {
  if (!value) return null
  const date = value instanceof Date ? value : new Date(value)
  return Number.isNaN(date.getTime()) ? null : date
}

/** 14 Oct 2026 */
export function formatDate(value, timeZone = DEFAULT_TIMEZONE) {
  const date = toDate(value)
  return date
    ? new Intl.DateTimeFormat(LOCALE, { day: 'numeric', month: 'short', year: 'numeric', timeZone }).format(date)
    : '—'
}

/** 14 Oct · 8:42 AM */
export function formatDateTime(value, timeZone = DEFAULT_TIMEZONE, { withYear = false } = {}) {
  const date = toDate(value)
  if (!date) return '—'
  const day = new Intl.DateTimeFormat(LOCALE, {
    day: 'numeric',
    month: 'short',
    ...(withYear ? { year: 'numeric' } : {}),
    timeZone,
  }).format(date)
  const time = new Intl.DateTimeFormat(LOCALE, { hour: 'numeric', minute: '2-digit', timeZone }).format(date)
  return `${day} · ${time}`
}

/** "3 hours ago", "in 2 days" */
export function formatRelative(value) {
  const date = toDate(value)
  if (!date) return '—'
  const seconds = Math.round((date.getTime() - Date.now()) / 1000)
  const units = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
  ]
  const formatter = new Intl.RelativeTimeFormat(LOCALE, { numeric: 'auto' })
  for (const [unit, size] of units) {
    if (Math.abs(seconds) >= size) return formatter.format(Math.round(seconds / size), unit)
  }
  return 'just now'
}

export function formatNumber(value) {
  return new Intl.NumberFormat(LOCALE).format(Number(value ?? 0))
}

export function formatPercent(value, digits = 0) {
  if (value === null || value === undefined) return '—'
  return `${Number(value).toFixed(digits)}%`
}

/** Hours as "6 h" or "2.5 days". */
export function formatDuration(hours) {
  if (hours === null || hours === undefined) return '—'
  if (hours < 1) return `${Math.max(1, Math.round(hours * 60))} min`
  if (hours < 48) return `${Number(hours).toFixed(hours < 10 ? 1 : 0)} h`
  return `${(hours / 24).toFixed(1)} days`
}

export function greeting(timeZone = DEFAULT_TIMEZONE) {
  const hour = Number(new Intl.DateTimeFormat('en-US', { hour: 'numeric', hourCycle: 'h23', timeZone }).format(new Date()))
  if (hour < 12) return 'Good morning'
  if (hour < 18) return 'Good afternoon'
  return 'Good evening'
}

export function firstName(name = '') {
  return name.trim().split(/\s+/)[0] || 'there'
}

export function initials(name = '') {
  const parts = name.trim().split(/\s+/).filter(Boolean)
  return ((parts[0]?.[0] ?? '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() || '?'
}

/** ISO string → value for <input type="datetime-local"> in a timezone. */
export function toLocalInput(value, timeZone = DEFAULT_TIMEZONE) {
  const date = toDate(value)
  if (!date) return ''
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-CA', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hourCycle: 'h23',
      timeZone,
    })
      .formatToParts(date)
      .map((part) => [part.type, part.value]),
  )
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`
}

/** <input type="datetime-local"> value in a timezone → ISO string (UTC). */
export function fromLocalInput(value, timeZone = DEFAULT_TIMEZONE) {
  if (!value) return null
  const [datePart, timePart = '00:00'] = value.split('T')
  const [year, month, day] = datePart.split('-').map(Number)
  const [hour, minute] = timePart.split(':').map(Number)
  const guess = new Date(Date.UTC(year, month - 1, day, hour, minute))
  // Offset of the target timezone at that moment.
  const asZone = new Date(guess.toLocaleString('en-US', { timeZone }))
  const asUtc = new Date(guess.toLocaleString('en-US', { timeZone: 'UTC' }))
  const offset = asZone.getTime() - asUtc.getTime()
  return new Date(guess.getTime() - offset).toISOString()
}

/** YYYY-MM-DD for <input type="date"> */
export function toDateInput(value, timeZone = DEFAULT_TIMEZONE) {
  return toLocalInput(value, timeZone).slice(0, 10)
}

export function pluralize(count, singular, plural = `${singular}s`) {
  return `${formatNumber(count)} ${Number(count) === 1 ? singular : plural}`
}
