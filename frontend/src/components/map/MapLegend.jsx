import { MARKER_COLORS } from '../../lib/status'

const ITEMS = [
  { color: MARKER_COLORS.resolved, label: 'Verified / resolved' },
  { color: MARKER_COLORS.pending, label: 'Pending / active' },
  { color: MARKER_COLORS.water, label: 'Water / coastal' },
]

/**
 * Legend plus the honesty notes the reference design calls for: whether
 * boundaries are verified, that pins are approximate, and that EcoMap does
 * not track anyone in real time.
 */
export function MapLegend({ config, showClosed = false, approximate = true, demo = false }) {
  const boundaryNote = !config?.has_boundary && !config?.boundary
    ? 'No municipal boundary configured'
    : config?.boundary_verified
      ? 'Verified boundary'
      : 'Illustrative boundaries'

  const notes = [demo && 'Demonstration data', boundaryNote, approximate && 'Approximate pins', 'No live GPS tracking'].filter(Boolean)

  return (
    <div className="space-y-1.5 pt-2.5">
      <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs font-medium">
        {ITEMS.map((item) => (
          <li key={item.label} className="inline-flex items-center gap-1.5 text-ink-soft">
            <span aria-hidden="true" className="size-2.5 rounded-full" style={{ background: item.color }} />
            {item.label}
          </li>
        ))}
        {showClosed && (
          <li className="inline-flex items-center gap-1.5 text-ink-soft">
            <span aria-hidden="true" className="size-2.5 rounded-full" style={{ background: MARKER_COLORS.closed }} />
            Rejected / duplicate
          </li>
        )}
      </ul>
      <p className="text-[11px] leading-4 text-muted">{notes.join(' · ')}.</p>
    </div>
  )
}
