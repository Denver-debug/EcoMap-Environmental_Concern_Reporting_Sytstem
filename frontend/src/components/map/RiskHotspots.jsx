import clsx from 'clsx'
import { Crosshair } from 'lucide-react'
import { RISK_COLORS } from '../../lib/mapColors'
import { cellFacts, cellPlace, levelLabel, topCells } from '../../lib/riskGrid'

/** Level as a coloured dot plus its name, so colour is never the only cue. */
export function RiskLevelPill({ level, className }) {
  return (
    <span className={clsx('inline-flex items-center gap-1.5 rounded-full bg-canvas px-2 py-0.5 text-[11px] font-semibold text-ink-soft ring-1 ring-line', className)}>
      <span aria-hidden="true" className="size-2 rounded-full" style={{ background: RISK_COLORS[level] ?? RISK_COLORS.low }} />
      {levelLabel(level)}
    </span>
  )
}

/**
 * The areas with the highest risk scores, each with a button that flies
 * the map to it. `tiles` lays them side by side on wider screens, for cards
 * where a stacked list would make the map card too tall.
 */
export function RiskHotspots({ grid, onShow, limit = 5, tiles = false, className }) {
  const cells = topCells(grid, limit)

  if (!cells.length) return null

  return (
    <section aria-labelledby="risk-hotspots" className={clsx('pt-3', className)}>
      <h3 id="risk-hotspots" className="text-xs font-semibold tracking-wide text-faint uppercase">
        Top areas
      </h3>
      <ol className={clsx('mt-1.5', tiles ? 'grid gap-2 sm:grid-cols-3' : 'divide-y divide-line')}>
        {cells.map((cell, index) => (
          <li key={`${cell.i}:${cell.j}`} className={clsx('flex items-center gap-3', tiles ? 'rounded-xl bg-canvas-raised px-2.5 py-2 ring-1 ring-line' : 'py-2')}>
            <span className="w-4 shrink-0 text-center text-xs font-bold text-faint tabular-nums">{index + 1}</span>
            <div className="min-w-0 flex-1">
              <p className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-sm font-semibold text-ink">
                <span className="truncate">{cellPlace(cell)}</span>
                <RiskLevelPill level={cell.level} />
              </p>
              <p className="truncate text-xs text-muted">{cellFacts(cell)}</p>
            </div>
            <button
              type="button"
              onClick={() => onShow({ i: cell.i, j: cell.j, at: Date.now() })}
              className="inline-flex min-h-8 shrink-0 items-center gap-1 rounded-lg px-2 text-xs font-semibold text-brand-700 hover:bg-brand-50"
              aria-label={`Show ${cellPlace(cell)} on the map`}
            >
              <Crosshair aria-hidden="true" className="size-3.5" />
              Show
            </button>
          </li>
        ))}
      </ol>
    </section>
  )
}
