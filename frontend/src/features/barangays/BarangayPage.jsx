import { useQuery } from '@tanstack/react-query'
import { ArrowLeft, Camera, Images, Landmark, Plus, Trophy, Users } from 'lucide-react'
import { Link, useParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card, CardLink, StatCard } from '../../components/ui/Card'
import { EmptyState, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDate, formatNumber } from '../../lib/format'
import { ChallengeCard } from '../gamification/ChallengeCard'
import { GalleryCard, RankMedal } from '../gallery/GalleryCard'
import { ScoreParts } from './BarangaysPage'

/** A barangay's page: standing, trophies, officials, clean-ups, and challenges. */
export function BarangayPage() {
  const { id } = useParams()
  const { user } = useAuth()
  const { features, branding } = useSettings()
  const timeZone = user?.municipality?.timezone

  const barangay = useQuery({
    queryKey: ['barangays', 'detail', Number(id)],
    queryFn: () => api.get(`/barangays/${id}`).then((response) => response.data),
  })
  useDocumentTitle(barangay.data ? `Barangay ${barangay.data.name}` : 'Barangay')

  if (barangay.isLoading) return <PageLoader label="Loading barangay" />
  if (barangay.isError) return <ErrorState error={barangay.error} onRetry={barangay.refetch} />

  const data = barangay.data
  const month = data.standing.month
  const all = data.standing.all

  return (
    <div className="space-y-5">
      <Link to="/app/barangays" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Barangays
      </Link>

      <section className="surface-hero rounded-[var(--radius-card)] p-5 shadow-[var(--shadow-raised)] sm:p-7">
        <p className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-xs font-semibold text-white ring-1 ring-white/25">
          <Landmark aria-hidden="true" className="size-3.5" />
          {data.municipality.name}
          {data.is_mine && ' · Your barangay'}
          {data.represented && ' · You represent it'}
        </p>
        <h1 className="mt-3 text-2xl font-bold text-white sm:text-3xl">Barangay {data.name}</h1>
        <p className="mt-1 text-sm text-white/90">
          {month.rank ? `Ranked #${month.rank} of ${month.ranked} this month` : 'Not ranked yet this month'}
          {all.rank ? ` · #${all.rank} all time` : ''}
        </p>
        {data.represented && features.gallery && (
          <div className="mt-5 flex flex-wrap gap-2">
            <Button to="/app/gallery/new" variant="white" icon={Camera}>
              Post a barangay clean-up
            </Button>
            <Button to="/app/gallery/new?kind=contest_entry" variant="light" icon={Trophy}>
              Enter a contest
            </Button>
          </div>
        )}
      </section>

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
        <StatCard label="Eco score this month" value={formatNumber(month.score)} icon={Trophy} accent="sun" />
        <StatCard label="All-time eco score" value={formatNumber(all.score)} icon={Landmark} />
        <StatCard label="People taking part" value={formatNumber(all.contributors)} icon={Users} accent="lagoon" />
        <StatCard label="Trophies" value={formatNumber(data.trophies.length)} icon={Trophy} accent="coral" />
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <Card title="Recent clean-ups" actions={features.gallery && <CardLink to={`/app/gallery?barangay=${data.id}`}>See all</CardLink>}>
            {data.recent_posts.length ? (
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                {data.recent_posts.map((post) => (
                  <GalleryCard key={post.id} post={post} to={`/app/gallery/${post.id}`} />
                ))}
              </div>
            ) : (
              <EmptyState
                icon={Images}
                title="No clean-ups shared yet"
                description="Clean a spot in the barangay and share it in the gallery."
                action={features.gallery && <Button to="/app/gallery/new" size="sm" icon={Plus}>Share a clean-up</Button>}
              />
            )}
          </Card>

          {features.challenges && data.challenges.length > 0 && (
            <Card title="Challenges for this barangay">
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                {data.challenges.map((challenge) => (
                  <ChallengeCard key={challenge.id} challenge={challenge} to={`/app/missions/${challenge.id}`} timeZone={timeZone} />
                ))}
              </div>
            </Card>
          )}
        </div>

        <div className="min-w-0 space-y-5">
          <Card title="Eco score" description="One point for each verified report, approved clean-up, and event check-in.">
            <dl className="space-y-3 text-sm">
              {[
                ['This month', month],
                ['All time', all],
              ].map(([label, standing]) => (
                <div key={label} className="flex items-center justify-between gap-3">
                  <dt className="min-w-0">
                    <span className="block font-semibold text-ink">{label}</span>
                    <ScoreParts row={standing} />
                  </dt>
                  <dd className="tabular font-display text-xl font-bold">{formatNumber(standing.score)}</dd>
                </div>
              ))}
            </dl>
          </Card>

          <Card title="Trophies">
            {data.trophies.length ? (
              <ul className="space-y-3">
                {data.trophies.map((trophy) => (
                  <li key={`${trophy.challenge.id}-${trophy.rank}`} className="flex items-start gap-3">
                    <RankMedal rank={trophy.rank} className="shrink-0" />
                    <span className="min-w-0">
                      <Link to={`/app/missions/${trophy.challenge.id}`} className="block font-semibold break-words text-ink hover:text-brand-700">
                        {trophy.challenge.title}
                      </Link>
                      <span className="text-xs text-muted">
                        {trophy.challenge.type} · {formatDate(trophy.awarded_at, timeZone)}
                      </span>
                    </span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">Win a barangay challenge or contest to earn the first trophy.</p>
            )}
          </Card>

          <Card title="Barangay accounts">
            {data.officials.length ? (
              <ul className="space-y-1 text-sm">
                {data.officials.map((name) => (
                  <li key={name} className="flex items-center gap-2">
                    <Landmark aria-hidden="true" className="size-4 text-brand-600" />
                    {name}
                  </li>
                ))}
              </ul>
            ) : (
              <p className="text-sm text-muted">No barangay account yet. MENRO creates them for each barangay.</p>
            )}
            <p className="mt-3 text-xs text-muted">{formatNumber(data.residents)} residents of this barangay use {branding.name}.</p>
          </Card>

          {data.represented && (
            <Notice tone="info" title="You represent this barangay">
              Your clean-up posts can speak for the barangay, and only barangay accounts can enter barangay contests.
            </Notice>
          )}
        </div>
      </div>
    </div>
  )
}
