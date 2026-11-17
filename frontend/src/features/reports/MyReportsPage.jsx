import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ClipboardList, Plus } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { reportSummaryQuery } from '../../lib/queries'
import { ReportListItem } from './ReportListItem'

const FILTERS = {
  all: { label: 'All', status: undefined, count: 'total' },
  review: { label: 'In review', status: 'submitted,under_verification', count: 'in_review' },
  response: { label: 'In response', status: 'verified,assigned,in_progress', count: 'in_response' },
  resolved: { label: 'Resolved', status: 'resolved', count: 'resolved' },
  closed: { label: 'Not accepted', status: 'rejected,duplicate', count: 'not_accepted' },
}

export function MyReportsPage() {
  useDocumentTitle('My reports')
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const filter = Object.keys(FILTERS).find((key) => FILTERS[key].status === params.get('status')) ?? params.get('filter') ?? 'all'
  const page = Number(params.get('page') ?? 1)
  const search = params.get('search') ?? ''
  const debouncedSearch = useDebouncedValue(search)

  const summary = useQuery(reportSummaryQuery())
  const query = { status: FILTERS[filter]?.status, search: debouncedSearch || undefined, page, per_page: 10 }
  const reports = useQuery({
    queryKey: ['reports', 'list', query],
    queryFn: ({ signal }) => api.get('/reports', query, { signal }),
    placeholderData: keepPreviousData,
  })

  function update(next) {
    const merged = { filter, search, page: 1, ...next }
    const entries = Object.entries(merged).filter(([key, value]) => value && !(key === 'filter' && value === 'all') && !(key === 'page' && value === 1))
    setParams(Object.fromEntries(entries), { replace: true })
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="My reports"
        subtitle="Every concern you submitted and where it stands"
        actions={
          <Button to="/app/report" icon={Plus}>
            New report
          </Button>
        }
      />

      <Tabs
        tabs={Object.entries(FILTERS).map(([value, item]) => ({ value, label: item.label, count: summary.data?.[item.count] }))}
        value={filter}
        onChange={(value) => update({ filter: value })}
        label="Report status"
      />

      <Card bodyClassName="p-3 sm:p-4">
        <SearchInput value={search} onChange={(value) => update({ search: value })} label="Search reports" placeholder="Reference, description, or place" className="mb-3 max-w-md" />

        {reports.isLoading ? (
          <SkeletonList rows={4} />
        ) : reports.isError ? (
          <ErrorState error={reports.error} onRetry={reports.refetch} />
        ) : reports.data?.data?.length ? (
          <>
            <ul className={`divide-y divide-line ${reports.isFetching ? 'opacity-70' : ''}`}>
              {reports.data.data.map((report) => (
                <li key={report.id}>
                  <ReportListItem report={report} to={`/app/reports/${report.id}`} timeZone={user?.municipality?.timezone} />
                </li>
              ))}
            </ul>
            <Pagination meta={reports.data.meta} onPageChange={(next) => update({ page: next })} />
          </>
        ) : (
          <EmptyState
            icon={ClipboardList}
            title={search || filter !== 'all' ? 'No reports match' : 'No reports yet'}
            description={search || filter !== 'all' ? 'Try another filter or search term.' : 'When you report a concern, you can follow every step here.'}
            action={!search && filter === 'all' ? <Button to="/app/report">Report a concern</Button> : undefined}
          />
        )}
      </Card>
    </div>
  )
}
