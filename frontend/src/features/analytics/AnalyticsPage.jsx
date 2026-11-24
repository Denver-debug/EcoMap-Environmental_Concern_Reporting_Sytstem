import { keepPreviousData, useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { Navigation } from 'lucide-react'
import { useCallback, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { RiskGridLayer } from '../../components/map/RiskGridLayer'
import { StatusBadge } from '../../components/ui/Badge'
import { EmptyState } from '../../components/ui/feedback'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useRiskStyle } from '../../hooks/useMapMode'
import { useMediaQuery } from '../../hooks/useMediaQuery'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useStoredChoice } from '../../hooks/useStoredChoice'
import { ANALYTICS_MAP_MODES, availableModes, barangayPlaces, placesExtent } from '../../lib/analyticsMap'
import { api, apiUrl } from '../../lib/api'
import { formatDate, toDateInput } from '../../lib/format'
import { statusGroup } from '../../lib/markers'
import { barangaysQuery, categoriesQuery, mapConfigQuery, riskGridQuery } from '../../lib/queries'
import { gridExtent } from '../../lib/riskGrid'
import { MapKey, MapToolbar } from './AnalyticsMapControls'
import { BarangayLayer, MapFocus, RecurringLocations } from './AnalyticsMapLayers'
import { AnalyticsPanel } from './AnalyticsPanel'
import { AnalyticsPrintReport } from './AnalyticsPrintReport'

const EMPTY = []
const MODE_VALUES = ANALYTICS_MAP_MODES.map((mode) => mode.value)
const WIDE = '(min-width: 768px)'

function rangeFor(days, timeZone) {
  const to = toDateInput(new Date(), timeZone)
  const from = toDateInput(new Date(Date.now() - (Number(days) - 1) * 86400000), timeZone)
  return { from, to }
}

function layerNotice(query, what) {
  if (!query.isError) return null
  return query.error?.status === 403 ? `${what} are not available for this municipality.` : `${what} could not be loaded.`
}

export function AnalyticsPage() {
  useDocumentTitle('GIS & analytics')
  const { municipality } = useStaffMunicipality()

  if (!municipality) {
    return (
      <div className="px-4 py-5 sm:px-6">
        <EmptyState title="No municipality available" description="Your account has no analytics scope yet." />
      </div>
    )
  }

  // A fresh workspace per municipality: barangay filters and map focus do not carry over.
  return <AnalyticsWorkspace key={municipality.id} municipality={municipality} />
}

/**
 * GIS & analytics as one full-size map with the analytics floating over
 * it. Figures, filters, and lists drive the map (selecting a barangay or a
 * recurring location flies to it); the map's layers show reports, the risk
 * heatmap, or barangays shaded by their reports.
 */
function AnalyticsWorkspace({ municipality }) {
  const { can, user } = useAuth()
  const isStaff = can('access_menro')
  const canManage = can('manage_office')
  const timeZone = municipality.timezone
  const isWide = useMediaQuery(WIDE)

  const [period, setPeriod] = useState('180')
  const [range, setRange] = useState(() => rangeFor(180, timeZone))
  const [filters, setFilters] = useState({ category_id: '', barangay_id: '' })

  const modes = availableModes(isStaff)
  const [storedMode, setMode] = useStoredChoice('ecomap.mapMode.analytics', MODE_VALUES, 'markers')
  const mode = modes.includes(storedMode) ? storedMode : modes[0]
  const [colorBy, setColorBy] = useState('status')
  const [riskStyle, setRiskStyle] = useRiskStyle()
  const [riskFocus, setRiskFocus] = useState(null)
  const [showHotspots, setShowHotspots] = useState(true)
  const [hiddenGroups, setHiddenGroups] = useState(() => new Set())
  const [legendOpen, setLegendOpen] = useState(() => window.matchMedia?.(WIDE).matches ?? true)
  const [focus, setFocus] = useState(null)

  const [panelOpen, setPanelOpen] = useState(true)
  const [expanded, setExpanded] = useState(false)
  const [tab, setTab] = useState('overview')
  const panelRef = useRef(null)

  const query = useMemo(
    () => ({
      municipality_id: municipality.id,
      from: range.from || undefined,
      to: range.to || undefined,
      category_id: filters.category_id || undefined,
      barangay_id: filters.barangay_id || undefined,
    }),
    [municipality.id, range, filters],
  )

  const analytics = useQuery({
    queryKey: ['analytics', query],
    queryFn: ({ signal }) => api.get('/menro/analytics', query, { signal }).then((response) => response.data),
    placeholderData: keepPreviousData,
  })
  const config = useQuery(mapConfigQuery(municipality.id))
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(municipality.id))
  const markers = useQuery({
    queryKey: ['menro', 'map', municipality.id, query],
    queryFn: ({ signal }) => api.get('/menro/map', query, { signal }),
    enabled: isStaff && mode !== 'risk',
    placeholderData: keepPreviousData,
  })
  const risk = useQuery(riskGridQuery('/menro/map/risk-grid', query, { enabled: isStaff && mode === 'risk' }))

  const data = analytics.data
  const markerList = (isStaff && markers.data?.data) || EMPTY
  const visibleMarkers = useMemo(
    () => (hiddenGroups.size ? markerList.filter((marker) => !hiddenGroups.has(statusGroup(marker.status).id)) : markerList),
    [markerList, hiddenGroups],
  )
  const places = useMemo(() => barangayPlaces(config.data?.barangays, data?.by_barangay, markerList, data?.hotspots), [config.data, data, markerList])
  const barangayExtent = useMemo(() => placesExtent(places.places), [places])
  const riskExtent = useMemo(() => gridExtent(risk.data?.data) ?? EMPTY, [risk.data])

  // The part of the map the panel covers, so "fly to" targets land beside or above it.
  const getInset = useCallback(() => {
    const node = panelRef.current
    if (!node || !panelOpen) return { left: 0, bottom: 0 }
    const { width, height } = node.getBoundingClientRect()
    return isWide ? { left: width + 12, bottom: 0 } : { left: 0, bottom: height + 8 }
  }, [isWide, panelOpen])

  // On phones an expanded sheet hides the map, so showing something there shrinks it first.
  const revealMap = () => {
    if (!isWide) setExpanded(false)
  }

  const setBarangay = (value) => {
    const next = filters.barangay_id === value ? '' : value
    setFilters((current) => ({ ...current, barangay_id: next }))
    const place = next && places.places.find((item) => String(item.id) === next)
    if (place) {
      revealMap()
      setFocus(place.bounds ? { bounds: place.bounds, zoom: 16 } : { lat: place.point.lat, lng: place.point.lng, zoom: 14 })
    }
  }

  const actions = {
    setTab,
    setMode,
    setBarangay,
    setCategory: (value) => setFilters((current) => ({ ...current, category_id: current.category_id === value ? '' : value })),
    showSpot: (spot) => {
      setShowHotspots(true)
      revealMap()
      setFocus({ lat: spot.lat, lng: spot.lng, zoom: 16 })
    },
    showRiskCell: (cell) => {
      revealMap()
      setRiskFocus(cell)
    },
  }

  const changeFilters = (changes) => {
    if ('barangay_id' in changes && changes.barangay_id !== filters.barangay_id) {
      // Choosing a barangay in the list also zooms the map to it.
      if (changes.barangay_id) setBarangay(changes.barangay_id)
      else setFilters((current) => ({ ...current, barangay_id: '' }))
      if (Object.keys(changes).length === 1) return
    }
    setFilters((current) => ({ ...current, ...changes }))
  }

  const changePeriod = (value) => {
    setPeriod(value)
    if (value !== 'custom') setRange(rangeFor(value, timeZone))
  }

  const toggleGroup = (id) =>
    setHiddenGroups((current) => {
      const next = new Set(current)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })

  const filtersLabel = [
    filters.category_id && categories.data?.find((item) => String(item.id) === filters.category_id)?.name,
    filters.barangay_id && `Brgy. ${barangays.data?.find((item) => String(item.id) === filters.barangay_id)?.name ?? ''}`,
  ]
    .filter(Boolean)
    .join(', ')

  const notice = mode === 'markers' ? layerNotice(markers, 'Report markers') : mode === 'risk' ? layerNotice(risk, 'Risk scores') : null

  const overlay = (
    // Below the map's own buttons (z 1000), except an expanded phone sheet, which covers them.
    <div className={clsx('pointer-events-none absolute inset-0 z-[900] flex flex-col gap-2 p-2 sm:p-3 md:flex-row md:gap-3', expanded && 'max-md:z-[1001]')}>
      <AnalyticsPanel
        ref={panelRef}
        open={panelOpen}
        expanded={expanded}
        isWide={isWide}
        onOpen={() => setPanelOpen(true)}
        onClose={() => setPanelOpen(false)}
        onExpandedChange={setExpanded}
        municipality={municipality}
        timeZone={timeZone}
        analytics={analytics}
        period={period}
        onPeriodChange={changePeriod}
        range={range}
        onRangeChange={setRange}
        filters={filters}
        onFiltersChange={changeFilters}
        categories={categories.data}
        barangays={barangays.data}
        filtersLabel={filtersLabel}
        exportUrl={apiUrl('/menro/analytics/export', query)}
        tab={tab}
        onTabChange={setTab}
        actions={actions}
        isStaff={isStaff}
        canManage={canManage}
        mode={mode}
        risk={risk}
      />

      {/* pr-12 keeps clear of the map's own buttons in the top and bottom right corners. */}
      <div className="flex min-h-0 min-w-0 flex-1 flex-col justify-between gap-2 overflow-hidden pr-12">
        <MapToolbar
          modes={modes}
          mode={mode}
          onModeChange={setMode}
          colorBy={colorBy}
          onColorByChange={setColorBy}
          riskStyle={riskStyle}
          onRiskStyleChange={setRiskStyle}
          showHotspots={showHotspots}
          onShowHotspotsChange={setShowHotspots}
          hotspotCount={data?.hotspots.length}
          legendOpen={legendOpen}
          onLegendToggle={() => setLegendOpen((current) => !current)}
          notice={notice}
        />
        {legendOpen && (
          <div className="mb-5 flex min-h-0 flex-col justify-end">
            <MapKey
              mode={mode}
              colorBy={colorBy}
              markers={markerList}
              hiddenGroups={hiddenGroups}
              onToggleGroup={toggleGroup}
              showClosed={isStaff}
              risk={risk.data}
              riskStyle={riskStyle}
              places={{ max: places.max, unmapped: places.unmapped, count: places.places.length }}
              showHotspots={showHotspots}
              config={config.data}
              demo={Boolean(data?.contains_demo_data)}
              truncated={markers.data?.meta?.truncated ? markers.data.meta.limit : 0}
              onClose={() => setLegendOpen(false)}
            />
          </div>
        )}
      </div>
    </div>
  )

  return (
    <>
      {/* On phones the open sheet covers the bottom: map-sheet-open lifts the zoom buttons and attribution above it. */}
      <div className={clsx('h-full print:hidden', panelOpen && !expanded && 'map-sheet-open')}>
        <MunicipalityMap
          config={config.data}
          markers={mode === 'markers' ? visibleMarkers : EMPTY}
          fitPoints={mode === 'risk' ? riskExtent : mode === 'barangays' ? barangayExtent : undefined}
          fitLabel={mode === 'risk' ? 'Fit the risk grid' : mode === 'barangays' ? 'Fit every barangay' : undefined}
          cluster
          colorBy={colorBy}
          scrollWheelZoom
          locate
          framed={false}
          zoomPosition="bottomright"
          overlay={overlay}
          className="size-full"
          renderPopup={(marker) => (
            <div className="w-52 space-y-1.5 text-ink">
              <p className="font-mono text-xs text-muted">{marker.reference}</p>
              <p className="font-semibold">{marker.category.name}</p>
              <StatusBadge status={marker.status} />
              <p className="text-xs text-muted">
                {marker.barangay ? `Brgy. ${marker.barangay}` : 'Barangay not set'} · {formatDate(marker.submitted_on, timeZone)}
              </p>
              {marker.assignee && <p className="text-xs text-muted">Assigned to {marker.assignee}</p>}
              <div className="flex flex-wrap gap-x-3 gap-y-1">
                <Link to={`/menro/concerns/${marker.id}`} className="inline-block text-sm font-semibold text-brand-700">
                  Open report
                </Link>
                <Link to={`/menro/concerns/${marker.id}/navigate`} className="inline-flex items-center gap-1 text-sm font-semibold text-brand-700">
                  <Navigation aria-hidden="true" className="size-3.5" />
                  Directions
                </Link>
              </div>
            </div>
          )}
        >
          {mode === 'risk' && risk.data?.data && <RiskGridLayer grid={risk.data.data} variant={riskStyle} focus={riskFocus} />}
          {mode === 'barangays' && data && (
            <BarangayLayer places={places.places} max={places.max} total={data.totals.total} selectedId={filters.barangay_id} onFilter={(value) => changeFilters({ barangay_id: value })} />
          )}
          {showHotspots && data && <RecurringLocations hotspots={data.hotspots} />}
          <MapFocus focus={focus} getInset={getInset} />
        </MunicipalityMap>
      </div>

      {data && <AnalyticsPrintReport data={data} officeName={config.data?.office?.name} filtersLabel={filtersLabel} preparedBy={user?.name} timeZone={timeZone} />}
    </>
  )
}
