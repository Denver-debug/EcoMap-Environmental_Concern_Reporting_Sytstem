import clsx from 'clsx'
import { ChevronRight } from 'lucide-react'
import { useMemo } from 'react'
import { categoryColor, STATUS_GLYPHS, STATUS_GROUPS } from '../../lib/markers'
import { MapModeToggle } from './MapModeToggle'
import { RiskScale, RiskStyleToggle } from './RiskScale'

/** A legend swatch drawn like the marker itself: colour plus glyph. */
function Swatch({ color, glyph }) {
  return (
    <span aria-hidden="true" className="inline-flex size-4 shrink-0 items-center justify-center rounded-full text-white ring-1 ring-surface" style={{ background: color }}>
      {glyph && (
        <svg viewBox="0 0 24 24" className="size-2.5" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" dangerouslySetInnerHTML={{ __html: glyph }} />
      )}
    </span>
  )
}

const GROUP_GLYPHS = {
  awaiting: STATUS_GLYPHS.submitted,
  active: STATUS_GLYPHS.in_progress,
  resolved: STATUS_GLYPHS.resolved,
  closed: STATUS_GLYPHS.rejected,
}

/**
 * The risk layer's key: the colour scale, how a score is made, and what the
 * map can and cannot show. Scores show where reports concentrate and stay
 * open; they are not pollution measurements.
 */
function RiskKey({ risk, variant, collapseNotes }) {
  const weights = risk?.data?.weights
  const meta = risk?.meta

  const scoring = weights
    ? `Each report adds ${weights.report}, plus ${weights.unresolved} while unresolved${weights.high_priority > 0 ? `, plus ${weights.high_priority} if high priority` : ''}`
    : null
  const notes = [
    risk?.data?.cell_size_m && `Cells about ${risk.data.cell_size_m} m across`,
    meta && !meta.has_boundary && 'No municipal boundary configured, so only areas with reports are shaded',
    meta?.baseline_skipped && 'Boundary too detailed to shade every cell',
    meta?.contains_demo_data && 'Demonstration data',
  ].filter(Boolean)

  const body = (
    <>
      {scoring && <p className="text-[11px] leading-4 text-muted">{scoring}. Pulsing rings mark the worst areas. Higher scores mean more reported concerns that are still open, not measured pollution.</p>}
      {notes.length > 0 && <p className="mt-1 text-[11px] leading-4 text-muted">{notes.join(' · ')}.</p>}
    </>
  )

  return (
    <>
      <RiskScale levels={risk?.data?.levels} variant={variant} className="max-w-md" />
      {collapseNotes && (scoring || notes.length > 0) ? (
        <details className="group/risk text-[11px] leading-4 text-muted">
          <summary className="inline-flex min-h-7 cursor-pointer items-center gap-1 rounded-md font-semibold text-brand-700 hover:text-brand-800">
            <ChevronRight aria-hidden="true" className="size-3.5 transition-transform group-open/risk:rotate-90" />
            How the risk score works
          </summary>
          {body}
        </details>
      ) : (
        body
      )}
    </>
  )
}

/**
 * Legend plus the honesty notes the reference design calls for: whether
 * boundaries are verified, whether pins are approximate, and that nobody's
 * live location is shown on the map. With `onModeChange`, it also switches
 * between markers and the risk heatmap and explains whichever is shown;
 * `onRiskVariantChange` adds the heat or grid style switch, and
 * `collapseNotes` folds the risk scoring notes behind a disclosure.
 */
export function MapLegend({
  config,
  showClosed = false,
  approximate = true,
  demo = false,
  colorBy = 'status',
  onColorByChange,
  markers,
  mode = 'markers',
  onModeChange,
  risk,
  riskVariant = 'heat',
  onRiskVariantChange,
  collapseNotes = false,
}) {
  const boundaryNote = !config?.has_boundary && !config?.boundary
    ? 'No municipal boundary configured'
    : config?.boundary_verified
      ? 'Verified boundary'
      : 'Illustrative boundaries'

  const notes = [demo && 'Demonstration data', boundaryNote, approximate && 'Approximate pins', "Nobody's live location is shown"].filter(Boolean)

  const categories = useMemo(() => {
    const seen = new Map()
    for (const marker of markers ?? []) {
      if (marker.category && !seen.has(marker.category.id)) seen.set(marker.category.id, marker.category)
    }
    return [...seen.values()].sort((a, b) => a.name.localeCompare(b.name))
  }, [markers])

  const groups = STATUS_GROUPS.filter((group) => showClosed || group.id !== 'closed')

  if (mode === 'risk') {
    return (
      <div className="space-y-2 pt-2.5">
        <div className="flex flex-wrap gap-2">
          {onModeChange && <MapModeToggle value={mode} onChange={onModeChange} />}
          {onRiskVariantChange && <RiskStyleToggle value={riskVariant} onChange={onRiskVariantChange} />}
        </div>
        <RiskKey risk={risk} variant={riskVariant} collapseNotes={collapseNotes} />
      </div>
    )
  }

  return (
    <div className="space-y-2 pt-2.5">
      {(onModeChange || onColorByChange) && (
        <div className="flex flex-wrap gap-2">
          {onModeChange && <MapModeToggle value={mode} onChange={onModeChange} />}
          {onColorByChange && (
            <div role="radiogroup" aria-label="Colour markers by" className="inline-flex rounded-lg bg-canvas p-0.5 text-xs font-semibold ring-1 ring-line">
              {[
                ['status', 'Status'],
                ['category', 'Category'],
              ].map(([value, label]) => (
                <button
                  key={value}
                  type="button"
                  role="radio"
                  aria-checked={colorBy === value}
                  onClick={() => onColorByChange(value)}
                  className={clsx('min-h-8 rounded-md px-3', colorBy === value ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink')}
                >
                  {label}
                </button>
              ))}
            </div>
          )}
        </div>
      )}

      <ul className="flex flex-wrap gap-x-4 gap-y-1.5 text-xs font-medium">
        {colorBy === 'category'
          ? categories.map((category) => (
              <li key={category.id} className="inline-flex items-center gap-1.5 text-ink-soft">
                <Swatch color={categoryColor(category)} />
                {category.name}
              </li>
            ))
          : groups.map((group) => (
              <li key={group.id} className="inline-flex items-center gap-1.5 text-ink-soft">
                <Swatch color={group.color} glyph={GROUP_GLYPHS[group.id]} />
                {group.label}
              </li>
            ))}
      </ul>
      {colorBy === 'category' && <p className="text-[11px] leading-4 text-muted">Each marker's symbol still shows its status.</p>}
      <p className="text-[11px] leading-4 text-muted">{notes.join(' · ')}.</p>
    </div>
  )
}
