import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { CalendarDays, Plus } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useAuth } from '../../hooks/useAuth'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { eventSchedule } from '../../lib/events'
import { formatNumber } from '../../lib/format'
import { EventStatusBadge } from './EventCard'

/** Each tab is a set of API filters; upcoming lists the soonest first. */
const TABS = [
  { value: 'upcoming', label: 'Upcoming', query: { when: 'upcoming', status: 'published', sort: 'startsAt' } },
  { value: 'drafts', label: 'Drafts', query: { status: 'draft', sort: 'startsAt' } },
  { value: 'past', label: 'Past', query: { when: 'past', status: 'published' } },
  { value: 'cancelled', label: 'Cancelled', query: { status: 'cancelled' } },
  { value: 'all', label: 'All', query: {} },
]

export function EventManageListPage({ basePath }) {
  useDocumentTitle('Eco events')
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const tab = TABS.find((item) => item.value === params.get('tab')) ?? TABS[0]
  const search = params.get('search') ?? ''
  const page = Number(params.get('page') ?? 1)
  const term = useDebouncedValue(search)
  const canCreate = Boolean(user?.abilities?.manage_events)

  const query = { ...tab.query, search: term || undefined, page, per_page: 15 }
  const events = useQuery({
    queryKey: ['manage', 'events', query],
    queryFn: () => api.get('/manage/events', query),
    placeholderData: keepPreviousData,
  })

  const update = (next) => {
    const merged = { tab: tab.value, search, page: 1, ...next }
    setParams(
      Object.fromEntries(
        Object.entries(merged)
          .filter(([key, value]) => value && !(key === 'page' && value === 1) && !(key === 'tab' && value === 'upcoming'))
          .map(([key, value]) => [key, String(value)]),
      ),
      { replace: true },
    )
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="Eco events"
        subtitle="Clean-ups, tree planting, and seminars residents register for. Staff scan tickets at the event to record attendance."
        actions={
          canCreate && (
            <Button to={`${basePath}/new`} icon={Plus}>
              New event
            </Button>
          )
        }
      />

      <Tabs tabs={TABS} value={tab.value} onChange={(value) => update({ tab: value })} label="Event lists" />

      <Card bodyClassName="p-3 sm:p-4">
        <SearchInput label="Search events" value={search} onChange={(value) => update({ search: value })} placeholder="Title or place" className="mb-3 max-w-sm" />
        {events.isLoading ? (
          <SkeletonList rows={4} />
        ) : events.isError ? (
          <ErrorState error={events.error} onRetry={events.refetch} />
        ) : events.data?.data?.length ? (
          <div className={events.isFetching ? 'opacity-70' : undefined}>
            <ResponsiveTable
              caption="Eco events"
              rows={events.data.data}
              rowLink={(row) => `${basePath}/${row.id}`}
              rowLabel={(row) => `Open ${row.title}`}
              columns={[
                {
                  key: 'title',
                  header: 'Event',
                  primary: true,
                  render: (row) => (
                    <span className="block min-w-0">
                      <span className="block break-words">{row.title}</span>
                      <span className="mt-0.5 flex flex-wrap gap-1.5 text-xs font-normal text-muted">
                        {row.type.label}
                        {row.municipality && user?.abilities?.manage_platform ? ` · ${row.municipality.name}` : ''}
                        {row.is_demo && <Badge>Demo</Badge>}
                      </span>
                    </span>
                  ),
                },
                {
                  key: 'status',
                  header: 'Status',
                  render: (row) => (row.status.value === 'published' ? <EventStatusBadge event={row} /> : <StatusBadge status={row.status} />),
                },
                { key: 'when', header: 'When', render: (row) => eventSchedule(row.starts_at, row.ends_at, row.municipality?.timezone) },
                { key: 'place', header: 'Place', hideOnMobile: true, render: (row) => row.location_name },
                {
                  key: 'registered',
                  header: 'Registered',
                  render: (row) => `${formatNumber(row.registrations_count ?? 0)}${row.capacity ? ` / ${formatNumber(row.capacity)}` : ''} · ${formatNumber(row.attended_count ?? 0)} attended`,
                },
                { key: 'points', header: 'Points', render: (row) => (row.points ? `+${formatNumber(row.points)}` : '—') },
              ]}
            />
            <Pagination meta={events.data.meta} onPageChange={(next) => update({ page: next })} />
          </div>
        ) : (
          <EmptyState
            icon={CalendarDays}
            title="No events here"
            description="Plan a clean-up or tree planting so residents can join and be recognized for showing up."
            action={canCreate && <Button to={`${basePath}/new`}>New event</Button>}
          />
        )}
      </Card>
    </div>
  )
}
