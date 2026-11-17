import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ScrollText } from 'lucide-react'
import { useState } from 'react'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { FilterBar, PageHeader, Pagination } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import { municipalitiesQuery } from '../../lib/queries'

const ACTION_GROUPS = [
  { value: '', label: 'All actions' },
  { value: 'concern.', label: 'Reports' },
  { value: 'challenge.', label: 'Challenges' },
  { value: 'event.', label: 'Eco events' },
  { value: 'points.', label: 'EcoPoints' },
  { value: 'badge.', label: 'Badges' },
  { value: 'role.', label: 'Roles' },
  { value: 'user.', label: 'Accounts' },
  { value: 'municipality.', label: 'Municipalities' },
  { value: 'barangay.', label: 'Barangays' },
]

function describeProperties(properties) {
  if (!properties) return null
  return Object.entries(properties)
    .map(([key, value]) => `${key.replaceAll('_', ' ')}: ${Array.isArray(value) ? value.join(', ') : typeof value === 'object' && value !== null ? JSON.stringify(value) : String(value)}`)
    .join(' · ')
}

export function AuditLogPage() {
  useDocumentTitle('Audit log')
  const [filters, setFilters] = useState({ action: '', municipality_id: '', from: '', to: '', page: 1 })
  const municipalities = useQuery(municipalitiesQuery())
  const { pagination } = useSettings()

  const query = { ...filters, action: filters.action || undefined, municipality_id: filters.municipality_id || undefined, from: filters.from || undefined, to: filters.to || undefined, per_page: pagination.per_page }
  const logs = useQuery({
    queryKey: ['admin', 'activity-logs', query],
    queryFn: () => api.get('/admin/activity-logs', query),
    placeholderData: keepPreviousData,
  })

  return (
    <div className="space-y-5">
      <PageHeader title="Audit log" subtitle="Append-only record of important actions. Entries cannot be edited or deleted." />
      <FilterBar>
        <FilterSelect label="Action" value={filters.action} onChange={(event) => setFilters({ ...filters, action: event.target.value, page: 1 })} options={ACTION_GROUPS} />
        <FilterSelect
          label="Municipality"
          value={filters.municipality_id}
          onChange={(event) => setFilters({ ...filters, municipality_id: event.target.value, page: 1 })}
          options={[{ value: '', label: 'All municipalities' }, ...(municipalities.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
        />
        <label className="min-w-0 text-xs font-medium text-muted">
          From
          <input type="date" value={filters.from} onChange={(event) => setFilters({ ...filters, from: event.target.value, page: 1 })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
        </label>
        <label className="min-w-0 text-xs font-medium text-muted">
          To
          <input type="date" value={filters.to} onChange={(event) => setFilters({ ...filters, to: event.target.value, page: 1 })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
        </label>
      </FilterBar>

      <Card bodyClassName="p-3 sm:p-4">
        {logs.isLoading ? (
          <SkeletonList rows={8} />
        ) : logs.isError ? (
          <ErrorState error={logs.error} onRetry={logs.refetch} />
        ) : logs.data?.data?.length ? (
          <>
            <ol className={`divide-y divide-line ${logs.isFetching ? 'opacity-70' : ''}`}>
              {logs.data.data.map((log) => (
                <li key={log.id} className="grid grid-cols-1 gap-1 py-3 sm:grid-cols-[11rem_minmax(0,1fr)] sm:gap-4">
                  <p className="text-xs text-muted">{formatDateTime(log.created_at, undefined, { withYear: true })}</p>
                  <div className="min-w-0">
                    <p className="text-sm">
                      <span className="font-mono text-xs font-semibold text-ink">{log.action}</span>
                      <span className="text-muted">
                        {' '}
                        by {log.actor?.name ?? 'System'}
                        {log.municipality ? ` · ${log.municipality.name}` : ''}
                        {log.subject_type ? ` · ${log.subject_type} #${log.subject_id}` : ''}
                      </span>
                    </p>
                    {log.properties && <p className="mt-0.5 text-xs break-words text-ink-soft">{describeProperties(log.properties)}</p>}
                    {log.ip_address && <p className="text-[11px] text-faint">IP {log.ip_address}</p>}
                  </div>
                </li>
              ))}
            </ol>
            <Pagination meta={logs.data.meta} onPageChange={(page) => setFilters({ ...filters, page })} />
          </>
        ) : (
          <EmptyState icon={ScrollText} title="No entries" description="No activity matches these filters." />
        )}
      </Card>
    </div>
  )
}
