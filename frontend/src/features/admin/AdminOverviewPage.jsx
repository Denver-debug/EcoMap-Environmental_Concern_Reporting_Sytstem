import { useQuery } from '@tanstack/react-query'
import { ClipboardList, Flag, Landmark, Plus, Users } from 'lucide-react'
import { BarList } from '../../components/charts/BarList'
import { Delta } from '../../components/charts/Delta'
import { TrendChart } from '../../components/charts/TrendChart'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { ErrorState, PageLoader } from '../../components/ui/feedback'
import { PageHeader } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { formatDuration, formatNumber, formatPercent, formatRelative } from '../../lib/format'

const ACCOUNT_SERIES = [{ key: 'count', label: 'New accounts', color: 'var(--color-chart-1)' }]

export function AdminOverviewPage() {
  useDocumentTitle('Platform overview')
  const overview = useQuery({
    queryKey: ['admin', 'overview'],
    queryFn: () => api.get('/admin/overview').then((response) => response.data),
  })

  if (overview.isLoading) return <PageLoader label="Loading overview" />
  if (overview.isError) return <ErrorState error={overview.error} onRetry={overview.refetch} />

  const data = overview.data
  const mtd = data.month_to_date
  const rated = data.comparison.filter((row) => row.resolution_rate !== null).sort((a, b) => a.resolution_rate - b.resolution_rate)

  return (
    <div className="space-y-5">
      <PageHeader
        title="Platform overview"
        subtitle="One platform, many MENRO offices. Every municipality is configured through data."
        actions={
          <Button to="/admin/municipalities/new" icon={Plus}>
            Onboard municipality
          </Button>
        }
      />

      <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <StatCard label="Active municipalities" value={`${formatNumber(data.municipalities.active)} / ${formatNumber(data.municipalities.total)}`} icon={Landmark} to="/admin/municipalities" />
        <StatCard label="Accounts" value={formatNumber(data.users.total)} hint={`${formatNumber(data.users.suspended)} suspended`} icon={Users} accent="water" to="/admin/users" />
        <StatCard label="Reports" value={formatNumber(data.reports.total)} hint={`${formatNumber(data.reports.pending_verification)} pending verification`} icon={ClipboardList} accent="sun" />
        <StatCard label="Active challenges" value={formatNumber(data.active_challenges)} icon={Flag} accent="coral" to="/admin/challenges" />
      </div>

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <Card title="Reports over time" description="Submitted, verified, and resolved each month across all municipalities · last 12 months">
          <TrendChart data={data.monthly} />
        </Card>
        <Card title="This month so far" description="Compared with the same days last month">
          <dl className="divide-y divide-line">
            {[
              ['New reports', mtd.submitted, null],
              ['Resolved', mtd.resolved, 'up'],
            ].map(([label, values, better]) => (
              <div key={label} className="flex items-start justify-between gap-3 py-3 first:pt-0">
                <div>
                  <dt className="text-sm text-muted">{label}</dt>
                  <dd className="mt-1">
                    <Delta current={values.current} previous={values.previous} better={better} />
                  </dd>
                </div>
                <dd className="tabular text-2xl font-bold text-ink">{formatNumber(values.current)}</dd>
              </div>
            ))}
            {[
              ['Median time to verify', data.response_times.verification],
              ['Median time to resolve', data.response_times.resolution],
            ].map(([label, times]) => (
              <div key={label} className="flex items-start justify-between gap-3 py-3 last:pb-0">
                <div>
                  <dt className="text-sm text-muted">{label}</dt>
                  <dd className="mt-1 text-xs text-muted">{formatNumber(times.count)} reports · last 12 months</dd>
                </div>
                <dd className="tabular text-2xl font-bold text-ink">{formatDuration(times.median_hours)}</dd>
              </div>
            ))}
          </dl>
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <Card title="New accounts" description="Registrations per month · last 12 months" actions={<CardLink to="/admin/users">Users</CardLink>}>
          <TrendChart data={data.registrations} series={ACCOUNT_SERIES} label="New accounts per month" emptyText="No new accounts in this period." height={180} />
        </Card>
        <Card title="Reports by category" description="Last 12 months, all municipalities">
          <BarList items={data.by_category.map((item) => ({ key: item.id, label: item.name, count: item.count }))} label="Reports by category" perPage={6} />
        </Card>
        <Card title="Resolution rate" description="Resolved share of accepted reports, lowest first · last 12 months">
          <BarList
            items={rated.map((row) => ({ key: row.id, label: row.name, count: Math.round(row.resolution_rate) }))}
            label="Resolution rate by municipality"
            max={100}
            valueSuffix="%"
            perPage={6}
            emptyText="Not enough accepted reports yet."
          />
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)]">
        <Card title="Accounts by role" actions={<CardLink to="/admin/users">Manage users</CardLink>}>
          <BarList items={data.users.by_role.map((role) => ({ key: role.slug, label: role.label, count: role.count }))} label="Accounts by role" />
        </Card>
        <Card title="Recent activity" actions={<CardLink to="/admin/audit">Audit log</CardLink>}>
          <ul className="divide-y divide-line">
            {data.recent_activity.map((entry) => (
              <li key={entry.id} className="flex items-start justify-between gap-3 py-2 text-sm">
                <span className="min-w-0">
                  <span className="block font-mono text-xs text-ink">{entry.action}</span>
                  <span className="block truncate text-xs text-muted">
                    {entry.actor ?? 'System'}
                    {entry.municipality ? ` · ${entry.municipality}` : ''}
                  </span>
                </span>
                <span className="shrink-0 text-xs text-faint">{formatRelative(entry.created_at)}</span>
              </li>
            ))}
          </ul>
        </Card>
      </div>

      <Card title="Municipalities · last 12 months">
        <ResponsiveTable
          caption="Municipality comparison"
          rows={data.comparison}
          rowLink={(row) => `/admin/municipalities/${row.id}`}
          rowLabel={(row) => `Open ${row.name}`}
          columns={[
            {
              key: 'name',
              header: 'Municipality',
              primary: true,
              render: (row) => (
                <span className="flex flex-wrap items-center gap-1.5">
                  {row.name}
                  {!row.is_active && <Badge>Inactive</Badge>}
                  {row.is_demo && <Badge>Demo</Badge>}
                </span>
              ),
            },
            { key: 'office', header: 'Office', render: (row) => row.office ?? '—' },
            { key: 'total', header: 'Reports', render: (row) => formatNumber(row.total) },
            { key: 'pending', header: 'Pending', render: (row) => formatNumber(row.pending_verification) },
            { key: 'resolved', header: 'Resolved', render: (row) => formatNumber(row.resolved) },
            { key: 'rate', header: 'Resolution rate', render: (row) => formatPercent(row.resolution_rate) },
          ]}
        />
      </Card>
    </div>
  )
}
