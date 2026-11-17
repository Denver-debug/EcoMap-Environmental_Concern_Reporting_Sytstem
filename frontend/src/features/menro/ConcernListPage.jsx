import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ClipboardList, Download, TriangleAlert } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { Checkbox, FilterSelect } from '../../components/ui/inputs'
import { FilterBar, PageHeader, Pagination, SearchInput } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useAuth } from '../../hooks/useAuth'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { api, apiUrl } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { barangaysQuery, categoriesQuery, staffQuery } from '../../lib/queries'
import { CONCERN_STATUSES } from '../../lib/status'

const PRESETS = {
  all: {
    title: 'Concern management',
    subtitle: 'Search, filter, and open every report in your jurisdiction',
    statuses: CONCERN_STATUSES,
    defaultStatus: '',
    sort: 'newest',
  },
  verification: {
    title: 'Verification queue',
    subtitle: 'New reports waiting for review, oldest first',
    statuses: CONCERN_STATUSES.filter((status) => ['submitted', 'under_verification'].includes(status.value)),
    defaultStatus: 'submitted,under_verification',
    sort: 'oldest',
  },
  response: {
    title: 'Response & resolution',
    subtitle: 'Verified and assigned reports moving toward resolution',
    statuses: CONCERN_STATUSES.filter((status) => ['verified', 'assigned', 'in_progress'].includes(status.value)),
    defaultStatus: 'verified,assigned,in_progress',
    sort: 'oldest',
  },
}

export function ConcernListPage({ preset = 'all' }) {
  const config = PRESETS[preset]
  useDocumentTitle(config.title)
  const { can } = useAuth()
  const { municipality } = useStaffMunicipality()
  const [params, setParams] = useSearchParams()

  const filters = {
    status: params.get('status') ?? config.defaultStatus,
    category_id: params.get('category_id') ?? '',
    barangay_id: params.get('barangay_id') ?? '',
    assigned_to: params.get('assigned_to') ?? '',
    priority: params.get('priority') ?? '',
    from: params.get('from') ?? '',
    to: params.get('to') ?? '',
    attention: params.get('attention') === '1',
    search: params.get('search') ?? '',
    page: Number(params.get('page') ?? 1),
  }
  const search = useDebouncedValue(filters.search)
  const { pagination } = useSettings()

  const query = {
    municipality_id: municipality?.id,
    status: filters.status || undefined,
    category_id: filters.category_id || undefined,
    barangay_id: filters.barangay_id || undefined,
    assigned_to: filters.assigned_to || undefined,
    priority: filters.priority || undefined,
    from: filters.from || undefined,
    to: filters.to || undefined,
    attention: filters.attention || undefined,
    search: search || undefined,
    sort: config.sort,
    page: filters.page,
    per_page: pagination.per_page,
  }

  const concerns = useQuery({
    queryKey: ['menro', 'concerns', query],
    queryFn: ({ signal }) => api.get('/menro/concerns', query, { signal }),
    enabled: Boolean(municipality?.id),
    placeholderData: keepPreviousData,
  })
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(municipality?.id))
  const staff = useQuery({ ...staffQuery(municipality?.id), enabled: Boolean(municipality?.id) && can('manage_office') })

  function update(next) {
    const merged = { ...filters, page: 1, ...next }
    const entries = Object.entries(merged).filter(([key, value]) => {
      if (key === 'page') return value > 1
      if (key === 'status') return value !== config.defaultStatus
      return value !== '' && value !== false
    })
    setParams(Object.fromEntries(entries.map(([key, value]) => [key, value === true ? '1' : String(value)])), { replace: true })
  }

  const rows = concerns.data?.data ?? []
  const timeZone = municipality?.timezone
  const hasFilters = ['category_id', 'barangay_id', 'assigned_to', 'priority', 'from', 'to', 'search'].some((key) => filters[key]) || filters.attention || filters.status !== config.defaultStatus

  return (
    <div className="space-y-4">
      <div className="space-y-1">
        <DemoBanner show={rows.some((row) => row.is_demo)} scope={municipality ? `${municipality.name} only` : undefined} />
        <PageHeader
          title={config.title}
          subtitle={config.subtitle}
          actions={
            can('manage_office') && (
              <Button
                variant="secondary"
                icon={Download}
                href={apiUrl('/menro/analytics/export', { ...query, page: undefined, per_page: undefined, sort: undefined, attention: undefined })}
              >
                Export CSV
              </Button>
            )
          }
        />
      </div>

      <FilterBar
        activeCount={['category_id', 'barangay_id', 'assigned_to', 'priority', 'from', 'to', 'search'].filter((key) => filters[key]).length + (filters.attention ? 1 : 0) + (filters.status !== config.defaultStatus ? 1 : 0)}
        actions={
          hasFilters && (
            <Button variant="ghost" size="sm" onClick={() => setParams({}, { replace: true })}>
              Clear filters
            </Button>
          )
        }
      >
        <SearchInput label="Search" value={filters.search} onChange={(value) => update({ search: value })} placeholder="Reference or description" className="min-[480px]:col-span-2" />
        <FilterSelect
          label="Status"
          value={filters.status}
          onChange={(event) => update({ status: event.target.value })}
          options={[
            { value: config.defaultStatus, label: preset === 'all' ? 'All statuses' : 'All in this queue' },
            ...config.statuses.map((status) => ({ value: status.value, label: status.label })),
          ]}
        />
        <FilterSelect
          label="Category"
          value={filters.category_id}
          onChange={(event) => update({ category_id: event.target.value })}
          options={[{ value: '', label: 'All categories' }, ...(categories.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
        />
        <FilterSelect
          label="Barangay"
          value={filters.barangay_id}
          onChange={(event) => update({ barangay_id: event.target.value })}
          options={[{ value: '', label: 'All barangays' }, ...(barangays.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
        />
        {can('manage_office') && (
          <FilterSelect
            label="Assigned staff"
            value={filters.assigned_to}
            onChange={(event) => update({ assigned_to: event.target.value })}
            options={[
              { value: '', label: 'Anyone' },
              { value: 'unassigned', label: 'Unassigned' },
              ...(staff.data ?? []).map((member) => ({ value: String(member.id), label: member.name })),
            ]}
          />
        )}
        <FilterSelect
          label="Priority"
          value={filters.priority}
          onChange={(event) => update({ priority: event.target.value })}
          options={[
            { value: '', label: 'Any priority' },
            { value: 'high', label: 'High' },
            { value: 'normal', label: 'Normal' },
          ]}
        />
        <label className="min-w-0 text-xs font-medium text-muted">
          From
          <input type="date" value={filters.from} onChange={(event) => update({ from: event.target.value })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
        </label>
        <label className="min-w-0 text-xs font-medium text-muted">
          To
          <input type="date" value={filters.to} onChange={(event) => update({ to: event.target.value })} className="mt-1 block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface px-3 text-sm text-ink" />
        </label>
        <div className="flex items-end">
          <Checkbox label="Needs attention" checked={filters.attention} onChange={(event) => update({ attention: event.target.checked })} />
        </div>
      </FilterBar>

      <Card bodyClassName="p-3 sm:p-4">
        <p className="tabular mb-3 text-sm text-muted" aria-live="polite">
          {concerns.isFetching && !concerns.isLoading ? 'Updating…' : `${formatNumber(concerns.data?.meta?.total ?? 0)} reports`}
        </p>
        {concerns.isLoading ? (
          <SkeletonList rows={6} />
        ) : concerns.isError ? (
          <ErrorState error={concerns.error} onRetry={concerns.refetch} />
        ) : rows.length ? (
          <div className={concerns.isFetching ? 'opacity-70 transition-opacity' : undefined}>
            <ResponsiveTable
              caption={config.title}
              rows={rows}
              rowLink={(row) => `/menro/concerns/${row.id}`}
              rowLabel={(row) => `Open ${row.reference}`}
              columns={[
                {
                  key: 'reference',
                  header: 'Report',
                  primary: true,
                  render: (row) => (
                    <span className="block min-w-0">
                      <span className="flex flex-wrap items-center gap-1.5">
                        <span className="font-mono text-sm">{row.reference}</span>
                        {row.priority === 'high' && (
                          <Badge tone="attention">
                            <TriangleAlert aria-hidden="true" className="mr-0.5 inline size-3" />
                            High
                          </Badge>
                        )}
                      </span>
                      <span className="block text-sm font-normal text-ink-soft">{row.category?.name}</span>
                    </span>
                  ),
                },
                { key: 'barangay', header: 'Barangay', render: (row) => row.barangay?.name ?? '—' },
                { key: 'submitted', header: 'Submitted', render: (row) => formatDateTime(row.submitted_at, timeZone) },
                { key: 'reporter', header: 'Reporter', render: (row) => row.reporter?.name ?? '—', hideOnMobile: true },
                { key: 'assignee', header: 'Assigned staff', render: (row) => row.assignee?.name ?? 'Unassigned' },
                { key: 'status', header: 'Status', render: (row) => <StatusBadge status={row.status} /> },
              ]}
            />
            <Pagination meta={concerns.data.meta} onPageChange={(page) => update({ page })} />
          </div>
        ) : (
          <EmptyState
            icon={ClipboardList}
            title={hasFilters ? 'No reports match these filters' : 'No reports here'}
            description={preset === 'verification' ? 'Every report has been reviewed.' : 'Reports will appear here as residents submit them.'}
          />
        )}
      </Card>
    </div>
  )
}
