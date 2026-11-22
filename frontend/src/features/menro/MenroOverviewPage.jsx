import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ArrowRight, BadgeCheck, ChartColumn, CircleCheck, ClipboardCheck, ClipboardList, Download, Hourglass, TriangleAlert, UserCheck, Wrench } from 'lucide-react'
import clsx from 'clsx'
import { useMemo, useState } from 'react'
import { Link } from 'react-router'
import { BarList } from '../../components/charts/BarList'
import { StatusBreakdown } from '../../components/charts/StatusBreakdown'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { RiskGridLayer } from '../../components/map/RiskGridLayer'
import { RiskHotspots } from '../../components/map/RiskHotspots'
import { StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Skeleton, SkeletonList } from '../../components/ui/feedback'
import { PageHeader } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useMapMode, useRiskStyle } from '../../hooks/useMapMode'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useViewportBbox } from '../../hooks/useViewportBbox'
import { api, apiUrl } from '../../lib/api'
import { formatDateTime, formatNumber, formatPercent, pluralize } from '../../lib/format'
import { coverageLabel } from '../../lib/map'
import { mapConfigQuery, riskGridQuery } from '../../lib/queries'
import { gridExtent } from '../../lib/riskGrid'
import { DashboardInsights } from './DashboardInsights'

export function MenroOverviewPage() {
  const { user, can } = useAuth()
  const { municipality } = useStaffMunicipality()
  const municipalityId = municipality?.id
  useDocumentTitle(municipality ? `MENRO ${municipality.name} dashboard` : 'Dashboard')

  const dashboard = useQuery({
    queryKey: ['menro', 'dashboard', municipalityId],
    queryFn: () => api.get('/menro/dashboard', { municipality_id: municipalityId }).then((response) => response.data),
    enabled: Boolean(municipalityId),
  })
  const config = useQuery(mapConfigQuery(municipalityId))
  const viewport = useViewportBbox()
  const [colorBy, setColorBy] = useState('status')
  const [mapMode, setMapMode] = useMapMode('ecomap.mapMode.menro')
  const showRisk = mapMode === 'risk'
  const [riskStyle, setRiskStyle] = useRiskStyle()
  const [riskFocus, setRiskFocus] = useState(null)
  const [distribution, setDistribution] = useState('status')
  const markers = useQuery({
    queryKey: ['menro', 'map', municipalityId, { bbox: viewport.bbox }],
    queryFn: ({ signal }) => api.get('/menro/map', { municipality_id: municipalityId, bbox: viewport.bbox ?? undefined }, { signal }),
    enabled: Boolean(municipalityId) && viewport.ready && !showRisk,
    placeholderData: keepPreviousData,
  })
  const risk = useQuery(riskGridQuery('/menro/map/risk-grid', { municipality_id: municipalityId }, { enabled: Boolean(municipalityId) && showRisk }))
  const riskExtent = useMemo(() => gridExtent(risk.data?.data) ?? [], [risk.data])
  const markerList = markers.data?.data ?? []

  if (!municipality) {
    return <EmptyState title="No municipality assigned" description="Ask a system administrator to assign you to a MENRO office." />
  }

  // The header and map render right away; sections fed by the dashboard
  // request show placeholders until it answers.
  const data = dashboard.data
  const stats = data?.stats
  const waiting = !data && !dashboard.isError
  const timeZone = municipality.timezone
  const roleOffice = user?.roles?.find((role) => role.office?.municipality_id === municipality.id)?.office?.name
  const officeName = data?.municipality.office?.name ?? roleOffice ?? `MENRO ${municipality.name}`
  // Until the server answers, assume the scope from the user's abilities.
  const managing = data ? data.scope === 'municipality' : can('manage_office')
  const count = (value) => (stats ? formatNumber(value) : '–')
  const resolvedShare = stats?.total > 0 ? (stats.resolved / stats.total) * 100 : null
  const month = new Intl.DateTimeFormat('en-PH', { month: 'long', year: 'numeric', timeZone }).format(new Date())

  return (
    <div className="space-y-5">
      <div className="space-y-1">
        <DemoBanner show={Boolean(data?.contains_demo_data)} scope={`${municipality.name} coverage enforced`} />
        <PageHeader
          title={managing ? 'Local action. Visible progress.' : 'My assignments'}
          subtitle={managing ? `${officeName} · Municipal environmental response · ${month}` : `${officeName} · Reports assigned to you`}
          actions={
            managing && can('manage_office') ? (
              <Button to="/menro/verification" iconRight={ArrowRight}>
                Review pending reports{stats ? ` · ${formatNumber(stats.pending_verification)}` : ''}
              </Button>
            ) : (
              <Button to="/menro/response" iconRight={ArrowRight}>
                Open my workload
              </Button>
            )
          }
        />
      </div>

      {dashboard.isError && <ErrorState error={dashboard.error} onRetry={dashboard.refetch} />}

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 xl:grid-cols-6">
        <StatCard label="Total reports" value={count(stats?.total)} hint={stats ? `${formatNumber(stats.this_month)} this month` : ' '} icon={ClipboardList} accent="water" to="/menro/concerns" />
        <StatCard
          label="Pending verification"
          value={count(stats?.pending_verification)}
          hint={stats ? `${formatNumber(stats.needs_attention)} need attention` : ' '}
          tone={stats?.pending_verification ? 'attention' : 'default'}
          icon={Hourglass}
          accent="attention"
          to={managing ? '/menro/verification' : undefined}
        />
        <StatCard label="Verified" value={count(stats?.verified)} hint="Ready for assignment" icon={BadgeCheck} accent="lagoon" to="/menro/concerns?status=verified" />
        <StatCard label="Assigned" value={count(stats?.assigned)} hint="Awaiting field response" icon={UserCheck} accent="water" to="/menro/concerns?status=assigned" />
        <StatCard label="In progress" value={count(stats?.in_progress)} hint="Response under way" icon={Wrench} accent="sun" to="/menro/concerns?status=in_progress" />
        <StatCard
          label="Resolved"
          value={count(stats?.resolved)}
          hint={!stats ? ' ' : resolvedShare === null ? 'No reports yet' : `${formatPercent(resolvedShare)} of all reports`}
          icon={CircleCheck}
          to="/menro/concerns?status=resolved"
        />
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2 xl:grid-cols-3">
        <Card title={`${municipality.name} environmental concern map`} className="lg:col-span-2" actions={<CardLink to="/menro/analytics">GIS & analytics</CardLink>}>
          <MunicipalityMap
            config={config.data}
            markers={showRisk ? [] : markerList}
            fitPoints={showRisk ? riskExtent : undefined}
            fitLabel={showRisk ? 'Fit the risk grid' : undefined}
            cluster
            colorBy={colorBy}
            onViewportChange={viewport.onViewportChange}
            className="h-72 sm:h-96"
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
            {showRisk && risk.data?.data && <RiskGridLayer grid={risk.data.data} variant={riskStyle} focus={riskFocus} />}
          </MunicipalityMap>
          <MapLegend
            config={config.data}
            approximate={false}
            showClosed
            demo={Boolean(data?.contains_demo_data)}
            colorBy={colorBy}
            onColorByChange={setColorBy}
            markers={markerList}
            mode={mapMode}
            onModeChange={setMapMode}
            risk={risk.data}
            riskVariant={riskStyle}
            onRiskVariantChange={setRiskStyle}
            collapseNotes
          />
          {showRisk && <RiskHotspots grid={risk.data?.data} onShow={setRiskFocus} limit={3} tiles />}
          {showRisk && risk.isError && <p className="mt-1 text-[11px] text-danger-700">{risk.error.message}</p>}
          {!showRisk && markers.data?.meta?.truncated && (
            <p className="mt-1 text-[11px] text-muted">Showing the {formatNumber(markers.data.meta.limit)} most recent reports in view. Zoom in to see the rest.</p>
          )}
        </Card>

        <div className="flex min-w-0 flex-col gap-5 lg:col-span-2 lg:grid lg:grid-cols-2 xl:col-span-1 xl:flex">
          <Card title="Needs attention" description="Overdue, past target, quiet, or high priority" actions={<CardLink to="/menro/concerns?attention=1">Priority queue</CardLink>}>
            {waiting && <SkeletonList rows={3} />}
            {data &&
              (data.needs_attention.length ? (
                <ul className="space-y-2.5">
                  {data.needs_attention.map((item) => (
                    <li key={item.id}>
                      <Link to={`/menro/concerns/${item.id}`} className="flex gap-2.5 rounded-xl bg-attention-50 px-3 py-2.5 ring-1 ring-attention-100 hover:ring-attention-500">
                        <TriangleAlert aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-attention-600" />
                        <span className="min-w-0 flex-1">
                          <span className="block truncate text-sm font-semibold text-ink">{item.category?.name}</span>
                          <span className="block text-xs font-semibold text-attention-700">{item.reasons.join(' · ')}</span>
                          <span className="mt-0.5 block truncate text-xs text-muted">
                            <span className="font-mono">{item.reference}</span> · {item.barangay?.name ? `Brgy. ${item.barangay.name}` : 'No barangay'} · {formatDateTime(item.submitted_at, timeZone)}
                          </span>
                        </span>
                      </Link>
                    </li>
                  ))}
                </ul>
              ) : (
                <EmptyState title="Nothing overdue" description="All reports are within their response targets." className="py-6" />
              ))}
          </Card>

          <Card title="Report distribution" description={stats ? `${pluralize(stats.total, 'report')} · each counted once` : undefined}>
            {waiting && (
              <div className="space-y-3">
                <Skeleton className="h-3 w-full rounded-full" />
                <Skeleton className="h-24 w-full" />
                <Skeleton className="h-28 w-full" />
              </div>
            )}
            {data && (
              <>
                <div role="tablist" aria-label="Distribution" className="mb-3 inline-flex rounded-lg bg-canvas p-0.5 text-xs font-semibold ring-1 ring-line">
                  {[
                    ['status', 'By status'],
                    ['category', 'By category'],
                  ].map(([value, text]) => (
                    <button
                      key={value}
                      type="button"
                      role="tab"
                      aria-selected={distribution === value}
                      onClick={() => setDistribution(value)}
                      className={clsx('min-h-8 rounded-md px-3', distribution === value ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink')}
                    >
                      {text}
                    </button>
                  ))}
                </div>
                <div role="tabpanel">
                  {distribution === 'status' ? (
                    <StatusBreakdown items={data.by_status} />
                  ) : (
                    <BarList
                      items={data.by_category.map((item) => ({ key: item.id, label: item.name, count: item.count }))}
                      label="Reports by category"
                      emptyText="No reports yet."
                      showShare
                      hideEmpty
                    />
                  )}
                </div>
              </>
            )}
          </Card>
        </div>
      </div>

      <DashboardInsights municipalityId={municipalityId} />

      <Card title={`Recent reports · ${municipality.name} only`} actions={<CardLink to="/menro/concerns">All reports</CardLink>}>
        {waiting && <SkeletonList rows={4} />}
        {data && (
          <ResponsiveTable
            caption="Recent reports"
            rows={data.recent}
            rowLink={(row) => `/menro/concerns/${row.id}`}
            rowLabel={(row) => `Open ${row.reference}`}
            columns={[
              { key: 'reference', header: 'Report ID', primary: true, render: (row) => <span className="font-mono text-sm">{row.reference}</span> },
              { key: 'category', header: 'Category', render: (row) => row.category?.name },
              { key: 'barangay', header: 'Barangay', render: (row) => row.barangay?.name ?? '—' },
              { key: 'submitted', header: 'Submitted', render: (row) => formatDateTime(row.submitted_at, timeZone) },
              { key: 'assignee', header: 'Assigned staff', render: (row) => row.assignee?.name ?? 'Unassigned' },
              { key: 'status', header: 'Status', render: (row) => <StatusBadge status={row.status} /> },
            ]}
          />
        )}
        <div className="mt-4 flex flex-wrap gap-2">
          {can('manage_office') && (
            <Button to="/menro/verification" icon={ClipboardCheck} size="sm">
              Verify & assign
            </Button>
          )}
          <Button to="/menro/response" variant="secondary" icon={Wrench} size="sm">
            Response workspace
          </Button>
          <Button to="/menro/analytics" variant="secondary" icon={ChartColumn} size="sm">
            GIS & analytics
          </Button>
          {can('manage_office') && (
            <Button href={apiUrl('/menro/analytics/export', { municipality_id: municipalityId })} variant="secondary" icon={Download} size="sm">
              Export summary
            </Button>
          )}
        </div>
      </Card>
    </div>
  )
}
