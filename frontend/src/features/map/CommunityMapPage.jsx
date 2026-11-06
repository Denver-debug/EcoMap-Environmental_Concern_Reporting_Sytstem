import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { SlidersHorizontal } from 'lucide-react'
import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { RiskGridLayer } from '../../components/map/RiskGridLayer'
import { RiskHotspots } from '../../components/map/RiskHotspots'
import { StatusBadge } from '../../components/ui/Badge'
import { Card } from '../../components/ui/Card'
import { DemoBanner, ErrorState, Notice, Skeleton } from '../../components/ui/feedback'
import { Checkbox, FilterSelect } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useMapMode, useRiskStyle } from '../../hooks/useMapMode'
import { useViewportBbox } from '../../hooks/useViewportBbox'
import { api } from '../../lib/api'
import { formatDate, formatNumber, toDateInput } from '../../lib/format'
import { barangaysQuery, categoriesQuery, mapConfigQuery, municipalitiesQuery, riskGridQuery } from '../../lib/queries'
import { coverageLabel } from '../../lib/map'
import { gridExtent } from '../../lib/riskGrid'

const PERIODS = [
  { value: '', label: 'Any time' },
  { value: '30', label: 'Last 30 days' },
  { value: '90', label: 'Last 90 days' },
  { value: '365', label: 'Last 12 months' },
]

const STATUS_OPTIONS = [
  { value: '', label: 'All public statuses' },
  { value: 'verified', label: 'Verified' },
  { value: 'assigned', label: 'Assigned' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'resolved', label: 'Resolved' },
]

export function CommunityMapPage() {
  useDocumentTitle('Concern map')
  const { user } = useAuth()
  const [filters, setFilters] = useState({
    municipality_id: user?.municipality?.id ?? '',
    category_id: '',
    status: '',
    barangay_id: '',
    period: '',
    from: '',
    mine: false,
  })
  const [showFilters, setShowFilters] = useState(false)
  const [colorBy, setColorBy] = useState('status')
  const [mode, setMode] = useMapMode('ecomap.mapMode.community')
  const [riskStyle, setRiskStyle] = useRiskStyle()
  const [riskFocus, setRiskFocus] = useState(null)
  const showRisk = mode === 'risk'
  const viewport = useViewportBbox()

  const municipalities = useQuery(municipalitiesQuery())
  const municipalityId = filters.municipality_id || municipalities.data?.[0]?.id
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(municipalityId))
  const config = useQuery(mapConfigQuery(municipalityId))

  const params = useMemo(
    () => ({
      municipality_id: municipalityId,
      category_id: filters.category_id || undefined,
      status: filters.status || undefined,
      barangay_id: filters.barangay_id || undefined,
      from: filters.from || undefined,
      mine: filters.mine || undefined,
      bbox: viewport.bbox ?? undefined,
    }),
    [filters, municipalityId, viewport.bbox],
  )

  const markers = useQuery({
    queryKey: ['map', 'community', municipalityId, params],
    queryFn: ({ signal }) => api.get('/map/concerns', params, { signal }),
    // Wait for the map to report its area so the first request is the right one.
    enabled: Boolean(municipalityId) && viewport.ready && !showRisk,
    placeholderData: keepPreviousData,
  })

  // The risk grid covers the whole municipality, so it ignores the viewport.
  const riskParams = useMemo(
    () => ({
      municipality_id: municipalityId,
      category_id: filters.category_id || undefined,
      barangay_id: filters.barangay_id || undefined,
      from: filters.from || undefined,
    }),
    [filters, municipalityId],
  )
  const risk = useQuery(riskGridQuery('/map/risk-grid', riskParams, { enabled: Boolean(municipalityId) && showRisk }))
  const riskExtent = useMemo(() => gridExtent(risk.data?.data) ?? [], [risk.data])

  const set = (field) => (event) => setFilters((current) => ({ ...current, [field]: event.target.value }))
  const list = markers.data?.data ?? []
  const timeZone = config.data?.timezone
  const active = showRisk ? risk : markers
  const containsDemoData = active.data?.meta?.contains_demo_data

  return (
    <div className="space-y-4">
      <PageHeader
        title="Concern map"
        subtitle={showRisk ? 'Where verified reports concentrate and remain open' : 'Reports verified by MENRO, plus your own submissions'}
        eyebrow={<DemoBanner show={containsDemoData} />}
        actions={
          <button
            type="button"
            onClick={() => setShowFilters((open) => !open)}
            aria-expanded={showFilters}
            className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-surface px-3 text-sm font-semibold text-ink-soft ring-1 ring-line-strong ring-inset hover:bg-canvas lg:hidden"
          >
            <SlidersHorizontal aria-hidden="true" className="size-4" />
            Filters
          </button>
        }
      />

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-[17rem_minmax(0,1fr)]">
        <aside className={`${showFilters ? 'block' : 'hidden'} lg:block`} aria-label="Map filters">
          <Card bodyClassName="space-y-3 p-4">
            <FilterSelect
              label="Municipality"
              value={municipalityId ?? ''}
              onChange={(event) => setFilters((current) => ({ ...current, municipality_id: event.target.value, barangay_id: '' }))}
              options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
            />
            <FilterSelect
              label="Category"
              value={filters.category_id}
              onChange={set('category_id')}
              options={[{ value: '', label: 'All categories' }, ...(categories.data ?? []).map((item) => ({ value: item.id, label: item.name }))]}
            />
            {!showRisk && <FilterSelect label="Status" value={filters.status} onChange={set('status')} options={STATUS_OPTIONS} />}
            <FilterSelect
              label="Barangay"
              value={filters.barangay_id}
              onChange={set('barangay_id')}
              options={[{ value: '', label: 'All barangays' }, ...(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))]}
            />
            <FilterSelect
              label="Reported"
              value={filters.period}
              onChange={(event) => {
                const days = event.target.value
                const from = days ? toDateInput(new Date(Date.now() - Number(days) * 86400000)) : ''
                setFilters((current) => ({ ...current, period: days, from }))
              }}
              options={PERIODS}
            />
            {!showRisk && (
              <Checkbox label="Only my reports" checked={filters.mine} onChange={(event) => setFilters((current) => ({ ...current, mine: event.target.checked }))} />
            )}
            <p className="tabular border-t border-line pt-3 text-sm text-muted" aria-live="polite">
              {active.isFetching
                ? 'Updating…'
                : showRisk
                  ? `${formatNumber(risk.data?.data?.cells?.length ?? 0)} areas with verified reports`
                  : `${formatNumber(list.length)} reports ${viewport.bbox ? 'in this area' : 'shown'}`}
            </p>
          </Card>
        </aside>

        <Card bodyClassName="p-3 sm:p-4">
          {!showRisk && markers.data?.meta?.truncated && (
            <Notice tone="info" className="mb-3">
              Showing the {formatNumber(markers.data.meta.limit)} most recent reports here. Zoom in or use the filters to see the rest.
            </Notice>
          )}
          {config.isLoading ? (
            <Skeleton className="h-[60dvh] w-full" />
          ) : active.isError ? (
            <ErrorState error={active.error} onRetry={active.refetch} />
          ) : (
            <MunicipalityMap
              config={config.data}
              markers={showRisk ? [] : list}
              fitPoints={showRisk ? riskExtent : undefined}
              fitLabel={showRisk ? 'Fit the risk grid' : undefined}
              cluster
              colorBy={colorBy}
              scrollWheelZoom
              locate
              onViewportChange={viewport.onViewportChange}
              className="h-[58dvh] min-h-80 lg:h-[calc(100dvh-15rem)]"
              label={coverageLabel(config.data)}
              renderPopup={(marker) => (
                <div className="w-52 space-y-1.5 text-ink">
                  <p className="font-mono text-xs text-muted">{marker.reference}</p>
                  <p className="font-semibold">{marker.category.name}</p>
                  <StatusBadge status={marker.status} />
                  <p className="text-xs text-muted">
                    {marker.barangay ? `Brgy. ${marker.barangay} · ` : ''}
                    {formatDate(marker.submitted_on, timeZone)}
                  </p>
                  {marker.approximate && <p className="text-[11px] text-faint">Approximate location (about 100 m)</p>}
                  {marker.is_mine && marker.id && (
                    <Link to={`/app/reports/${marker.id}`} className="inline-block text-sm font-semibold text-brand-700">
                      View my report
                    </Link>
                  )}
                </div>
              )}
            >
              {showRisk && risk.data?.data && <RiskGridLayer grid={risk.data.data} variant={riskStyle} focus={riskFocus} />}
            </MunicipalityMap>
          )}
          <MapLegend
            config={config.data}
            demo={containsDemoData}
            colorBy={colorBy}
            onColorByChange={setColorBy}
            markers={list}
            mode={mode}
            onModeChange={setMode}
            risk={risk.data}
            riskVariant={riskStyle}
            onRiskVariantChange={setRiskStyle}
          />
          {showRisk && <RiskHotspots grid={risk.data?.data} onShow={setRiskFocus} />}
        </Card>
      </div>
    </div>
  )
}
