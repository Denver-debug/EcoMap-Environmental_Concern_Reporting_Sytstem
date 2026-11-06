import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { CircleCheck, ClipboardList, Download, Hourglass, Printer, Timer } from 'lucide-react'
import { useMemo, useState } from 'react'
import { CircleMarker, Tooltip } from 'react-leaflet'
import { Link } from 'react-router'
import { BarList } from '../../components/charts/BarList'
import { TrendChart } from '../../components/charts/TrendChart'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, PageLoader } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { api, apiUrl } from '../../lib/api'
import { formatDate, formatDuration, formatNumber, formatPercent, toDateInput } from '../../lib/format'
import { coverageLabel } from '../../lib/map'
import { MAP_COLORS } from '../../lib/mapColors'
import { barangaysQuery, categoriesQuery, mapConfigQuery } from '../../lib/queries'
import { AnalyticsPrintReport } from './AnalyticsPrintReport'

const PERIODS = [
  { value: '30', label: 'Last 30 days' },
  { value: '90', label: 'Last 90 days' },
  { value: '180', label: 'Last 6 months' },
  { value: '365', label: 'Last 12 months' },
  { value: 'custom', label: 'Custom range' },
]

function rangeFor(days, timeZone) {
  const to = toDateInput(new Date(), timeZone)
  const from = toDateInput(new Date(Date.now() - (Number(days) - 1) * 86400000), timeZone)
  return { from, to }
}

export function AnalyticsPage() {
  useDocumentTitle('GIS & analytics')
  const { can, user } = useAuth()
  const { municipality } = useStaffMunicipality()
  const timeZone = municipality?.timezone
  const [period, setPeriod] = useState('180')
  const [range, setRange] = useState(() => rangeFor(180, timeZone))
  const [filters, setFilters] = useState({ category_id: '', barangay_id: '' })
  const [colorBy, setColorBy] = useState('status')

  const query = useMemo(
    () => ({
      municipality_id: municipality?.id,
      from: range.from || undefined,
      to: range.to || undefined,
      category_id: filters.category_id || undefined,
      barangay_id: filters.barangay_id || undefined,
    }),
    [municipality, range, filters],
  )

  const analytics = useQuery({
    queryKey: ['analytics', query],
    queryFn: ({ signal }) => api.get('/menro/analytics', query, { signal }).then((response) => response.data),
    enabled: Boolean(municipality?.id),
    placeholderData: keepPreviousData,
  })
  const config = useQuery(mapConfigQuery(municipality?.id))
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(municipality?.id))
  const markers = useQuery({
    queryKey: ['menro', 'map', municipality?.id, query],
    queryFn: ({ signal }) => api.get('/menro/map', query, { signal }),
    enabled: Boolean(municipality?.id) && can('access_menro'),
    placeholderData: keepPreviousData,
  })
  const markerList = can('access_menro') ? (markers.data?.data ?? []) : []

  if (!municipality) return <EmptyState title="No municipality available" description="Your account has no analytics scope yet." />
  if (analytics.isLoading) return <PageLoader label="Loading analytics" />
  if (analytics.isError) return <ErrorState error={analytics.error} onRetry={analytics.refetch} />

  const data = analytics.data
  const totals = data.totals
  const accepted = totals.total - totals.rejected - totals.duplicate
  const reportingBarangays = data.by_barangay.filter((row) => row.count > 0)
  const quietBarangays = data.by_barangay.length - reportingBarangays.length
  const filtersLabel = [
    filters.category_id && categories.data?.find((item) => String(item.id) === filters.category_id)?.name,
    filters.barangay_id && `Brgy. ${barangays.data?.find((item) => String(item.id) === filters.barangay_id)?.name ?? ''}`,
  ]
    .filter(Boolean)
    .join(', ')

  return (
    <>
      <div className="space-y-5 print:hidden">
        <div className="space-y-1">
          <DemoBanner show={data.contains_demo_data} scope={`${municipality.name} only`} />
          <PageHeader
            title="GIS & analytics"
            subtitle={`${municipality.name} · ${formatDate(data.period.from, timeZone)} to ${formatDate(data.period.to, timeZone)}`}
            actions={
              <>
                <Button variant="secondary" icon={Printer} onClick={() => window.print()}>
                  Print report
                </Button>
                {data.can_export && (
                  <Button variant="secondary" icon={Download} href={apiUrl('/menro/analytics/export', query)}>
                    Export CSV
                  </Button>
                )}
              </>
            }
          />
        </div>

        <div className={`card grid grid-cols-1 gap-3 p-3 min-[480px]:grid-cols-2 sm:p-4 lg:grid-cols-5 ${analytics.isFetching ? 'opacity-80' : ''}`}>
          <FilterSelect
            label="Period"
            value={period}
            onChange={(event) => {
              setPeriod(event.target.value)
              if (event.target.value !== 'custom') setRange(rangeFor(event.target.value, timeZone))
            }}
            options={PERIODS}
          />
          {period === 'custom' && (
            <>
              <label className="min-w-0 text-xs font-medium text-muted">
                From
                <input type="date" value={range.from} max={range.to} onChange={(event) => setRange({ ...range, from: event.target.value })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
              </label>
              <label className="min-w-0 text-xs font-medium text-muted">
                To
                <input type="date" value={range.to} min={range.from} onChange={(event) => setRange({ ...range, to: event.target.value })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
              </label>
            </>
          )}
          <FilterSelect
            label="Category"
            value={filters.category_id}
            onChange={(event) => setFilters({ ...filters, category_id: event.target.value })}
            options={[{ value: '', label: 'All categories' }, ...(categories.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
          />
          <FilterSelect
            label="Barangay"
            value={filters.barangay_id}
            onChange={(event) => setFilters({ ...filters, barangay_id: event.target.value })}
            options={[{ value: '', label: 'All barangays' }, ...(barangays.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
          />
        </div>

        <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
          <StatCard label="Reports in period" value={formatNumber(totals.total)} hint={`${formatNumber(totals.pending_verification)} pending verification`} icon={ClipboardList} accent="water" />
          <StatCard label="Resolved" value={formatNumber(totals.resolved)} hint={accepted > 0 ? `${formatPercent((totals.resolved / accepted) * 100)} of accepted reports` : 'No accepted reports'} icon={CircleCheck} />
          <StatCard
            label="Median time to verify"
            value={formatDuration(data.response_times.verification.median_hours)}
            hint={`${formatNumber(data.response_times.verification.count)} verified reports`}
            icon={Timer}
            accent="sun"
          />
          <StatCard
            label="Median time to resolve"
            value={formatDuration(data.response_times.resolution.median_hours)}
            hint={`${formatNumber(data.response_times.resolution.count)} resolved reports`}
            icon={Hourglass}
            accent="coral"
          />
        </div>

        <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
          <Card
            title="Concern map"
            description={can('access_menro') ? 'Report markers and frequently reported locations' : 'Frequently reported locations (aggregated, no individual reports)'}
          >
            <MunicipalityMap
              config={config.data}
              markers={markerList}
              cluster
              colorBy={colorBy}
              className="h-80 lg:h-[26rem]"
              label={coverageLabel(config.data)}
              renderPopup={(marker) => (
                <div className="w-48 space-y-1 text-ink">
                  <p className="font-mono text-xs text-muted">{marker.reference}</p>
                  <p className="font-semibold">{marker.category.name}</p>
                  <StatusBadge status={marker.status} />
                  <p className="text-xs text-muted">{marker.barangay ? `Brgy. ${marker.barangay}` : 'Barangay not set'}</p>
                  <Link to={`/menro/concerns/${marker.id}`} className="inline-block text-sm font-semibold text-brand-700">
                    Open report
                  </Link>
                </div>
              )}
            >
              {data.hotspots.map((spot) => (
                <CircleMarker
                  key={`${spot.lat}-${spot.lng}`}
                  center={[spot.lat, spot.lng]}
                  radius={10 + Math.min(18, spot.count * 2)}
                  pathOptions={{ color: MAP_COLORS.hotspot, weight: 1.5, fillColor: MAP_COLORS.hotspot, fillOpacity: 0.12, dashArray: '4 4' }}
                >
                  <Tooltip>
                    {spot.count} reports · {spot.top_category ?? 'Mixed'}
                    {spot.barangay ? ` · ${spot.barangay}` : ''}
                  </Tooltip>
                </CircleMarker>
              ))}
            </MunicipalityMap>
            <MapLegend
              config={config.data}
              approximate={!can('access_menro')}
              showClosed={can('access_menro')}
              demo={data.contains_demo_data}
              colorBy={colorBy}
              onColorByChange={can('access_menro') ? setColorBy : undefined}
              markers={markerList}
            />
            {markers.data?.meta?.truncated && (
              <p className="mt-1 text-[11px] text-muted">Showing the {formatNumber(markers.data.meta.limit)} most recent matching reports. Narrow the period or filters to see the rest.</p>
            )}
            <p className="mt-1 text-[11px] text-muted">Dashed circles mark areas with repeated reports. Clustering shows where reports concentrate; it does not establish a cause.</p>
          </Card>

          <Card title="Monthly trend" description="Reports submitted, verified, and resolved each month">
            <TrendChart data={data.monthly} />
          </Card>
        </div>

        <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
          <Card title="By category">
            <BarList items={data.by_category.map((item) => ({ key: item.id, label: item.name, count: item.count }))} label="Reports by category" />
          </Card>
          <Card title="By status">
            <BarList items={data.by_status.map((item) => ({ key: item.value, label: item.label, count: item.count }))} label="Reports by status" />
          </Card>
          <Card title="Participation" description="Challenges and EcoPoints in this period">
            <dl className="grid grid-cols-2 gap-3">
              {[
                ['Active challenges', data.participation.active_challenges],
                ['Participants', data.participation.participants],
                ['Counted reports', data.participation.verified_contributions],
                ['EcoPoints issued', data.participation.points_issued],
              ].map(([label, value]) => (
                <div key={label} className="rounded-xl bg-canvas-raised p-3">
                  <dt className="text-xs text-muted">{label}</dt>
                  <dd className="tabular mt-1 text-xl font-semibold text-ink">{formatNumber(value)}</dd>
                </div>
              ))}
            </dl>
          </Card>
        </div>

        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
          <Card
            title="Reports by barangay"
            description={quietBarangays > 0 ? `${formatNumber(quietBarangays)} ${quietBarangays === 1 ? 'barangay has' : 'barangays have'} no reports in this period` : undefined}
          >
            <BarList items={reportingBarangays.map((row) => ({ key: row.id ?? 'none', label: row.name, count: row.count }))} label="Reports by barangay" />
          </Card>
          <Card title="Frequently reported locations" description="Verified reports grouped within about 500 m">
            {data.hotspots.length ? (
              <ol className="divide-y divide-line">
                {data.hotspots.map((spot, index) => (
                  <li key={`${spot.lat}-${spot.lng}`} className="flex items-center gap-3 py-2.5 text-sm">
                    <span className="tabular inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-canvas text-xs font-bold text-muted">{index + 1}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold text-ink">{spot.barangay ? `Brgy. ${spot.barangay}` : 'Unspecified barangay'}</span>
                      <span className="block text-xs text-muted">
                        Mostly {spot.top_category ?? 'mixed concerns'} · near {spot.lat.toFixed(3)}, {spot.lng.toFixed(3)}
                      </span>
                    </span>
                    <span className="tabular shrink-0 font-semibold">{formatNumber(spot.count)}</span>
                  </li>
                ))}
              </ol>
            ) : (
              <p className="text-sm text-muted">No locations with repeated verified reports in this period.</p>
            )}
          </Card>
        </div>
      </div>

      <AnalyticsPrintReport
        data={data}
        officeName={config.data?.office?.name}
        filtersLabel={filtersLabel}
        preparedBy={user?.name}
        timeZone={timeZone}
      />
    </>
  )
}
