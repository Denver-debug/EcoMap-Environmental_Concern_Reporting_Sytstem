import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Bell, ClipboardList, Flag, MapPin } from 'lucide-react'
import { Link } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, Notice, Skeleton } from '../../components/ui/feedback'
import { MapLegend } from '../../components/map/MapLegend'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { firstName, formatNumber, formatRelative, greeting } from '../../lib/format'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { gamificationSummaryQuery, mapConfigQuery, reportSummaryQuery } from '../../lib/queries'
import { ChallengeCard } from '../gamification/ChallengeCard'
import { ReportListItem } from '../reports/ReportListItem'
import { coverageLabel } from '../../lib/map'

export function CommunityDashboard() {
  useDocumentTitle('Home')
  const { user } = useAuth()
  const municipality = user?.municipality
  const timeZone = municipality?.timezone

  const summary = useQuery(reportSummaryQuery())
  const points = useQuery(gamificationSummaryQuery())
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
  })
  const notifications = useQuery({
    queryKey: ['notifications', 'list', { per_page: 3 }],
    queryFn: () => api.get('/notifications', { per_page: 3 }).then((response) => response.data),
  })

  const counts = summary.data
  const earnedBadges = (points.data?.badges ?? []).filter((badge) => badge.earned_at)
  const showDemo = user?.is_demo || markers.data?.meta?.contains_demo_data

  return (
    <div className="space-y-5">
      <header>
        <h1 className="text-[1.65rem] leading-tight font-semibold tracking-tight sm:text-3xl">
          {greeting(timeZone)}, {firstName(user?.name)}.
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
          <section className="rounded-[var(--radius-card)] bg-forest-900 p-5 text-white sm:p-6">
            <h2 className="text-xl leading-snug font-semibold text-white sm:text-2xl">
              A cleaner {municipality?.name ?? 'community'} starts with us.
            </h2>
            <p className="mt-2 text-sm text-white/80">See a concern? Help your MENRO team respond.</p>
            <Button to="/app/report" size="lg" className="mt-4 w-full sm:w-auto" iconRight={ArrowRight}>
              Report Environmental Concern
            </Button>
          </section>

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
              to="/app/reports"
            />
            <StatCard
              label="Resolved"
              value={summary.isLoading ? '–' : formatNumber(counts?.resolved)}
              hint="Your local impact"
              to="/app/reports?status=resolved"
            />
          </div>

          <section className="rounded-[var(--radius-card)] bg-forest-900 p-5 text-white">
            <p className="text-sm text-white/80">Your EcoPoints</p>
            <p className="tabular mt-1 text-4xl font-semibold tracking-tight text-white">{points.isLoading ? '–' : formatNumber(points.data?.balance)}</p>
            <p className="mt-2 text-sm text-white/75">
              {counts?.in_review > 0 ? 'Reports in review: no reward until verified.' : 'Points are credited once MENRO verifies a report.'}
            </p>
            <Link to="/app/profile" className="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-200 hover:text-white">
              Points history <ArrowRight aria-hidden="true" className="size-4" />
            </Link>
          </section>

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

          <Card title="Badges" actions={<CardLink to="/app/profile">View all</CardLink>}>
            {earnedBadges.length ? (
              <ul className="flex flex-wrap gap-2">
                {earnedBadges.map((badge) => (
                    <li key={badge.id} className="inline-flex items-center gap-2 rounded-full bg-brand-50 py-1 pr-3 pl-1 text-sm font-semibold text-brand-800 ring-1 ring-brand-200">
                      <span className="inline-flex size-7 items-center justify-center rounded-full bg-white">
                        <DynamicIcon name={badge.icon} className="size-4 text-brand-700" />
                      </span>
                      {badge.name}
                    </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">Get a report verified to earn your first badge.</p>
            )}
          </Card>

          <Card title="Notifications" actions={<CardLink to="/app/notifications">View all</CardLink>}>
            {notifications.data?.length ? (
              <ul className="space-y-3">
                {notifications.data.map((notification) => (
                  <li key={notification.id} className="flex gap-3">
                    <span className="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-700">
                      {notification.kind?.startsWith('concern') ? <MapPin aria-hidden="true" className="size-4" /> : <Bell aria-hidden="true" className="size-4" />}
                    </span>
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
