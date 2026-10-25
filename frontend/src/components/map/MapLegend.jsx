import clsx from 'clsx'
import { useMemo } from 'react'
import { categoryColor, STATUS_GLYPHS, STATUS_GROUPS } from '../../lib/markers'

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
 * Legend plus the honesty notes the reference design calls for: whether
 * boundaries are verified, whether pins are approximate, and that nobody's
 * live location is shown on the map.
 */
export function MapLegend({ config, showClosed = false, approximate = true, demo = false, colorBy = 'status', onColorByChange, markers }) {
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

  return (
    <div className="space-y-2 pt-2.5">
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
