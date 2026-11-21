import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Flag } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { Card, CardLink } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { gamificationSummaryQuery } from '../../lib/queries'
import { BadgeGrid } from './BadgeGrid'
import { ChallengeCard } from './ChallengeCard'
import { LeaderboardPanel } from './LeaderboardPanel'

const SECTIONS = [
  { value: 'active', label: 'Active', feature: 'challenges' },
  { value: 'upcoming', label: 'Upcoming', feature: 'challenges' },
  { value: 'mine', label: 'Joined', feature: 'challenges' },
  { value: 'completed', label: 'Completed', feature: 'challenges' },
  { value: 'leaderboard', label: 'Leaderboard', feature: 'gamification' },
  { value: 'badges', label: 'Badges', feature: 'gamification' },
]

export function MissionsPage() {
  useDocumentTitle('Missions')
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const { features } = useSettings()
  const sections = SECTIONS.filter((item) => features[item.feature])
  const section = sections.some((item) => item.value === params.get('tab')) ? params.get('tab') : sections[0]?.value
  const page = Number(params.get('page') ?? 1)
  const isChallengeList = Boolean(section) && !['leaderboard', 'badges'].includes(section)
  const timeZone = user?.municipality?.timezone

  const challenges = useQuery({
    queryKey: ['challenges', { filter: section, page }],
    queryFn: () => api.get('/challenges', { filter: section, page, per_page: 9 }),
    enabled: isChallengeList,
    placeholderData: keepPreviousData,
  })
  const summary = useQuery({ ...gamificationSummaryQuery(), enabled: section === 'badges' })

  if (!sections.length) {
    return (
      <div className="space-y-5">
        <PageHeader title="Missions & challenges" />
        <Card>
          <EmptyState icon={Flag} title="Missions are not available" description="Your MENRO office has not turned on missions or rewards." />
        </Card>
      </div>
    )
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="Missions & challenges"
        subtitle={features.gamification ? 'Report, clean up, join events, and enter photo contests to earn EcoPoints' : 'Help your community with challenges from your MENRO office'}
      />

      <Tabs tabs={sections} value={section} onChange={(value) => setParams({ tab: value }, { replace: true })} label="Mission sections" />

      {isChallengeList && (
        <section aria-label="Challenges">
          {challenges.isLoading ? (
            <SkeletonList rows={3} />
          ) : challenges.isError ? (
            <ErrorState error={challenges.error} onRetry={challenges.refetch} />
          ) : challenges.data?.data?.length ? (
            <>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {challenges.data.data.map((challenge) => (
                  <ChallengeCard key={challenge.id} challenge={challenge} to={`/app/missions/${challenge.id}`} timeZone={timeZone} />
                ))}
              </div>
              <Pagination meta={challenges.data.meta} onPageChange={(next) => setParams({ tab: section, page: String(next) }, { replace: true })} />
            </>
          ) : (
            <Card>
              <EmptyState
                icon={Flag}
                title="Nothing here yet"
                description={section === 'mine' ? 'Challenges you join or contribute to appear here.' : 'Check back for new challenges from your MENRO office.'}
              />
            </Card>
          )}
        </section>
      )}

      {section === 'leaderboard' && (
        <Card
          title={`Leaderboard${user?.municipality ? ` · ${user.municipality.name}` : ''}`}
          description="Points come only from activity MENRO verifies: reports, clean-ups, events, and challenges."
          actions={<CardLink to="/app/barangays">Barangay standings</CardLink>}
        >
          <LeaderboardPanel municipalityId={user?.municipality?.id} />
        </Card>
      )}

      {section === 'badges' && (
        <Card title="Badges" description="Earned from server-verified activity">
          {summary.isLoading ? <SkeletonList rows={2} /> : <BadgeGrid badges={summary.data?.badges} timeZone={timeZone} wide />}
        </Card>
      )}
    </div>
  )
}
