import { formatNumber, formatPercent } from '../../lib/format'
import { STATUS_GROUPS } from '../../lib/markers'

/**
 * Where reports sit in the workflow: one stacked bar split into the map's
 * status groups (same colours as the markers), then a row per group with its
 * count, share, and the individual statuses behind it. Each report is
 * counted once, so the segments add up to the total.
 */
export function StatusBreakdown({ items, label = 'Reports by status' }) {
  const counts = new Map((items ?? []).map((item) => [item.value, item]))
  const total = (items ?? []).reduce((sum, item) => sum + item.count, 0)

  if (!total) return <p className="text-sm text-muted">No reports yet.</p>

  const groups = STATUS_GROUPS.map((group) => {
    const parts = group.statuses.map((status) => counts.get(status)).filter((part) => part?.count > 0)
    return { ...group, parts, count: parts.reduce((sum, part) => sum + part.count, 0) }
  })

  return (
    <div>
      <div className="flex h-3 gap-0.5 overflow-hidden rounded-full bg-chart-grid/70" aria-hidden="true">
        {groups
          .filter((group) => group.count > 0)
          .map((group) => (
            <span
              key={group.id}
              className="h-full origin-left animate-grow-x first:rounded-l-full last:rounded-r-full"
              style={{
                width: `${(group.count / total) * 100}%`,
                background: group.color,
              }}
            />
          ))}
      </div>

      <ul aria-label={label} className="mt-3 space-y-1">
        {groups.map((group) => (
          <li key={group.id} className="flex items-start gap-2.5 rounded-lg px-1.5 py-1 text-sm">
            <span
              aria-hidden="true"
              className="mt-1.5 size-2.5 shrink-0 rounded-full"
              style={{
                background: group.color,
                opacity: group.count ? 1 : 0.35,
              }}
            />
            <span className="min-w-0 flex-1">
              <span className={group.count ? 'text-ink-soft' : 'text-faint'}>{group.label}</span>
              {group.parts.length > 1 && <span className="block truncate text-xs text-faint">{group.parts.map((part) => `${formatNumber(part.count)} ${part.label.toLowerCase()}`).join(' · ')}</span>}
            </span>
            <span className="tabular shrink-0 font-semibold text-ink">{formatNumber(group.count)}</span>
            <span className="tabular w-9 shrink-0 text-right text-xs leading-5 text-faint">{formatPercent((group.count / total) * 100)}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}
