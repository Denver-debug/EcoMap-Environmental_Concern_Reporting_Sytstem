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
  published: 'success',
  cancelled: 'danger',
  // Gallery posts
  pending: 'attention',
  approved: 'success',
  removed: 'neutral',
  // Reward redemptions
  claimed: 'success',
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
  success: 'bg-success-100 text-success-800 ring-success-200',
  attention: 'bg-attention-50 text-attention-700 ring-attention-100',
  water: 'bg-water-50 text-water-700 ring-water-100',
  danger: 'bg-danger-50 text-danger-700 ring-danger-100',
  dark: 'bg-nav text-white ring-nav-raised',
  sun: 'bg-sun-50 text-sun-800 ring-sun-200',
}

/**
 * Colours for the landing page's illustrative map. Real map markers use
 * lib/markers.js (status glyphs, status or category colours).
 */
export const MARKER_COLORS = {
  resolved: '#05825a',
  pending: '#e0950b',
  water: '#1f8ad6',
  closed: '#8a9690',
}

export const CHALLENGE_TYPES = [
  { value: 'verified_reporting', label: 'Verified Reporting Challenge' },
  { value: 'community_participation', label: 'Community Participation Challenge' },
  { value: 'barangay_eco', label: 'Barangay Eco Challenge' },
  { value: 'time_bound_mission', label: 'Time-Bound Mission' },
  { value: 'photo_contest', label: 'Photo Contest' },
  { value: 'custom', label: 'Custom Challenge' },
]

export const CHALLENGE_METRICS = [
  { value: 'verified_reports', label: 'Verified reports' },
  { value: 'verified_reports_with_evidence', label: 'Verified reports with photo evidence' },
  { value: 'resolved_reports', label: 'Reports resolved by MENRO' },
  { value: 'distinct_categories', label: 'Different concern categories verified' },
  { value: 'approved_cleanups', label: 'Clean-up posts approved by MENRO' },
  { value: 'events_attended', label: 'Eco events attended' },
  { value: 'contest_entries', label: 'Approved contest entries' },
]

/** Metrics fed by reports; category filters apply only to these. */
export const REPORT_METRICS = ['verified_reports', 'verified_reports_with_evidence', 'resolved_reports', 'distinct_categories']

export const SCORING_METHODS = [
  { value: 'goal_completion', label: 'Reward everyone who reaches the target' },
  { value: 'ranked_individual', label: 'Reward the top participants at the end' },
  { value: 'ranked_barangay', label: 'Reward contributors from the leading barangay' },
  { value: 'judged', label: 'MENRO picks the winning entries when the contest ends' },
]

export const CONTEST_ENTRANTS = [
  { value: 'individual', label: 'Residents enter individually' },
  { value: 'barangay', label: 'Barangays enter through their barangay accounts' },
]

export const EVENT_TYPES = [
  { value: 'clean_up', label: 'Clean-up drive' },
  { value: 'coastal_clean_up', label: 'Coastal clean-up' },
  { value: 'tree_planting', label: 'Tree planting' },
  { value: 'mangrove_planting', label: 'Mangrove planting' },
  { value: 'seminar', label: 'Environmental seminar' },
  { value: 'other', label: 'Community activity' },
]

export const CHALLENGE_DEFAULTS = {
  verified_reporting: { metric: 'verified_reports', scoring_method: 'goal_completion' },
  community_participation: { metric: 'verified_reports_with_evidence', scoring_method: 'goal_completion' },
  barangay_eco: { metric: 'verified_reports', scoring_method: 'ranked_barangay' },
  time_bound_mission: { metric: 'verified_reports', scoring_method: 'goal_completion' },
  photo_contest: { metric: 'contest_entries', scoring_method: 'judged' },
  custom: { metric: 'distinct_categories', scoring_method: 'goal_completion' },
}

export const ROLE_LABELS = {
  system_admin: 'System Administrator',
  district_admin: 'District Administrator',
  menro_admin: 'MENRO Administrator',
  menro_staff: 'MENRO Staff',
  barangay_official: 'Barangay Official',
  community: 'Community User',
}

/** Where a role assignment applies. */
export function roleScope(role) {
  if (role.office?.name) return role.office.name
  if (role.barangay?.name) return `Brgy. ${role.barangay.name}`
  if (role.slug === 'system_admin') return 'All municipalities'
  if (role.slug === 'district_admin') return 'District scope'
  return 'Personal'
}
