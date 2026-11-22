import { useQuery } from '@tanstack/react-query'
import { useMemo } from 'react'
import { BarList } from '../../components/charts/BarList'
import { Delta } from '../../components/charts/Delta'
import { TrendChart } from '../../components/charts/TrendChart'
import { Badge } from '../../components/ui/Badge'
import { Card, CardLink } from '../../components/ui/Card'
import { ErrorState, Skeleton } from '../../components/ui/feedback'
import { api } from '../../lib/api'
import { formatDuration, formatNumber, formatPercent, pluralize } from '../../lib/format'

/** Same hues as the report trend: verification = verified, resolution = resolved. */
const RESPONSE_SERIES = [
  { key: 'verification', label: 'Time to verify', color: 'var(--color-chart-2)' },
  { key: 'resolution', label: 'Time to resolve', color: 'var(--color-chart-3)' },
]

const OLD_BACKLOG = ['2_4_weeks', '1_3_months', 'over_3_months']

/**
 * Trends, backlog, and workload for the MENRO dashboard. Loaded after the
 * dashboard counts so the first screen is not held up by these queries.
 */
export function DashboardInsights({ municipalityId }) {
  const insights = useQuery({
    queryKey: ['menro', 'dashboard', 'insights', municipalityId],
    queryFn: () => api.get('/menro/dashboard/insights', { municipality_id: municipalityId }).then((response) => response.data),
    enabled: Boolean(municipalityId),
  })
  const data = insights.data

  // Median times are charted in hours while they stay under two days, then
  // in days, so short verification times do not sit flat on the baseline.
  const responseChart = useMemo(() => {
    const rows = data?.response_trend ?? []
    const longest = Math.max(0, ...rows.flatMap((row) => [row.verification ?? 0, row.resolution ?? 0]))
    const inDays = longest >= 48
    const scale = (hours) => (hours === null ? null : inDays ? hours / 24 : hours)

    return {
      rows: rows.map((row) => ({ ...row, verification: scale(row.verification), resolution: scale(row.resolution) })),
      formatTick: (value) => `${formatNumber(value)} ${inDays ? 'd' : 'h'}`,
      formatValue: (value) => formatDuration(inDays ? value * 24 : value),
      hasData: rows.some((row) => row.verification !== null || row.resolution !== null),
    }
  }, [data])

  if (insights.isError) return <ErrorState error={insights.error} onRetry={insights.refetch} title="Dashboard trends could not be loaded" />

  if (!data) {
    return (
      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]" aria-busy="true" aria-label="Loading dashboard trends">
        <Skeleton className="h-80 w-full rounded-2xl" />
        <Skeleton className="h-80 w-full rounded-2xl" />
      </div>
    )
  }

  const mtd = data.month_to_date
  const backlogChange = mtd.submitted.current - mtd.resolved.current
  const compliance = data.verification_compliance
  const openTotal = data.aging.reduce((sum, bucket) => sum + bucket.count, 0)
  const oldBacklog = data.aging.filter((bucket) => OLD_BACKLOG.includes(bucket.key)).reduce((sum, bucket) => sum + bucket.count, 0)
  const shifts = data.category_shift.slice(0, 6)
  const overdueTotal = data.workload?.reduce((sum, person) => sum + person.overdue, 0) ?? 0
  const idle = data.workload?.filter((person) => person.open === 0).length ?? 0

  return (
    <>
      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <Card title="Reports over time" description="Submitted, verified, and resolved each month · last 12 months" actions={<CardLink to="/menro/analytics">Full analytics</CardLink>}>
          <TrendChart data={data.monthly} />
        </Card>

        <Card title="This month so far" description="Compared with the same days last month">
          <dl className="divide-y divide-line">
            <div className="flex items-start justify-between gap-3 pb-3">
              <div>
                <dt className="text-sm text-muted">New reports</dt>
                <dd className="mt-1">
                  <Delta current={mtd.submitted.current} previous={mtd.submitted.previous} />
                </dd>
              </div>
              <dd className="tabular text-2xl font-bold text-ink">{formatNumber(mtd.submitted.current)}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 py-3">
              <div>
                <dt className="text-sm text-muted">Resolved</dt>
                <dd className="mt-1">
                  <Delta current={mtd.resolved.current} previous={mtd.resolved.previous} better="up" />
                </dd>
              </div>
              <dd className="tabular text-2xl font-bold text-ink">{formatNumber(mtd.resolved.current)}</dd>
            </div>
            <div className="flex items-start justify-between gap-3 py-3">
              <div>
                <dt className="text-sm text-muted">Backlog change</dt>
                <dd className="mt-1 text-xs text-muted">New reports minus resolved</dd>
              </div>
              <dd>
                {backlogChange > 0 ? (
                  <Badge tone="attention">Grew by {formatNumber(backlogChange)}</Badge>
                ) : backlogChange < 0 ? (
                  <Badge tone="success">Shrank by {formatNumber(-backlogChange)}</Badge>
                ) : (
                  <Badge>Unchanged</Badge>
                )}
              </dd>
            </div>
            <div className="pt-3">
              <div className="flex items-start justify-between gap-3">
                <div>
                  <dt className="text-sm text-muted">Verified within {formatNumber(compliance.target_hours)} h</dt>
                  <dd className="mt-1 text-xs text-muted">
                    {compliance.count ? `${formatNumber(compliance.on_time)} of ${formatNumber(compliance.count)} verified · last 90 days` : 'No reports verified in the last 90 days'}
                  </dd>
                </div>
                <dd className="tabular text-2xl font-bold text-ink">{compliance.share === null ? '—' : formatPercent(compliance.share)}</dd>
              </div>
              {compliance.share !== null && (
                <div className="mt-2 h-2 rounded-full bg-canvas-raised" aria-hidden="true">
                  <div className="h-full origin-left animate-grow-x rounded-full bg-primary" style={{ width: `${compliance.share}%` }} />
                </div>
              )}
            </div>
          </dl>
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <Card title="Open backlog by age" description="Pending and ongoing reports, by time since submission">
          <BarList items={data.aging} label="Open reports by age" emptyText="No open reports." />
          <p className="mt-3 text-xs text-muted">
            {openTotal
              ? `${pluralize(openTotal, 'open report')}${oldBacklog ? ` · ${formatNumber(oldBacklog)} older than 2 weeks` : ''}`
              : 'No open reports.'}
          </p>
        </Card>

        <Card title="Median response time" description="From submission, by month completed">
          {responseChart.hasData ? (
            <TrendChart
              data={responseChart.rows}
              series={RESPONSE_SERIES}
              label="Median response time by month"
              formatValue={responseChart.formatValue}
              formatTick={responseChart.formatTick}
              height={180}
            />
          ) : (
            <p className="text-sm text-muted">No reports verified or resolved in the last 12 months.</p>
          )}
        </Card>

        <Card title="Concern trends" description="Last 30 days compared with the 30 days before">
          {shifts.length ? (
            <ul className="divide-y divide-line">
              {shifts.map((row) => (
                <li key={row.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                  <span className="min-w-0 truncate text-ink-soft">{row.name}</span>
                  <span className="flex shrink-0 items-center gap-3">
                    <Delta current={row.current} previous={row.previous} better="down" />
                    <span className="tabular w-8 text-right font-semibold text-ink">{formatNumber(row.current)}</span>
                  </span>
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-muted">No reports in the last 60 days.</p>
          )}
          <p className="mt-3 text-xs text-muted">Sorted by the largest increase. A rise in reports can reflect more awareness as well as more incidents.</p>
        </Card>
      </div>

      <div className={`grid grid-cols-1 gap-5 ${data.workload ? 'lg:grid-cols-2' : ''}`}>
        <Card title="Busiest barangays" description="Reports submitted in the last 90 days" actions={<CardLink to="/menro/concerns">All reports</CardLink>}>
          <BarList items={data.top_barangays.map((row) => ({ key: row.id ?? 'none', label: row.name, count: row.count }))} label="Reports by barangay, last 90 days" emptyText="No reports in the last 90 days." />
        </Card>

        {data.workload && (
          <Card title="Team workload" description="Assigned and in-progress reports per person" actions={<CardLink to="/menro/response">Response workspace</CardLink>}>
            <BarList
              items={data.workload.map((person) => ({ key: person.id, label: person.overdue ? `${person.name} · ${formatNumber(person.overdue)} overdue` : person.name, count: person.open }))}
              label="Ongoing reports per person"
              emptyText="No MENRO personnel yet."
            />
            <p className="mt-3 text-xs text-muted">
              {overdueTotal ? `${pluralize(overdueTotal, 'report')} past target date` : 'No reports past their target date'}
              {idle ? ` · ${pluralize(idle, 'person', 'people')} with no ongoing reports` : ''}
            </p>
          </Card>
        )}
      </div>
    </>
  )
}
