import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Bell, CalendarDays, Camera, CircleCheck, ClipboardList, Flag, Images, Landmark, Leaf, MapPin, Trophy } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, Notice, Skeleton } from '../../components/ui/feedback'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { firstName, formatNumber, formatRelative, greeting } from '../../lib/format'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { Scenery } from '../../components/ui/Scenery'
import { gamificationSummaryQuery, mapConfigQuery, reportSummaryQuery } from '../../lib/queries'
import { EventCard } from '../events/EventCard'
import { ChallengeCard } from '../gamification/ChallengeCard'
import { GalleryCard } from '../gallery/GalleryCard'
import { PointsPanel } from '../gamification/PointsPanel'
import { PetDashboardCard } from '../pets/PetDashboardCard'
import { useRewardMoments } from '../gamification/useRewardMoments'
import { ReportListItem } from '../reports/ReportListItem'
import { coverageLabel } from '../../lib/map'

export function CommunityDashboard() {
  useDocumentTitle('Home')
  const { user } = useAuth()
  const municipality = user?.municipality
  const timeZone = municipality?.timezone

  const summary = useQuery(reportSummaryQuery())
  const { features } = useSettings()
  const points = useQuery({ ...gamificationSummaryQuery(), enabled: features.gamification })
  const recent = useQuery({
    queryKey: ['reports', 'list', { per_page: 4 }],
    queryFn: () => api.get('/reports', { per_page: 4 }),
  })
  const config = useQuery(mapConfigQuery(municipality?.id))
  const markers = useQuery({
    queryKey: ['map', 'community', municipality?.id, {}],
    queryFn: () => api.get('/map/concerns', { municipality_id: municipality.id }),
    enabled: Boolean(municipality?.id),
  })
  const challenges = useQuery({
    queryKey: ['challenges', { filter: 'active', per_page: 2 }],
    queryFn: () => api.get('/challenges', { filter: 'active', per_page: 2 }).then((response) => response.data),
    enabled: features.challenges,
  })
  const events = useQuery({
    queryKey: ['events', { filter: 'upcoming', per_page: 2 }],
    queryFn: () => api.get('/events', { filter: 'upcoming', per_page: 2 }).then((response) => response.data),
    enabled: features.events && Boolean(municipality),
  })
  const gallery = useQuery({
    queryKey: ['gallery', 'list', { view: 'all', per_page: 4 }],
    queryFn: () => api.get('/gallery', { per_page: 4 }).then((response) => response.data),
    enabled: features.gallery && Boolean(municipality),
  })
  const barangays = useQuery({
    queryKey: ['barangays', 'ranking', municipality?.id, 'month'],
    queryFn: () => api.get('/barangays', { period: 'month' }).then((response) => response.data),
    enabled: features.gamification && Boolean(municipality),
  })
  const notifications = useQuery({
    queryKey: ['notifications', 'list', { per_page: 3 }],
    queryFn: () => api.get('/notifications', { per_page: 3 }).then((response) => response.data),
  })

  const counts = summary.data
  const earnedBadges = (points.data?.badges ?? []).filter((badge) => badge.earned_at)
  const showDemo = user?.is_demo || markers.data?.meta?.contains_demo_data
  const represented = user?.represented_barangays ?? []
  const myBarangay = barangays.data?.barangays?.find((row) => row.represented) ?? barangays.data?.barangays?.find((row) => row.is_mine)
  useRewardMoments(points.data)

  return (
    <div className="space-y-5">
      <header>
        <h1 className="text-[1.65rem] leading-tight font-bold tracking-tight sm:text-3xl">
          {greeting(timeZone)}, <span className="text-gradient">{firstName(user?.name)}</span>.
        </h1>
        <p className="mt-1 text-sm text-muted">{municipality ? `${municipality.name} · Community` : 'Community member'}</p>
        <DemoBanner show={showDemo} className="mt-1" />
      </header>

      {!municipality && (
        <Notice tone="attention" title="Set your municipality">
          Choose your municipality and barangay in your <Link to="/app/profile" className="font-semibold underline">profile</Link> to see local
          maps and challenges.
        </Notice>
      )}

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <section className="surface-hero rounded-[var(--radius-card)] p-5 shadow-[var(--shadow-raised)] sm:p-7">
            <Scenery className="absolute inset-y-0 right-0 -z-10 hidden h-full w-[58%] sm:block" />
            <div className="max-w-sm">
              <p className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-semibold text-white ring-1 ring-white/25">
                <Leaf aria-hidden="true" className="size-3.5" />
                Community action
              </p>
              <h2 className="mt-3 text-xl leading-snug font-bold text-white sm:text-2xl">
                A cleaner {municipality?.name ?? 'community'} starts with us.
              </h2>
              <p className="mt-2 text-sm text-white/90">See a concern? Help your MENRO team respond.</p>
              <Button to="/app/report" variant="white" size="lg" className="mt-5 w-full sm:w-auto" iconRight={ArrowRight}>
                Report Environmental Concern
              </Button>
            </div>
          </section>

          {features.events && municipality && (
            <Card
              title="Upcoming eco events"
              description={features.gamification ? 'Join in and earn EcoPoints when MENRO checks you in' : 'Clean-ups and tree planting near you'}
              actions={<CardLink to="/app/events">All events</CardLink>}
            >
              {events.isLoading ? (
                <Skeleton className="h-24 w-full" />
              ) : events.data?.length ? (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  {events.data.map((event) => (
                    <EventCard key={event.id} event={event} to={`/app/events/${event.id}`} timeZone={timeZone} />
                  ))}
                </div>
              ) : (
                <EmptyState icon={CalendarDays} title="No events planned yet" description="Clean-ups and tree planting from your MENRO office will appear here." className="py-6" />
              )}
            </Card>
          )}

          {features.gallery && municipality && (
            <Card
              title="Community gallery"
              description="Clean-ups and contest photos from your neighbours"
              actions={<CardLink to="/app/gallery">Open gallery</CardLink>}
            >
              {gallery.isLoading ? (
                <Skeleton className="h-40 w-full" />
              ) : gallery.data?.length ? (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  {gallery.data.map((post) => (
                    <GalleryCard key={post.id} post={post} to={`/app/gallery/${post.id}`} />
                  ))}
                </div>
              ) : (
                <EmptyState
                  icon={Images}
                  title="Be the first to share a clean-up"
                  description="Cleaned a spot? Share before and after photos; approved clean-ups earn EcoPoints."
                  action={<Button to="/app/gallery/new" size="sm" icon={Camera}>Share a clean-up</Button>}
                  className="py-6"
                />
              )}
            </Card>
          )}

          {municipality && (
            <Card
              title="Concerns near you"
              description="Verified reports and your own submissions"
              actions={<CardLink to="/app/map">Open map</CardLink>}
            >
              {config.isLoading ? (
                <Skeleton className="h-60 w-full" />
              ) : (
                <MunicipalityMap
                  config={config.data}
                  markers={markers.data?.data ?? []}
                  cluster
                  interactive={false}
                  className="h-56 sm:h-64"
                  label={coverageLabel(config.data)}
                />
              )}
              <MapLegend config={config.data} demo={showDemo} />
            </Card>
          )}

          <Card title="My recent reports" actions={<CardLink to="/app/reports">All reports</CardLink>} bodyClassName="px-2 pb-2 sm:px-3 sm:pb-3">
            {recent.isLoading ? (
              <div className="space-y-2 p-2">
                <Skeleton className="h-16" />
                <Skeleton className="h-16" />
              </div>
            ) : recent.data?.data?.length ? (
              <ul className="divide-y divide-line">
                {recent.data.data.map((report) => (
                  <li key={report.id}>
                    <ReportListItem report={report} to={`/app/reports/${report.id}`} timeZone={timeZone} />
                  </li>
                ))}
              </ul>
            ) : (
              <EmptyState
                icon={ClipboardList}
                title="No reports yet"
                description="Your submitted concerns and their progress will appear here."
                action={<Button to="/app/report" size="sm">Report a concern</Button>}
              />
            )}
          </Card>
        </div>

        <div className="min-w-0 space-y-5">
          <div className="grid grid-cols-2 gap-3 sm:gap-4">
            <StatCard
              label="My reports"
              value={summary.isLoading ? '–' : formatNumber(counts?.total)}
              hint={counts ? `${formatNumber(counts.in_review)} in review` : ' '}
              icon={ClipboardList}
              accent="water"
              to="/app/reports"
            />
            <StatCard
              label="Resolved"
              value={summary.isLoading ? '–' : formatNumber(counts?.resolved)}
              hint="Your local impact"
              icon={CircleCheck}
              to="/app/reports?status=resolved"
            />
          </div>

          {features.gamification && (
            <PointsPanel balance={points.data?.balance} level={points.data?.level} loading={points.isLoading} linkTo="/app/rewards" linkLabel="Redeem rewards">
              {counts?.in_review > 0 ? 'Reports in review: no reward until verified.' : 'Points are credited once MENRO verifies a report.'}
            </PointsPanel>
          )}

          <PetDashboardCard />

          {features.gamification && myBarangay && (
            <Card
              title={represented.length ? 'Your barangay account' : 'Your barangay'}
              actions={<CardLink to="/app/barangays">All barangays</CardLink>}
            >
              <Link to={`/app/barangays/${myBarangay.barangay_id}`} className="group flex items-center gap-3">
                <span className="palette-light inline-flex size-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-water-300 to-lagoon-500 text-white shadow-sm">
                  <Landmark aria-hidden="true" className="size-6" />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold text-ink group-hover:text-brand-700">Barangay {myBarangay.name}</span>
                  <span className="block text-sm text-muted">
                    {myBarangay.score > 0 ? `#${myBarangay.rank} this month · ${formatNumber(myBarangay.score)} eco score` : 'No eco score yet this month'}
                  </span>
                </span>
                {myBarangay.wins > 0 && (
                  <span className="palette-light inline-flex items-center gap-1 rounded-full bg-sun-100 px-2 py-1 text-xs font-bold text-sun-900">
                    <Trophy aria-hidden="true" className="size-3.5" />
                    {myBarangay.wins}
                  </span>
                )}
              </Link>
              {represented.length > 0 && features.gallery && (
                <div className="mt-4 grid grid-cols-2 gap-2">
                  <Button to="/app/gallery/new" size="sm" variant="secondary" icon={Camera}>
                    Post a clean-up
                  </Button>
                  <Button to="/app/gallery/new?kind=contest_entry" size="sm" variant="secondary" icon={Trophy}>
                    Enter a contest
                  </Button>
                </div>
              )}
            </Card>
          )}

          {features.challenges && (
            <Card title="Active missions" actions={<CardLink to="/app/missions">All missions</CardLink>}>
              {challenges.data?.length ? (
                <div className="space-y-3">
                  {challenges.data.map((challenge) => (
                    <ChallengeCard key={challenge.id} challenge={challenge} to={`/app/missions/${challenge.id}`} timeZone={timeZone} />
                  ))}
                </div>
              ) : (
                <EmptyState icon={Flag} title="No active missions" description="New challenges from your MENRO office will appear here." className="py-6" />
              )}
            </Card>
          )}

          {features.gamification && (
            <Card title="Badges" actions={<CardLink to="/app/profile">View all</CardLink>}>
              {earnedBadges.length ? (
                <ul className="flex flex-wrap gap-2">
                  {earnedBadges.map((badge) => (
                      <li
                        key={badge.id}
                        className="group inline-flex items-center gap-2 rounded-full bg-sun-50 py-1 pr-3 pl-1 text-sm font-semibold text-sun-900 ring-1 ring-sun-200 transition-transform duration-200 hover:-translate-y-0.5"
                      >
                        <span className="inline-flex size-7 items-center justify-center rounded-full bg-gradient-to-br from-sun-200 to-sun-400 shadow-sm transition-transform duration-300 group-hover:rotate-12">
                          <DynamicIcon name={badge.icon} className="size-4 text-sun-900" />
                        </span>
                        {badge.name}
                      </li>
                  ))}
                </ul>
              ) : (
                <p className="text-sm text-muted">Get a report verified, join an eco event, or share a clean-up to earn your first badge.</p>
              )}
            </Card>
          )}

          <Card title="Notifications" actions={<CardLink to="/app/notifications">View all</CardLink>}>
            {notifications.data?.length ? (
              <ul className="space-y-3">
                {notifications.data.map((notification) => (
                  <li key={notification.id} className="flex gap-3">
                    {notification.kind?.startsWith('concern') ? (
                      <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-water-50 text-water-600">
                        <MapPin aria-hidden="true" className="size-4" />
                      </span>
                    ) : notification.kind?.startsWith('event') ? (
                      <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-700">
                        <CalendarDays aria-hidden="true" className="size-4" />
                      </span>
                    ) : (
                      <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-sun-100 text-sun-700">
                        <Bell aria-hidden="true" className="size-4" />
                      </span>
                    )}
                    <div className="min-w-0">
                      <Link to={notification.link ?? '/app/notifications'} className="block truncate text-sm font-semibold text-ink hover:text-brand-700">
                        {notification.title}
                      </Link>
                      <p className="line-clamp-2 text-xs text-muted">{notification.body}</p>
                      <p className="text-[11px] text-faint">{formatRelative(notification.created_at)}</p>
                    </div>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">You are all caught up.</p>
            )}
          </Card>
        </div>
      </div>
    </div>
  )
}
