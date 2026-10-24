import { useQuery } from '@tanstack/react-query'
import { ClipboardList, Flag, Landmark, Plus, Users } from 'lucide-react'
import { BarList } from '../../components/charts/BarList'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { ErrorState, PageLoader } from '../../components/ui/feedback'
import { PageHeader } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { formatNumber, formatPercent, formatRelative } from '../../lib/format'

export function AdminOverviewPage() {
  useDocumentTitle('Platform overview')
  const overview = useQuery({
    queryKey: ['admin', 'overview'],
    queryFn: () => api.get('/admin/overview').then((response) => response.data),
  })

  if (overview.isLoading) return <PageLoader label="Loading overview" />
  if (overview.isError) return <ErrorState error={overview.error} onRetry={overview.refetch} />

  const data = overview.data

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
