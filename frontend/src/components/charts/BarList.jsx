import { useMemo } from 'react'
import { usePagedList } from '../../hooks/usePagedList'
import { formatNumber, formatPercent } from '../../lib/format'
import { Pagination } from '../ui/navigation'

/**
 * Horizontal bars for one series (counts by category, status, barangay).
 * One hue on a soft track, the value at the end and, with `showShare`, its
 * share of the total. Labels and values are always visible, so the list
 * doubles as its own table view. `hideEmpty` folds zero rows into one line
 * underneath so they do not take a row each. Long series page `perPage`
 * bars at a time; the scale spans every page so bars stay comparable.
 */
export function BarList({ items, label, emptyText = 'No data for this period.', max: maxOverride, valueSuffix = '', perPage = 10, showShare = false, hideEmpty = false }) {
  const [shown, empty] = useMemo(() => {
    const all = items ?? []
    return hideEmpty ? [all.filter((item) => item.count > 0), all.filter((item) => item.count <= 0)] : [all, []]
  }, [items, hideEmpty])
  const paged = usePagedList(shown, perPage)
  if (!shown.length) return <p className="text-sm text-muted">{emptyText}</p>

  const max = maxOverride ?? Math.max(1, ...shown.map((item) => item.count))
  const total = shown.reduce((sum, item) => sum + item.count, 0)

  return (
    <div>
      <ul aria-label={label} className="space-y-1">
        {paged.items.map((item) => {
          const width = item.count > 0 ? Math.max(3, (item.count / max) * 100) : 0
          const share = showShare && total > 0 ? formatPercent((item.count / total) * 100) : null

          return (
            <li
              key={item.key ?? item.label}
              className="grid grid-cols-[minmax(0,42%)_minmax(0,1fr)] items-center gap-3 rounded-lg px-1.5 py-1 text-sm transition-colors hover:bg-brand-50/70"
              title={`${item.label}: ${formatNumber(item.count)}${valueSuffix}${share ? ` (${share})` : ''}`}
            >
              <span className="truncate text-ink-soft">{item.label}</span>
              <span className="flex min-w-0 items-center gap-2.5">
                <span className="h-2 min-w-0 flex-1 overflow-hidden rounded-full bg-chart-grid/70" aria-hidden="true">
                  <span className="block h-full origin-left animate-grow-x rounded-full bg-primary" style={{ width: `${width}%` }} />
                </span>
                <span className="tabular min-w-8 shrink-0 text-right font-semibold text-ink">
                  {formatNumber(item.count)}
                  {valueSuffix}
                  {share && <span className="ml-1.5 inline-block w-9 text-xs font-medium text-faint">{share}</span>}
                </span>
              </span>
            </li>
          )
        })}
      </ul>
      <Pagination meta={paged.meta} onPageChange={paged.setPage} />
      {empty.length > 0 && (
        <p className="mt-2 px-1.5 text-xs text-faint">
          <span className="font-semibold">None:</span> {empty.map((item) => item.label).join(', ')}
        </p>
      )}
    </div>
  )
}
