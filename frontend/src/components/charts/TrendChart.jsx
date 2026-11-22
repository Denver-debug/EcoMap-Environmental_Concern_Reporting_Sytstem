import { useEffect, useMemo, useRef, useState } from 'react'
import { formatNumber } from '../../lib/format'

/**
 * Validated with the dataviz palette checker against white (worst adjacent
 * CVD ΔE 8.7, normal-vision ΔE 15.1, all ≥ 3:1). Order is fixed per series.
 */
const REPORT_SERIES = [
  { key: 'submitted', label: 'Submitted', color: 'var(--color-chart-1)' },
  { key: 'verified', label: 'Verified', color: 'var(--color-chart-2)' },
  { key: 'resolved', label: 'Resolved', color: 'var(--color-chart-3)' },
]

const MARGIN = { top: 12, right: 16, bottom: 28, left: 36 }

function niceMax(value) {
  if (value <= 4) return 4
  const magnitude = 10 ** Math.floor(Math.log10(value))
  const step = [1, 2, 2.5, 5, 10].map((multiple) => multiple * magnitude).find((candidate) => value / candidate <= 4) ?? magnitude * 10
  return Math.ceil(value / step) * step
}

function useWidth(ref) {
  const [width, setWidth] = useState(0)

  useEffect(() => {
    const element = ref.current
    if (!element) return undefined
    const observer = new ResizeObserver(([entry]) => setWidth(Math.floor(entry.contentRect.width)))
    observer.observe(element)
    return () => observer.disconnect()
  }, [ref])

  return width
}

/**
 * Consecutive runs of months that have a value, so a month with no data
 * (null) breaks the line instead of dropping it to zero.
 */
function segments(data, key) {
  const runs = []
  let run = []
  data.forEach((row, index) => {
    if (row[key] === null || row[key] === undefined) {
      if (run.length) runs.push(run)
      run = []
    } else {
      run.push(index)
    }
  })
  if (run.length) runs.push(run)
  return runs
}

/**
 * Monthly series on one axis, by default submitted / verified / resolved
 * report counts. A crosshair snaps to the nearest month (pointer or arrow
 * keys) and the tooltip lists every series. A single series gets no legend:
 * the card title names it.
 */
export function TrendChart({
  data = [],
  series: SERIES = REPORT_SERIES,
  label = 'Monthly reports',
  formatValue = formatNumber,
  formatTick = formatNumber,
  emptyText = 'No reports in this period.',
  height: HEIGHT = 220,
}) {
  const container = useRef(null)
  const width = useWidth(container)
  const [active, setActive] = useState(null)
  const [showTable, setShowTable] = useState(false)

  const geometry = useMemo(() => {
    const innerWidth = Math.max(0, width - MARGIN.left - MARGIN.right)
    const innerHeight = HEIGHT - MARGIN.top - MARGIN.bottom
    const max = niceMax(Math.max(0, ...data.flatMap((row) => SERIES.map((series) => row[series.key] ?? 0))))
    const x = (index) => MARGIN.left + (data.length <= 1 ? innerWidth / 2 : (index / (data.length - 1)) * innerWidth)
    const y = (value) => MARGIN.top + innerHeight - (value / max) * innerHeight
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((fraction) => Math.round(max * fraction))
    const labelEvery = Math.max(1, Math.ceil(data.length / Math.max(1, Math.floor(innerWidth / 56))))

    return { innerWidth, innerHeight, max, x, y, ticks, labelEvery }
  }, [data, width, SERIES, HEIGHT])

  if (!data.length) return <p className="text-sm text-muted">{emptyText}</p>

  const { x, y, ticks, labelEvery } = geometry
  const activeRow = active === null ? null : data[active]

  function nearest(clientX) {
    const rect = container.current.getBoundingClientRect()
    const relative = clientX - rect.left - MARGIN.left
    const index = data.length <= 1 ? 0 : Math.round((relative / geometry.innerWidth) * (data.length - 1))
    return Math.min(data.length - 1, Math.max(0, index))
  }

  function onKeyDown(event) {
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
      event.preventDefault()
      const delta = event.key === 'ArrowRight' ? 1 : -1
      setActive((current) => Math.min(data.length - 1, Math.max(0, (current ?? (delta > 0 ? -1 : data.length)) + delta)))
    }
    if (event.key === 'Escape') setActive(null)
  }

  return (
    <div className="min-w-0">
      {SERIES.length > 1 && (
        <ul className="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-soft" aria-label="Legend">
          {SERIES.map((series) => (
            <li key={series.key} className="inline-flex items-center gap-1.5">
              <span aria-hidden="true" className="inline-block h-0.5 w-4 rounded-full" style={{ background: series.color }} />
              {series.label}
            </li>
          ))}
        </ul>
      )}

      <div
        ref={container}
        className="relative w-full outline-none"
        tabIndex={0}
        role="img"
        aria-label={`${label} from ${data[0].label} to ${data[data.length - 1].label}. Use the left and right arrow keys to read each month, or open the table view.`}
        onKeyDown={onKeyDown}
        onBlur={() => setActive(null)}
        onPointerMove={(event) => setActive(nearest(event.clientX))}
        onPointerLeave={() => setActive(null)}
      >
        {width > 0 && (
          <svg width={width} height={HEIGHT} className="block" aria-hidden="true">
            {ticks.map((tick) => (
              <g key={tick}>
                <line x1={MARGIN.left} x2={width - MARGIN.right} y1={y(tick)} y2={y(tick)} style={{ stroke: 'var(--color-chart-grid)' }} strokeWidth="1" />
                <text x={MARGIN.left - 8} y={y(tick)} dy="0.32em" textAnchor="end" className="fill-faint text-[11px] tabular-nums">
                  {formatTick(tick)}
                </text>
              </g>
            ))}

            {data.map((row, index) =>
              index % labelEvery === 0 || index === data.length - 1 ? (
                <text key={row.month} x={x(index)} y={HEIGHT - 8} textAnchor="middle" className="fill-muted text-[11px]">
                  {row.label.split(' ')[0]}
                </text>
              ) : null,
            )}

            {activeRow && <line x1={x(active)} x2={x(active)} y1={MARGIN.top} y2={HEIGHT - MARGIN.bottom} style={{ stroke: 'var(--color-faint)' }} strokeWidth="1" />}

            {SERIES.map((series) => {
              const focus = active ?? data.length - 1
              const focusValue = data[focus][series.key]

              return (
                <g key={series.key}>
                  {segments(data, series.key).map((run) =>
                    run.length > 1 ? (
                      <polyline
                        key={run[0]}
                        points={run.map((index) => `${x(index)},${y(data[index][series.key])}`).join(' ')}
                        fill="none"
                        style={{ stroke: series.color }}
                        strokeWidth="2"
                        strokeLinejoin="round"
                        strokeLinecap="round"
                      />
                    ) : (
                      <circle key={run[0]} cx={x(run[0])} cy={y(data[run[0]][series.key])} r="2.5" style={{ fill: series.color }} />
                    ),
                  )}
                  {focusValue !== null && focusValue !== undefined && (
                    <circle cx={x(focus)} cy={y(focusValue)} r="4" style={{ fill: series.color, stroke: 'var(--color-surface)' }} strokeWidth="2" />
                  )}
                </g>
              )
            })}
          </svg>
        )}

        {activeRow && (
          <div
            className="pointer-events-none absolute top-1 z-10 min-w-36 rounded-lg border border-line bg-surface px-3 py-2 text-xs shadow-[var(--shadow-raised)]"
            style={x(active) > width / 2 ? { right: width - x(active) + 10 } : { left: x(active) + 10 }}
          >
            <p className="mb-1 font-semibold text-ink">{activeRow.label}</p>
            {SERIES.map((series) => (
              <p key={series.key} className="flex items-center gap-2 py-0.5">
                <span aria-hidden="true" className="inline-block h-0.5 w-3 rounded-full" style={{ background: series.color }} />
                <span className="tabular font-semibold text-ink">{activeRow[series.key] === null ? '—' : formatValue(activeRow[series.key])}</span>
                <span className="text-muted">{series.label}</span>
              </p>
            ))}
          </div>
        )}
      </div>

      <button type="button" onClick={() => setShowTable((open) => !open)} className="mt-2 min-h-9 rounded-md px-2 text-xs font-semibold text-brand-700 hover:bg-brand-50" aria-expanded={showTable}>
        {showTable ? 'Hide table' : 'Show as table'}
      </button>

      {showTable && (
        <div className="mt-2 overflow-x-auto">
          <table className="w-full text-left text-sm">
            <caption className="sr-only">{label}</caption>
            <thead>
              <tr className="text-xs text-muted">
                <th scope="col" className="py-1.5 pr-3 font-semibold">
                  Month
                </th>
                {SERIES.map((series) => (
                  <th key={series.key} scope="col" className="py-1.5 pr-3 text-right font-semibold">
                    {series.label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.map((row) => (
                <tr key={row.month} className="border-t border-line">
                  <th scope="row" className="py-1.5 pr-3 font-medium text-ink-soft">
                    {row.label}
                  </th>
                  {SERIES.map((series) => (
                    <td key={series.key} className="tabular py-1.5 pr-3 text-right">
                      {row[series.key] === null ? '—' : formatValue(row[series.key])}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
