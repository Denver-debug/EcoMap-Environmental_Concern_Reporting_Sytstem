import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowRight, Flame } from 'lucide-react'
import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { RiskGridLayer } from '../../components/map/RiskGridLayer'
import { RiskLevelPill } from '../../components/map/RiskHotspots'
import { RiskScale } from '../../components/map/RiskScale'
import { Skeleton } from '../../components/ui/feedback'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { useSettings } from '../../hooks/useSettings'
import { formatNumber } from '../../lib/format'
import { municipalitiesQuery, riskGridQuery } from '../../lib/queries'
import { cellFacts, cellPlace, describeCell, gridExtent, hotspots, topCells } from '../../lib/riskGrid'

/** Seconds on each stop of the tour: the overview, then each hotspot. */
const TOUR_INTERVAL_MS = 4500

/**
 * The municipality the landing map opens on: the platform's default office,
 * else the first that is not demonstration-only (the demo town sits
 * offshore on purpose), else the first.
 */
function startingMunicipality(list, defaultId) {
  return list.find((item) => item.id === defaultId) ?? list.find((item) => !item.is_demo) ?? list[0]
}

/**
 * The live environmental risk map in the landing hero: verified reports
 * from the last 12 months, aggregated into cells so no single report can be
 * located. It tours the worst areas on its own, like the illustration
 * beside it. Loaded only when a visitor opens the tab.
 */
export function HeroRiskMap() {
  const { map: mapSettings } = useSettings()
  const reducedMotion = useMediaQuery('(prefers-reduced-motion: reduce)')
  const municipalities = useQuery(municipalitiesQuery())
  const [chosen, setChosen] = useState('')
  const [step, setStep] = useState(0)
  const [paused, setPaused] = useState(false)

  const municipalityId = chosen || startingMunicipality(municipalities.data ?? [], mapSettings.default_municipality_id)?.id
  const risk = useQuery(riskGridQuery(`/municipalities/${municipalityId}/risk-grid`, undefined, { enabled: Boolean(municipalityId) }))

  const grid = risk.data?.data
  const meta = risk.data?.meta
  const place = meta?.municipality
  const tour = useMemo(() => topCells(grid, 4), [grid])
  const extent = useMemo(() => gridExtent(grid), [grid])
  const stops = tour.length + 1
  const current = step > 0 ? (tour[step - 1] ?? null) : null
  const reports = (grid?.cells ?? []).reduce((sum, cell) => sum + cell.count, 0)
  const hotspotCount = hotspots(grid, Infinity).length

  useEffect(() => {
    if (paused || reducedMotion || stops < 2) return undefined
    const timer = setInterval(() => setStep((value) => (value + 1) % stops), TOUR_INTERVAL_MS)
    return () => clearInterval(timer)
  }, [paused, reducedMotion, stops])

  const focus = useMemo(() => (current ? { i: current.i, j: current.j } : extent ? { bounds: extent } : null), [current, extent])

  function chooseMunicipality(event) {
    setChosen(event.target.value)
    setStep(0)
  }

  return (
    <div
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
      onFocus={() => setPaused(true)}
      onBlur={() => setPaused(false)}
    >
      <div className="relative aspect-[4/3] bg-map-bg">
        {risk.isError || municipalities.isError ? (
          <p className="absolute inset-0 flex items-center justify-center p-6 text-center text-sm text-muted">The live map could not be loaded right now.</p>
        ) : !grid ? (
          <Skeleton className="size-full rounded-none" />
        ) : (
          <>
            <MunicipalityMap
              key={place?.id}
              config={place?.center ? { center: place.center, default_zoom: place.default_zoom } : undefined}
              interactive={false}
              className="size-full rounded-none ring-0"
              label={place ? `${place.name} · last ${meta.period.months} months` : undefined}
            >
              <RiskGridLayer grid={grid} fit focus={focus} focusZoom={14} focusTooltip={false} />
            </MunicipalityMap>
            {grid.cells.length === 0 && (
              <p className="absolute inset-x-6 top-1/2 z-[500] -translate-y-1/2 rounded-xl bg-surface/95 p-3 text-center text-sm text-ink-soft shadow-sm">
                No verified reports in the last {meta.period.months} months.
              </p>
            )}
          </>
        )}
      </div>

      <div className="space-y-3 border-t border-line bg-surface p-4">
        <div className="flex items-start gap-3">
          <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sun-400 to-coral-500 text-white shadow-sm">
            <Flame aria-hidden="true" className="size-5" />
          </span>
          <div key={current ? `${current.i}:${current.j}` : 'overview'} aria-live="polite" className="min-w-0 flex-1 animate-slide-up">
            {current ? (
              <>
                <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                  <span className="font-semibold text-ink">{cellPlace(current)}</span>
                  <RiskLevelPill level={current.level} />
                </p>
                <p className="mt-0.5 truncate text-xs text-muted">
                  Area {step} of {tour.length} · {cellFacts(current)}
                </p>
              </>
            ) : (
              <>
                <p className="font-semibold text-ink">{place ? `${place.name} at a glance` : 'Environmental risk at a glance'}</p>
                <p className="mt-0.5 truncate text-xs text-muted">
                  {grid
                    ? `${formatNumber(reports)} verified ${reports === 1 ? 'report' : 'reports'} · ${formatNumber(hotspotCount)} ${hotspotCount === 1 ? 'hotspot' : 'hotspots'} · last ${meta.period.months} months`
                    : 'Loading verified reports…'}
                </p>
              </>
            )}
          </div>
        </div>

        {stops > 1 && (
          <div className="flex gap-1" role="group" aria-label="Tour of the map">
            {Array.from({ length: stops }, (_, index) => (
              <button
                key={index}
                type="button"
                onClick={() => setStep(index)}
                aria-pressed={index === step}
                aria-label={index === 0 ? 'Show the whole municipality' : `Show ${describeCell(tour[index - 1])}`}
                className="group flex h-6 flex-1 items-center"
              >
                <span className={clsx('h-1.5 w-full rounded-full transition-colors duration-500', index <= step ? 'bg-gradient-to-r from-sun-400 to-coral-500' : 'bg-line group-hover:bg-line-strong')} />
              </button>
            ))}
          </div>
        )}

        <RiskScale levels={grid?.levels} />

        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="text-xs text-muted">Where verified reports concentrate and remain open. Not a pollution measurement.</p>
          <div className="flex items-center gap-2">
            {municipalities.data?.length > 1 && (
              <select
                aria-label="Municipality"
                value={municipalityId ?? ''}
                onChange={chooseMunicipality}
                className="min-h-8 rounded-lg border border-line-strong bg-surface px-2 text-xs font-semibold text-ink"
              >
                {municipalities.data.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name}
                  </option>
                ))}
              </select>
            )}
            <Link to="/login" className="inline-flex items-center gap-1 text-xs font-semibold whitespace-nowrap text-brand-700 hover:underline">
              Sign in to explore
              <ArrowRight aria-hidden="true" className="size-3.5" />
            </Link>
          </div>
        </div>
      </div>
    </div>
  )
}
