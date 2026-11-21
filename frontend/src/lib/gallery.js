/**
 * Display helpers for gallery posts and contest results.
 */

/** The picture a card shows: the after photo, any photo, or a video's still. */
export function coverMedia(post) {
  const media = post?.media ?? []
  return (
    media.find((item) => item.type === 'image' && item.role === 'after') ??
    media.find((item) => item.type === 'image' && item.role !== 'before') ??
    media.find((item) => item.thumbnail_url) ??
    null
  )
}

/** The before and after photos of a clean-up, when it has both. */
export function beforeAfterPair(post) {
  const media = post?.media ?? []
  const before = media.find((item) => item.type === 'image' && item.role === 'before')
  const after = media.find((item) => item.type === 'image' && item.role === 'after')
  return before && after ? { before, after } : null
}

export function ordinal(rank) {
  const remainder = rank % 100
  const suffix = remainder >= 11 && remainder <= 13 ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[rank % 10] ?? 'th')
  return `${rank}${suffix}`
}

/**
 * Gold, silver, bronze, then a plain medal. Medals keep their light-mode
 * colours in dark mode (palette-light), like other reward surfaces.
 */
export function medalTone(rank) {
  const tone =
    {
      1: 'from-sun-200 via-sun-400 to-sun-500 text-sun-900',
      2: 'from-water-50 via-water-100 to-water-300 text-water-700',
      3: 'from-sun-300 via-coral-400 to-coral-600 text-white',
    }[rank] ?? 'from-brand-100 to-brand-300 text-brand-900'
  return `palette-light bg-gradient-to-br ${tone}`
}

export const KIND_FILTERS = [
  { value: '', label: 'Everything' },
  { value: 'clean_up', label: 'Clean-ups' },
  { value: 'contest_entry', label: 'Contest entries' },
]

export const SORTS = [
  { value: 'latest', label: 'Newest' },
  { value: 'popular', label: 'Most cheered' },
]
