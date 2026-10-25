/**
 * Visual language for report and challenge states. Status is always shown
 * as text as well as colour.
 */

export const CONCERN_STATUSES = [
  { value: 'submitted', label: 'Submitted' },
  { value: 'under_verification', label: 'Under Verification' },
  { value: 'verified', label: 'Verified' },
  { value: 'assigned', label: 'Assigned' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'resolved', label: 'Resolved' },
  { value: 'rejected', label: 'Rejected' },
  { value: 'duplicate', label: 'Duplicate' },
]

export const PUBLIC_STATUSES = ['verified', 'assigned', 'in_progress', 'resolved']

const STATUS_TONES = {
  submitted: 'neutral',
  under_verification: 'attention',
  verified: 'brand',
  assigned: 'water',
  in_progress: 'attention',
  resolved: 'success',
  rejected: 'danger',
  duplicate: 'neutral',
  draft: 'neutral',
  scheduled: 'water',
  active: 'success',
  paused: 'attention',
  completed: 'brand',
  archived: 'neutral',
}

export function statusTone(value) {
  return STATUS_TONES[value] ?? 'neutral'
}

export function statusLabel(value) {
  return CONCERN_STATUSES.find((status) => status.value === value)?.label ?? value
}

/** Tone classes shared by badges, pills and chart bars. */
export const TONE_CLASSES = {
  neutral: 'bg-canvas-raised text-ink-soft ring-line-strong',
  brand: 'bg-brand-50 text-brand-800 ring-brand-200',
  success: 'bg-brand-100 text-brand-800 ring-brand-200',
  attention: 'bg-attention-50 text-attention-700 ring-attention-100',
  water: 'bg-water-50 text-water-700 ring-water-100',
  danger: 'bg-danger-50 text-danger-700 ring-danger-100',
  dark: 'bg-forest-900 text-white ring-forest-800',
  sun: 'bg-sun-50 text-sun-800 ring-sun-200',
}

/**
 * Map marker colours following the reference legend:
 * verified/resolved (green), pending/active (amber), water/coastal (blue).
 */
export const MARKER_COLORS = {
  resolved: '#05825a',
  pending: '#e0950b',
  water: '#1f8ad6',
  closed: '#8a9690',
}

const WATER_CATEGORIES = ['water-pollution', 'coastal-pollution']

export function markerColor(marker) {
  const status = marker.status?.value
  if (status === 'rejected' || status === 'duplicate') return MARKER_COLORS.closed
  if (WATER_CATEGORIES.includes(marker.category?.slug)) return MARKER_COLORS.water
  if (status === 'verified' || status === 'resolved') return MARKER_COLORS.resolved
  return MARKER_COLORS.pending
}

export const CHALLENGE_TYPES = [
  { value: 'verified_reporting', label: 'Verified Reporting Challenge' },
  { value: 'community_participation', label: 'Community Participation Challenge' },
  { value: 'barangay_eco', label: 'Barangay Eco Challenge' },
  { value: 'time_bound_mission', label: 'Time-Bound Mission' },
  { value: 'custom', label: 'Custom Challenge' },
]

export const CHALLENGE_METRICS = [
  { value: 'verified_reports', label: 'Verified reports' },
  { value: 'verified_reports_with_evidence', label: 'Verified reports with photo evidence' },
  { value: 'resolved_reports', label: 'Reports resolved by MENRO' },
  { value: 'distinct_categories', label: 'Different concern categories verified' },
]

export const SCORING_METHODS = [
  { value: 'goal_completion', label: 'Reward everyone who reaches the target' },
  { value: 'ranked_individual', label: 'Reward the top participants at the end' },
  { value: 'ranked_barangay', label: 'Reward contributors from the leading barangay' },
]

export const CHALLENGE_DEFAULTS = {
  verified_reporting: { metric: 'verified_reports', scoring_method: 'goal_completion' },
  community_participation: { metric: 'verified_reports_with_evidence', scoring_method: 'goal_completion' },
  barangay_eco: { metric: 'verified_reports', scoring_method: 'ranked_barangay' },
  time_bound_mission: { metric: 'verified_reports', scoring_method: 'goal_completion' },
  custom: { metric: 'distinct_categories', scoring_method: 'goal_completion' },
}

export const ROLE_LABELS = {
  system_admin: 'System Administrator',
  district_admin: 'District Administrator',
  menro_admin: 'MENRO Administrator',
  menro_staff: 'MENRO Staff',
  community: 'Community User',
}

/** Where a role assignment applies. */
export function roleScope(role) {
  if (role.office?.name) return role.office.name
  if (role.slug === 'system_admin') return 'All municipalities'
  if (role.slug === 'district_admin') return 'District scope'
  return 'Personal'
}
