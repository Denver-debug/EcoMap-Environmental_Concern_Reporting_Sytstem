import clsx from 'clsx'
import { Flame, Landmark, ListTree, MapPin, Repeat, TriangleAlert, X } from 'lucide-react'
import { useMemo } from 'react'
import { RiskScale } from '../../components/map/RiskScale'
import { BARANGAY_SHADES } from '../../lib/analyticsMap'
import { formatNumber } from '../../lib/format'
import { categoryColor, STATUS_GLYPHS, STATUS_GROUPS, statusGroup } from '../../lib/markers'
import { MAP_COLORS } from '../../lib/mapColors'

const MODE_LOOKS = {
  markers: { label: 'Reports', icon: MapPin },
  risk: { label: 'Risk heatmap', icon: Flame },
  barangays: { label: 'Barangays', icon: Landmark },
}

const FLOATING = 'pointer-events-auto bg-surface/95 shadow-[var(--shadow-card)] ring-1 ring-line-strong backdrop-blur-sm'

/** A row of mutually exclusive choices, styled as one floating pill. */
function Segmented({ label, value, onChange, options }) {
  return (
    <div role="radiogroup" aria-label={label} className={clsx(FLOATING, 'inline-flex rounded-full p-0.5 text-xs font-semibold')}>
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          role="radio"
          aria-checked={value === option.value}
          onClick={() => onChange(option.value)}
          className={clsx(
            'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 whitespace-nowrap transition-colors',
            value === option.value ? 'bg-primary text-on-primary shadow-sm' : 'text-ink-soft hover:bg-brand-50 hover:text-ink',
          )}
        >
          {option.icon && <option.icon aria-hidden="true" className="size-3.5" />}
          {/* Phones show unselected choices as icons only; the name stays for screen readers. */}
          <span className={clsx(option.icon && value !== option.value && 'max-sm:sr-only')}>{option.label}</span>
        </button>
      ))}
    </div>
  )
}

function Chip({ icon: Icon, label, shortLabel, pressed, expanded, onClick, count }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={expanded === undefined ? pressed : undefined}
      aria-expanded={expanded}
      className={clsx(
        FLOATING,
        'inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-xs font-semibold whitespace-nowrap transition-colors',
        pressed || expanded ? 'text-brand-700 ring-brand-300' : 'text-ink-soft hover:text-ink',
      )}
    >
      <Icon aria-hidden="true" className="size-3.5" />
      {shortLabel ? (
        <>
          <span className="max-sm:hidden">{label}</span>
          <span className="sm:hidden">{shortLabel}</span>
        </>
      ) : (
        label
      )}
      {count !== undefined && <span className="tabular rounded-full bg-canvas px-1.5 text-[11px] text-muted">{formatNumber(count)}</span>}
    </button>
  )
}

/**
 * Map tools floating along the top of the map: what the map shows, how it
 * is drawn, the recurring-location rings, and the legend.
 */
export function MapToolbar({
  modes,
  mode,
  onModeChange,
  colorBy,
  onColorByChange,
  riskStyle,
  onRiskStyleChange,
  showHotspots,
  onShowHotspotsChange,
  hotspotCount,
  legendOpen,
  onLegendToggle,
  notice,
}) {
  return (
    <div className="flex flex-wrap items-start gap-1.5" role="toolbar" aria-label="Map layers">
      {modes.length > 1 && <Segmented label="Map shows" value={mode} onChange={onModeChange} options={modes.map((value) => ({ value, ...MODE_LOOKS[value] }))} />}
      {mode === 'markers' && (
        <Segmented
          label="Colour reports by"
          value={colorBy}
          onChange={onColorByChange}
          options={[
            { value: 'status', label: 'Status' },
            { value: 'category', label: 'Category' },
          ]}
        />
      )}
      {mode === 'risk' && (
        <Segmented
          label="Risk map style"
          value={riskStyle}
          onChange={onRiskStyleChange}
          options={[
            { value: 'heat', label: 'Heat' },
            { value: 'grid', label: 'Grid' },
          ]}
        />
      )}
      <Chip icon={Repeat} label="Recurring locations" shortLabel="Recurring" pressed={showHotspots} onClick={() => onShowHotspotsChange(!showHotspots)} count={hotspotCount} />
      <Chip icon={ListTree} label="Legend" expanded={legendOpen} onClick={onLegendToggle} />
      {notice && (
        <p role="status" className={clsx(FLOATING, 'inline-flex min-h-9 max-w-full items-center gap-1.5 rounded-full px-3 text-xs font-medium text-attention-700')}>
          <TriangleAlert aria-hidden="true" className="size-3.5 shrink-0" />
          <span className="min-w-0">{notice}</span>
        </p>
      )}
    </div>
  )
}

function Swatch({ color, glyph, ring = false }) {
  return (
    <span
      aria-hidden="true"
      className={clsx('inline-flex size-4 shrink-0 items-center justify-center rounded-full text-white', ring ? 'border-[1.5px] border-dashed' : 'ring-1 ring-surface')}
      style={ring ? { borderColor: color, background: `${color}1f` } : { background: color }}
    >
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
 * What the colours mean for the layer shown, and the honesty notes: how
 * boundaries were drawn, whether the list was cut short, and that colour
 * shows reported concerns, not measurements. In report mode each status
 * group switches on and off.
 */
export function MapKey({ mode, colorBy, markers, hiddenGroups, onToggleGroup, showClosed, risk, riskStyle, places, showHotspots, config, demo, truncated, onClose }) {
  const counts = useMemo(() => {
    const result = new Map()
    for (const marker of markers ?? []) {
      const id = statusGroup(marker.status).id
      result.set(id, (result.get(id) ?? 0) + 1)
    }
    return result
  }, [markers])

  const categories = useMemo(() => {
    const seen = new Map()
    for (const marker of markers ?? []) {
      if (marker.category && !seen.has(marker.category.id)) seen.set(marker.category.id, marker.category)
    }
    return [...seen.values()].sort((a, b) => a.name.localeCompare(b.name))
  }, [markers])

  const boundaryNote = !config?.has_boundary && !config?.boundary ? 'No municipal boundary configured' : config?.boundary_verified ? 'Verified boundary' : 'Illustrative boundaries'
  const notes = [demo && 'Demonstration data', boundaryNote, "Nobody's live location is shown"].filter(Boolean)
  const titles = { markers: 'Reports', risk: 'Risk heatmap', barangays: 'Reports by barangay' }

  return (
    <section aria-label="Map legend" className={clsx(FLOATING, 'w-[min(20rem,100%)] rounded-2xl p-3 text-xs')}>
      <div className="mb-2 flex items-center justify-between gap-2">
        <h2 className="text-xs font-bold tracking-wide text-faint uppercase">{titles[mode]}</h2>
        <button type="button" onClick={onClose} className="-m-1 inline-flex size-7 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-ink" aria-label="Hide legend">
          <X aria-hidden="true" className="size-4" />
        </button>
      </div>

      {mode === 'markers' && colorBy === 'status' && (
        <ul className="space-y-0.5">
          {STATUS_GROUPS.filter((group) => showClosed || group.id !== 'closed').map((group) => {
            const shown = !hiddenGroups.has(group.id)
            return (
              <li key={group.id}>
                <button
                  type="button"
                  aria-pressed={shown}
                  onClick={() => onToggleGroup(group.id)}
                  title={shown ? `Hide ${group.label.toLowerCase()} reports` : `Show ${group.label.toLowerCase()} reports`}
                  className={clsx('flex min-h-8 w-full items-center gap-2 rounded-lg px-1.5 text-left font-medium hover:bg-canvas', shown ? 'text-ink-soft' : 'text-faint line-through')}
                >
                  <span className={clsx(!shown && 'opacity-40')}>
                    <Swatch color={group.color} glyph={GROUP_GLYPHS[group.id]} />
                  </span>
                  <span className="min-w-0 flex-1 truncate">{group.label}</span>
                  <span className="tabular text-faint">{formatNumber(counts.get(group.id) ?? 0)}</span>
                </button>
              </li>
            )
          })}
        </ul>
      )}
      {mode === 'markers' && colorBy === 'status' && <p className="mt-1 text-[11px] leading-4 text-muted">Select a status to hide or show it.</p>}

      {mode === 'markers' && colorBy === 'category' && (
        <>
          <ul className="flex flex-wrap gap-x-3 gap-y-1.5 font-medium">
            {categories.length ? (
              categories.map((category) => (
                <li key={category.id} className="inline-flex items-center gap-1.5 text-ink-soft">
                  <Swatch color={categoryColor(category)} />
                  {category.name}
                </li>
              ))
            ) : (
              <li className="text-muted">No reports on the map.</li>
            )}
          </ul>
          <p className="mt-1 text-[11px] leading-4 text-muted">Each marker's symbol still shows its status.</p>
        </>
      )}

      {mode === 'risk' && (
        <>
          <RiskScale levels={risk?.data?.levels} variant={riskStyle} />
          <p className="mt-1.5 text-[11px] leading-4 text-muted">
            Areas of about {risk?.data?.cell_size_m ?? 250} m scored by reports, more while unresolved. Pulsing rings mark the worst areas. Not measured pollution.
          </p>
        </>
      )}

      {mode === 'barangays' && (
        <>
          <div aria-hidden="true" className="flex h-2.5 overflow-hidden rounded-full ring-1 ring-black/10">
            {BARANGAY_SHADES.map((color) => (
              <span key={color} className="flex-1" style={{ background: color }} />
            ))}
          </div>
          <div className="mt-1 flex justify-between text-[11px] font-semibold text-ink-soft">
            <span>Fewer reports</span>
            <span>{places.max > 0 ? `${formatNumber(places.max)} (most)` : 'More'}</span>
          </div>
          <p className="mt-1.5 text-[11px] leading-4 text-muted">
            {places.count === 0
              ? 'No barangay can be placed yet: none has a boundary, a configured centre, or located reports in this period. Their figures are under Places in the panel.'
              : 'Shaded outlines are barangay boundaries. Circles are barangays without one, sized by reports and placed at their centre or, failing that, the average position of their reports.'}
            {places.count > 0 && places.unmapped > 0 && ` ${formatNumber(places.unmapped)} other ${places.unmapped === 1 ? 'barangay' : 'barangays'} with reports cannot be placed; see Places in the panel.`}
          </p>
        </>
      )}

      {showHotspots && (
        <p className="mt-2 flex items-center gap-2 border-t border-line pt-2 font-medium text-ink-soft">
          <Swatch color={MAP_COLORS.hotspot} ring />
          Recurring location: 2+ verified reports within about 500 m
        </p>
      )}

      {truncated > 0 && mode === 'markers' && <p className="mt-2 text-[11px] leading-4 text-attention-700">Showing the {formatNumber(truncated)} most recent matching reports. Narrow the period or filters to see the rest.</p>}
      <p className="mt-2 text-[11px] leading-4 text-muted">{notes.join(' · ')}.</p>
    </section>
  )
}
