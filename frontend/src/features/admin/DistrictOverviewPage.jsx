import { useQuery } from '@tanstack/react-query'
import { CircleCheck, ClipboardList, Landmark, Users } from 'lucide-react'
import { Badge } from '../../components/ui/Badge'
import { BarList } from '../../components/charts/BarList'
import { TrendChart } from '../../components/charts/TrendChart'
import { Card, StatCard } from '../../components/ui/Card'
import { ErrorState, PageLoader } from '../../components/ui/feedback'
import { PageHeader, Pagination } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { usePagedList } from '../../hooks/usePagedList'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDate, formatDuration, formatNumber, formatPercent } from '../../lib/format'

/**
 * Aggregate comparison of municipalities. No reporter details or internal
 * notes are available here by design.
 */
export function DistrictOverviewPage({ title = 'District overview' }) {
  useDocumentTitle(title)
  const { pagination } = useSettings()
  const overview = useQuery({
    queryKey: ['district', 'overview'],
    queryFn: () => api.get('/district/overview').then((response) => response.data),
  })
  const comparison = usePagedList(overview.data?.municipalities, pagination.per_page)

  if (overview.isLoading) return <PageLoader label="Loading overview" />
  if (overview.isError) return <ErrorState error={overview.error} onRetry={overview.refetch} />

  const data = overview.data
  const onboarded = data.municipalities.filter((row) => row.onboarded)

  return (
    <div className="space-y-5">
      <PageHeader
        title={title}
        subtitle={`Aggregated municipality statistics · ${formatDate(data.period.from)} to ${formatDate(data.period.to)}`}
      />

      <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <StatCard label="Onboarded municipalities" value={`${formatNumber(data.totals.onboarded)} / ${formatNumber(data.totals.municipalities)}`} icon={Landmark} />
        <StatCard label="Reports (12 months)" value={formatNumber(data.totals.total)} hint={`${formatNumber(data.totals.pending_verification)} pending verification`} icon={ClipboardList} accent="water" />
        <StatCard label="Resolved" value={formatNumber(data.totals.resolved)} hint={`${formatNumber(data.totals.ongoing)} ongoing`} icon={CircleCheck} accent="lagoon" />
        <StatCard label="Participants" value={formatNumber(data.totals.participants)} hint="Residents who earned EcoPoints" icon={Users} accent="sun" />
      </div>

      <Card title="Reports over time" description="Submitted, verified, and resolved each month across your municipalities">
        <TrendChart data={data.monthly ?? []} />
      </Card>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        <Card title="Report volume by municipality">
          <BarList items={onboarded.map((row) => ({ key: row.id, label: row.name, count: row.total }))} label="Reports by municipality" emptyText="No onboarded municipalities yet." />
        </Card>
        <Card title="Resolution rate" description="Resolved as a share of accepted reports (excludes rejected and duplicate)">
          <BarList
            items={onboarded.filter((row) => row.resolution_rate !== null).map((row) => ({ key: row.id, label: row.name, count: Math.round(row.resolution_rate) }))}
            label="Resolution rate by municipality"
            max={100}
            valueSuffix="%"
            emptyText="Not enough accepted reports yet."
          />
        </Card>
      </div>

      <Card title="Municipality comparison">
        <ResponsiveTable
          caption="Municipality comparison"
          rows={comparison.items}
          columns={[
            {
              key: 'name',
              header: 'Municipality',
              primary: true,
              render: (row) => (
                <span className="flex flex-wrap items-center gap-1.5">
                  {row.name}
                  {!row.onboarded && <Badge>Not onboarded</Badge>}
                  {row.is_demo && <Badge>Demo</Badge>}
                </span>
              ),
            },
            { key: 'total', header: 'Reports', render: (row) => formatNumber(row.total) },
            { key: 'pending', header: 'Pending', render: (row) => formatNumber(row.pending_verification) },
            { key: 'ongoing', header: 'Ongoing', render: (row) => formatNumber(row.ongoing) },
            { key: 'resolved', header: 'Resolved', render: (row) => formatNumber(row.resolved) },
            { key: 'rate', header: 'Resolution rate', render: (row) => formatPercent(row.resolution_rate) },
            { key: 'time', header: 'Median resolution', render: (row) => formatDuration(row.median_resolution_hours) },
            { key: 'challenges', header: 'Active challenges', render: (row) => formatNumber(row.active_challenges) },
          ]}
        />
        <Pagination meta={comparison.meta} onPageChange={comparison.setPage} />
        <p className="mt-3 text-xs text-muted">Comparisons describe report activity; differences in volume do not by themselves indicate differences in environmental conditions.</p>
      </Card>
    </div>
  )
}
