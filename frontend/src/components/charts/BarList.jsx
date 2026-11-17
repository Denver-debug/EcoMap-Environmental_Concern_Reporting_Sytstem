import { usePagedList } from '../../hooks/usePagedList'
import { formatNumber } from '../../lib/format'
import { Pagination } from '../ui/navigation'

/**
 * Horizontal bars for one series (counts by category, status, barangay).
 * One hue, 10px bars with a rounded data end, the value at the tip, and
 * text in text tokens. Labels and values are always visible, so the list
 * doubles as its own table view. Long series page `perPage` bars at a time;
 * the scale spans every page so bars stay comparable between pages.
 */
export function BarList({ items, label, emptyText = 'No data for this period.', max: maxOverride, valueSuffix = '', perPage = 10 }) {
  const paged = usePagedList(items, perPage)
  if (!items?.length) return <p className="text-sm text-muted">{emptyText}</p>

  const max = maxOverride ?? Math.max(1, ...items.map((item) => item.count))

  return (
    <div>
      <ul aria-label={label} className="space-y-2">
        {paged.items.map((item) => {
          const width = item.count > 0 ? Math.max(2, (item.count / max) * 100) : 0

          return (
            <li
              key={item.key ?? item.label}
              className="grid grid-cols-[minmax(0,45%)_minmax(0,1fr)] items-center gap-3 rounded-md px-1 py-0.5 text-sm transition-colors hover:bg-brand-50/70"
              title={`${item.label}: ${formatNumber(item.count)}${valueSuffix}`}
            >
              <span className="truncate text-ink-soft">{item.label}</span>
              <span className="flex min-w-0 items-center gap-2">
                <span className="h-2.5 min-w-0 flex-1" aria-hidden="true">
                  <span className="block h-full origin-left animate-grow-x rounded-r-[4px] bg-primary" style={{ width: `${width}%` }} />
                </span>
                <span className="tabular w-10 shrink-0 text-right font-semibold text-ink">
                  {formatNumber(item.count)}
                  {valueSuffix}
                </span>
              </span>
            </li>
          )
        })}
      </ul>
      <Pagination meta={paged.meta} onPageChange={paged.setPage} />
    </div>
  )
}
