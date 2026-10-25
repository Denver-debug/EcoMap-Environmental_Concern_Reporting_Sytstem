import { statusLabel } from './status.js'

/**
 * Report marker appearance. Status is shown by a glyph as well as colour,
 * so markers stay distinguishable without colour vision. Every fill keeps a
 * white glyph at 3:1 contrast or better.
 */

export const STATUS_GROUPS = [
  { id: 'awaiting', label: 'Awaiting verification', color: '#b97606', statuses: ['submitted', 'under_verification'] },
  { id: 'active', label: 'Verified / in response', color: '#1570b3', statuses: ['verified', 'assigned', 'in_progress'] },
  { id: 'resolved', label: 'Resolved', color: '#05825a', statuses: ['resolved'] },
  { id: 'closed', label: 'Rejected / duplicate', color: '#6b7a73', statuses: ['rejected', 'duplicate'] },
]

/** Lucide-style 24×24 stroke paths, one per status. */
export const STATUS_GLYPHS = {
  submitted: '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l2.5 2"/>',
  under_verification: '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5"/>',
  verified: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
  assigned: '<circle cx="12" cy="8" r="3.5"/><path d="M5.5 20c.9-3.6 3.5-5.5 6.5-5.5s5.6 1.9 6.5 5.5"/>',
  in_progress: '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.1-3.1a6 6 0 0 1-7.9 7.9l-6.2 6.2a2.1 2.1 0 0 1-3-3l6.2-6.2a6 6 0 0 1 7.9-7.9z"/>',
  resolved: '<circle cx="12" cy="12" r="8"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
  rejected: '<path d="M7 7l10 10M17 7 7 17"/>',
  duplicate: '<rect x="8.5" y="8.5" width="11" height="11" rx="2"/><path d="M5 15.5V6.5a1.5 1.5 0 0 1 1.5-1.5h9"/>',
}

/** Distinct, white-glyph-safe colours for categories without one. */
const CATEGORY_FALLBACKS = ['#8a5a14', '#7c4dbd', '#c2410c', '#1570b3', '#0b7f78', '#4b5d55', '#9d2316', '#3f6212']
const HEX = /^#[0-9a-f]{6}$/i

export function statusGroup(status) {
  const value = typeof status === 'string' ? status : status?.value
  return STATUS_GROUPS.find((group) => group.statuses.includes(value)) ?? STATUS_GROUPS[0]
}

export function categoryColor(category) {
  if (HEX.test(category?.color ?? '')) return category.color
  const key = category?.slug ?? category?.name ?? ''
  let hash = 0
  for (const character of key) hash = (hash * 31 + character.charCodeAt(0)) >>> 0
  return CATEGORY_FALLBACKS[hash % CATEGORY_FALLBACKS.length]
}

export function markerFill(marker, colorBy = 'status') {
  return colorBy === 'category' ? categoryColor(marker.category) : statusGroup(marker.status).color
}

/** Inner HTML for a report marker icon. Only fixed strings and validated hex reach it. */
export function markerHtml(marker, colorBy = 'status') {
  const value = marker.status?.value ?? marker.status
  const glyph = STATUS_GLYPHS[value] ?? STATUS_GLYPHS.submitted
  const fill = markerFill(marker, colorBy)
  const classes = ['report-marker', marker.is_mine && 'report-marker--mine', statusGroup(value).id === 'closed' && 'report-marker--closed']
    .filter(Boolean)
    .join(' ')

  return `<span class="${classes}" style="--marker-fill:${HEX.test(fill) ? fill : '#6b7a73'}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${glyph}</svg></span>`
}

/** Hover text and accessible name: reference, category, status. */
export function markerTitle(marker) {
  const status = marker.status?.label ?? statusLabel(marker.status?.value ?? marker.status)
  return [marker.reference, marker.category?.name, status].filter(Boolean).join(' · ')
}

export function markerKey(marker, colorBy = 'status') {
  return `${marker.status?.value ?? marker.status}|${markerFill(marker, colorBy)}|${marker.is_mine ? 1 : 0}`
}
