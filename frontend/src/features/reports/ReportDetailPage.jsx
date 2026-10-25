import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, MapPin } from 'lucide-react'
import { Link, useParams } from 'react-router'
import { LocationFacts } from '../../components/map/LocationFacts'
import { MapLegend } from '../../components/map/MapLegend'
import { MapViewToggle } from '../../components/map/MapViewToggle'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { StatusBadge } from '../../components/ui/Badge'
import { Card } from '../../components/ui/Card'
import { DemoBanner, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { toPoint } from '../../lib/geo'
import { gamificationSummaryQuery, mapConfigQuery } from '../../lib/queries'
import { EvidenceGallery } from './EvidenceGallery'
import { ReportJourney } from './ReportJourney'
import { PointsPanel } from '../gamification/PointsPanel'

export function ReportDetailPage() {
  const { id } = useParams()
  const report = useQuery({
    queryKey: ['reports', 'detail', Number(id)],
    queryFn: () => api.get(`/reports/${id}`).then((response) => response.data),
  })
  const config = useQuery(mapConfigQuery(report.data?.municipality?.id))
  const { features } = useSettings()
  const points = useQuery({ ...gamificationSummaryQuery(), enabled: features.gamification })
  useDocumentTitle(report.data?.reference ?? 'Report')

  if (report.isLoading) return <PageLoader label="Loading report" />
  if (report.isError) return <ErrorState error={report.error} onRetry={report.refetch} />

  const data = report.data
  const timeZone = config.data?.timezone
  const reportPhotos = data.evidence.filter((item) => item.purpose === 'report')
  const resolutionPhotos = data.evidence.filter((item) => item.purpose === 'resolution')
  const responsePhotos = data.evidence.filter((item) => item.purpose === 'response')
  const place = [data.barangay ? `Brgy. ${data.barangay.name}` : null, data.municipality?.name].filter(Boolean).join(', ')

  return (
    <div className="space-y-5">
      <Link to="/app/reports" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        My reports
      </Link>

      <header>
        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">Report details</h1>
        <p className="mt-1 text-sm text-muted">{data.municipality?.name} · Community</p>
        <DemoBanner show={data.is_demo} className="mt-1" />
      </header>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <Card>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="font-mono text-sm text-muted">{data.reference}</p>
              <StatusBadge status={data.status} />
            </div>
            <h2 className="mt-2 text-xl font-semibold">{data.category?.name}</h2>
            <p className="mt-1 flex items-start gap-1.5 text-sm text-muted">
              <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
              <span className="min-w-0 break-words">
                {place}
                {data.location_description ? ` · ${data.location_description}` : ''}
              </span>
            </p>
            <p className="mt-4 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
            {reportPhotos.length > 0 && (
              <div className="mt-4">
                <EvidenceGallery items={reportPhotos} timeZone={timeZone} label="Report photo" />
              </div>
            )}
            <p className="mt-3 text-xs text-muted">Submitted {formatDateTime(data.submitted_at, timeZone, { withYear: true })}</p>
          </Card>

          {data.status.value === 'rejected' && (
            <Notice tone="danger" title="This report could not be verified">
              {data.timeline.findLast((entry) => entry.to.value === 'rejected')?.note ?? 'MENRO did not provide additional details.'}
            </Notice>
          )}
          {data.status.value === 'duplicate' && (
            <Notice tone="info" title="Already being handled">
              This concern matches report {data.duplicate_of?.reference ?? 'an earlier report'}, which MENRO is already handling.
            </Notice>
          )}

          {(data.responses.length > 0 || data.resolution) && (
            <Card title={`${data.office_name} response`}>
              <div className="space-y-4">
                {data.resolution && (
                  <div>
                    <p className="text-sm leading-6 break-words text-ink">{data.resolution.description}</p>
                    {resolutionPhotos.length > 0 && (
                      <div className="mt-3">
                        <EvidenceGallery items={resolutionPhotos} timeZone={timeZone} label="Resolution evidence" columns="grid-cols-1 sm:grid-cols-2" />
                      </div>
                    )}
                    <p className="mt-2 text-xs text-muted">Resolved {formatDateTime(data.resolution.resolved_at, timeZone, { withYear: true })}</p>
                  </div>
                )}
                {data.responses.length > 0 && (
                  <ul className="space-y-3 border-t border-line pt-3 first:border-0 first:pt-0">
                    {data.responses.map((response) => (
                      <li key={response.id}>
                        <p className="text-xs font-semibold text-muted">{formatDateTime(response.responded_at, timeZone)}</p>
                        <p className="text-sm break-words text-ink-soft">{response.notes}</p>
                      </li>
                    ))}
                  </ul>
                )}
                {responsePhotos.length > 0 && <EvidenceGallery items={responsePhotos} timeZone={timeZone} label="Response photo" />}
              </div>
            </Card>
          )}
        </div>

        <div className="min-w-0 space-y-5">
          <Card title="Report journey">
            <ReportJourney timeline={data.timeline} currentStatus={data.status.value} points={data.points_awarded} timeZone={timeZone} />
          </Card>

          {features.gamification && (
            <PointsPanel balance={points.data?.balance} loading={points.isLoading}>
              {data.points_awarded > 0
                ? `+${formatNumber(data.points_awarded)} from this report · Credited once on verification.`
                : ['rejected', 'duplicate'].includes(data.status.value)
                  ? 'Rejected and duplicate reports do not earn points.'
                  : 'No reward until MENRO verifies this report.'}
            </PointsPanel>
          )}

          <Card title="Pinned location">
            <MapViewToggle destination={toPoint(data.latitude, data.longitude)} destinationLabel={`Report ${data.reference}`} className="h-52">
              <MunicipalityMap
                config={config.data}
                markers={[{ id: data.id, lat: data.latitude, lng: data.longitude, status: data.status, category: data.category, is_mine: true }]}
                focus={{ lat: data.latitude, lng: data.longitude }}
                className="h-52"
              />
            </MapViewToggle>
            <MapLegend config={config.data} approximate={false} demo={data.is_demo} />
            <div className="mt-4 border-t border-line pt-4">
              <LocationFacts concern={data} />
            </div>
          </Card>
        </div>
      </div>
    </div>
  )
}
