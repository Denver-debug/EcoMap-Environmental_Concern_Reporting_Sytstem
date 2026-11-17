import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { CalendarDays } from 'lucide-react'
import { Link, useSearchParams } from 'react-router'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, Notice, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { EventCard } from './EventCard'

const SECTIONS = [
  { value: 'upcoming', label: 'Upcoming' },
  { value: 'mine', label: 'My events' },
  { value: 'past', label: 'Past' },
]

const EMPTY = {
  upcoming: 'New clean-ups and tree planting from your MENRO office will appear here.',
  mine: 'Events you register for appear here, with your check-in ticket.',
  past: 'Finished events appear here.',
}

export function EventsPage() {
  useDocumentTitle('Eco events')
  const { user } = useAuth()
  const { features } = useSettings()
  const [params, setParams] = useSearchParams()
  const section = SECTIONS.some((item) => item.value === params.get('tab')) ? params.get('tab') : 'upcoming'
  const page = Number(params.get('page') ?? 1)
  const municipality = user?.municipality
  const timeZone = municipality?.timezone

  const events = useQuery({
    queryKey: ['events', { filter: section, page }],
    queryFn: () => api.get('/events', { filter: section, page, per_page: 12 }),
    enabled: Boolean(municipality) && features.events,
    placeholderData: keepPreviousData,
  })

  if (!features.events) {
    return (
      <div className="space-y-5">
        <PageHeader title="Eco events" />
        <Card>
          <EmptyState icon={CalendarDays} title="Events are not available" description="Your MENRO office has not turned on eco events." />
        </Card>
      </div>
    )
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="Eco events"
        subtitle={
          features.gamification
            ? `Join clean-ups and tree planting${municipality ? ` in ${municipality.name}` : ''}. EcoPoints are credited when MENRO staff scan your ticket at the event.`
            : `Join clean-ups and tree planting${municipality ? ` in ${municipality.name}` : ''} with your MENRO office.`
        }
      />

      {!municipality ? (
        <Notice tone="attention" title="Set your municipality">
          Choose your municipality in your{' '}
          <Link to="/app/profile" className="font-semibold underline">
            profile
          </Link>{' '}
          to see local events.
        </Notice>
      ) : (
        <>
          <Tabs tabs={SECTIONS} value={section} onChange={(value) => setParams({ tab: value }, { replace: true })} label="Event sections" />

          <section aria-label="Events">
            {events.isLoading ? (
              <SkeletonList rows={3} />
            ) : events.isError ? (
              <ErrorState error={events.error} onRetry={events.refetch} />
            ) : events.data?.data?.length ? (
              <>
                <div className={events.isFetching ? 'grid grid-cols-1 gap-4 opacity-70 md:grid-cols-2 xl:grid-cols-3' : 'grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3'}>
                  {events.data.data.map((event) => (
                    <EventCard key={event.id} event={event} to={`/app/events/${event.id}`} timeZone={timeZone} />
                  ))}
                </div>
                <Pagination meta={events.data.meta} onPageChange={(next) => setParams({ tab: section, page: String(next) }, { replace: true })} />
              </>
            ) : (
              <Card>
                <EmptyState icon={CalendarDays} title="Nothing here yet" description={EMPTY[section]} />
              </Card>
            )}
          </section>
        </>
      )}
    </div>
  )
}
