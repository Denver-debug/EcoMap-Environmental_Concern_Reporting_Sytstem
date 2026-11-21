import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, CalendarClock, Camera, CircleCheck, Crown, Gift, Images, Target, Trophy, UserPlus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { Pagination } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { usePagedList } from '../../hooks/usePagedList'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { firstTime } from '../../lib/celebrations'
import { formatDateTime, formatNumber } from '../../lib/format'
import { medalTone, ordinal } from '../../lib/gallery'
import { REPORT_METRICS } from '../../lib/status'
import { GalleryCard } from '../gallery/GalleryCard'
import { ProgressBar } from './ChallengeCard'

/** Where each kind of counted record links. */
function contributionLink(item) {
  if (item.kind === 'clean_up' && item.gallery_post_id) return `/app/gallery/${item.gallery_post_id}`
  if (item.kind === 'event' && item.eco_event_id) return `/app/events/${item.eco_event_id}`
  if (item.concern_id) return `/app/reports/${item.concern_id}`
  return null
}

/** What residents do for each metric, in plain words. */
function whatCounts(data) {
  return {
    approved_cleanups: 'Clean-up posts you share in the gallery that MENRO approves',
    events_attended: 'Eco events where MENRO staff check you in',
    contest_entries: 'Your photo entries that MENRO approves',
  }[data.metric.value] ?? 'Reports submitted'
}

function WinnersPodium({ winners }) {
  return (
    <ol className="grid grid-cols-1 gap-3 sm:grid-cols-3">
      {winners.map((winner) => (
        <li key={winner.rank} className={winner.rank === 1 ? 'sm:order-2' : winner.rank === 2 ? 'sm:order-1' : 'sm:order-3'}>
          <Link
            to={winner.post ? `/app/gallery/${winner.post.id}` : '#'}
            className="group card card-interactive relative block overflow-hidden"
            aria-label={`${ordinal(winner.rank)} place: ${winner.name}`}
          >
            <span className="relative block aspect-[4/3] bg-canvas">
              {winner.post?.thumbnail_url ? (
                <img src={winner.post.thumbnail_url} alt="" className="size-full object-cover transition-transform duration-500 group-hover:scale-105" />
              ) : (
                <span className="flex size-full items-center justify-center text-faint">
                  <Trophy aria-hidden="true" className="size-8" />
                </span>
              )}
              <span className={`absolute top-2 left-2 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-extrabold shadow-sm ring-2 ring-surface ${medalTone(winner.rank)}`}>
                {winner.rank === 1 && <Crown aria-hidden="true" className="size-3.5" />}
                {ordinal(winner.rank)}
              </span>
            </span>
            <span className="block p-3">
              <span className="block truncate font-semibold text-ink">{winner.name}</span>
              {winner.post && <span className="block truncate text-xs text-muted">{winner.post.title}</span>}
            </span>
          </Link>
        </li>
      ))}
    </ol>
  )
}

/** A photo contest's approved entries, most recent first. */
function ContestEntries({ challengeId }) {
  const [page, setPage] = useState(1)
  const entries = useQuery({
    queryKey: ['gallery', 'list', { challenge_id: challengeId, page }],
    queryFn: () => api.get('/gallery', { challenge_id: challengeId, page, per_page: 6 }),
    placeholderData: keepPreviousData,
  })

  if (entries.isLoading) return null
  if (!entries.data?.data?.length) {
    return <EmptyState icon={Images} title="No entries yet" description="Approved entries appear here. Be the first to enter!" className="py-6" />
  }

  return (
    <>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        {entries.data.data.map((post) => (
          <GalleryCard key={post.id} post={post} to={`/app/gallery/${post.id}`} />
        ))}
      </div>
      <Pagination meta={entries.data.meta} onPageChange={setPage} />
    </>
  )
}

function ContestPanel({ data, unverified }) {
  const { features } = useSettings()
  const entry = data.entry

  return (
    <Card title="Your entries">
      <div className="space-y-3">
        {data.my_entries?.length > 0 && (
          <ul className="space-y-2">
            {data.my_entries.map((item) => (
              <li key={item.id} className="flex items-center justify-between gap-2 rounded-lg bg-canvas-raised px-3 py-2 text-sm">
                <Link to={`/app/gallery/${item.id}`} className="min-w-0 truncate font-semibold text-brand-700 hover:underline">
                  {item.title}
                </Link>
                {item.contest_rank ? <Badge tone="sun">{ordinal(item.contest_rank)} place</Badge> : <StatusBadge status={item.status} />}
              </li>
            ))}
          </ul>
        )}
        {entry?.open && features.gallery ? (
          <>
            <p className="text-sm text-muted">
              {entry.as === 'barangay' ? `Enter for Barangay ${entry.barangay?.name}.` : 'Share your best photo.'} {formatNumber(entry.remaining)} {entry.remaining === 1 ? 'entry' : 'entries'} left.
            </p>
            {unverified && <p className="text-sm font-medium text-attention-700">Verify your email address to enter contests.</p>}
            <Button to={`/app/gallery/new?kind=contest_entry&contest=${data.id}`} icon={Camera} className="w-full" disabled={unverified}>
              Submit an entry
            </Button>
          </>
        ) : (
          <p className="text-sm text-muted">{entry?.message ?? 'Entries are closed.'}</p>
        )}
      </div>
    </Card>
  )
}

export function ChallengeDetailPage() {
  const { branding } = useSettings()
  const { id } = useParams()
  const { user } = useAuth()
  // The API refuses joining and leaving until the email is verified.
  const unverified = user?.email_verified === false
  const toast = useToast()
  const { celebrate, burst } = useCelebration()
  const queryClient = useQueryClient()
  const timeZone = user?.municipality?.timezone

  const challenge = useQuery({
    queryKey: ['challenges', 'detail', Number(id)],
    queryFn: () => api.get(`/challenges/${id}`).then((response) => response.data),
  })
  useDocumentTitle(challenge.data?.title ?? 'Challenge')
  const standings = usePagedList(challenge.data?.barangay_standings)
  const contributions = usePagedList(challenge.data?.my_contributions, 5)

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['challenges'] })
  const enroll = useMutation({
    mutationFn: () => api.post(`/challenges/${id}/participation`),
    onSuccess: () => {
      burst()
      toast.success('You joined the challenge. What you do from now on counts toward your progress.')
      refresh()
    },
    onError: (error) => toast.error(error.message),
  })
  const withdraw = useMutation({
    mutationFn: () => api.delete(`/challenges/${id}/participation`),
    onSuccess: () => {
      toast.info('You left the challenge.')
      refresh()
    },
    onError: (error) => toast.error(error.field?.('challenge') ?? error.message),
  })

  // Celebrate a win once: a winning contest entry, or a completed challenge.
  const data = challenge.data
  useEffect(() => {
    if (!data || !user) return
    const won = data.my_entries?.find((item) => item.contest_rank)

    if (won && firstTime(`${user.id}.contest.${data.id}.won`)) {
      celebrate({
        tone: 'trophy',
        icon: Trophy,
        eyebrow: data.title,
        title: `You won ${ordinal(won.contest_rank)} place!`,
        message: 'MENRO picked your photo. It is now in the gallery of winners.',
        points: data.my_participation?.rewarded_at ? data.reward_points : 0,
      })
    } else if (!data.is_contest && data.my_participation?.completed_at && firstTime(`${user.id}.challenge.${data.id}.completed`)) {
      celebrate({
        tone: 'points',
        icon: Trophy,
        eyebrow: data.title,
        title: 'Challenge complete!',
        message: data.reward_badge ? `You earned the ${data.reward_badge.name} badge.` : 'Thank you for taking part.',
        points: data.my_participation.rewarded_at ? data.reward_points : 0,
      })
    }
  }, [data, user, celebrate])

  if (challenge.isLoading) return <PageLoader label="Loading challenge" />
  if (challenge.isError) return <ErrorState error={challenge.error} onRetry={challenge.refetch} />

  const mine = data.my_participation
  const canEnroll = ['scheduled', 'active'].includes(data.status.value)
  const countsReports = REPORT_METRICS.includes(data.metric.value)
  const filters = [
    data.categories?.length ? `Categories: ${data.categories.map((item) => item.name).join(', ')}` : null,
    data.barangays?.length ? `Barangays: ${data.barangays.map((item) => item.name).join(', ')}` : null,
  ].filter(Boolean)

  return (
    <div className="space-y-5">
      <Link to="/app/missions" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Missions
      </Link>

      <header className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <StatusBadge status={data.status} />
          <Badge tone={data.is_contest ? 'sun' : data.is_mission ? 'water' : 'neutral'}>{data.type.label}</Badge>
          <Badge>{data.scope.value === 'platform' ? 'All municipalities' : (data.municipality?.name ?? data.scope.label)}</Badge>
          {data.is_contest && data.entrant_type?.value === 'barangay' && <Badge tone="water">Barangay contest</Badge>}
        </div>
        <h1 className="text-2xl font-semibold tracking-tight break-words sm:text-3xl">{data.title}</h1>
        <DemoBanner show={data.is_demo} />
      </header>

      {data.winners?.length > 0 && (
        <Card title="Winners" description="Picked by MENRO when the contest ended.">
          <WinnersPodium winners={data.winners} />
        </Card>
      )}

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <Card title={data.is_contest ? 'About this contest' : 'About this challenge'}>
            <p className="text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
            {data.instructions && (
              <div className="mt-4 rounded-xl bg-canvas-raised p-4">
                <p className="text-sm font-semibold text-ink">How to take part</p>
                <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.instructions}</p>
              </div>
            )}
          </Card>

          <Card title={data.is_contest ? 'How it works' : 'What counts'}>
            <ul className="space-y-3 text-sm">
              {data.is_contest ? (
                <>
                  <li className="flex gap-3">
                    <Camera aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                    <span>
                      {data.entrant_type?.value === 'barangay' ? 'Barangay accounts submit' : 'Each resident submits'} up to <strong>{formatNumber(data.entry_limit ?? 1)}</strong>{' '}
                      {data.entry_limit === 1 ? 'photo' : 'photos'}. MENRO reviews every entry before it appears.
                    </span>
                  </li>
                  <li className="flex gap-3">
                    <Trophy aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                    <span>
                      MENRO picks up to <strong>{formatNumber(data.winner_limit ?? 3)}</strong> winners when the contest ends. Cheers show what the community likes.
                    </span>
                  </li>
                </>
              ) : (
                <li className="flex gap-3">
                  <Target aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <span>
                    Target: <strong>{formatNumber(data.target_value)}</strong> {data.metric.label.toLowerCase()}. {data.scoring_method.label}.
                  </span>
                </li>
              )}
              <li className="flex gap-3">
                <CalendarClock aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                <span>
                  {data.is_contest ? 'Entries' : whatCounts(data)} from {formatDateTime(data.starts_at, timeZone, { withYear: true })} to {formatDateTime(data.ends_at, timeZone, { withYear: true })}
                  {countsReports ? ', verified while the challenge is active.' : '.'}
                </span>
              </li>
              <li className="flex gap-3">
                <Gift aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                <span>
                  Reward{data.is_contest ? ' for each winner' : ''}: {data.reward_points > 0 ? <strong>+{formatNumber(data.reward_points)} EcoPoints</strong> : 'recognition'}
                  {data.reward_badge ? ` and the ${data.reward_badge.name} badge` : ''}
                  {!data.is_contest && data.max_rewarded_participants ? ` (first ${formatNumber(data.max_rewarded_participants)} participants)` : ''}.
                </span>
              </li>
              {filters.map((filter) => (
                <li key={filter} className="flex gap-3">
                  <CircleCheck aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <span>{filter}</span>
                </li>
              ))}
              {data.per_user_daily_cap && (
                <li className="flex gap-3">
                  <CircleCheck aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <span>Up to {data.per_user_daily_cap} per day count.</span>
                </li>
              )}
            </ul>
            <p className="mt-4 text-xs text-muted">
              {data.is_contest ? `Winners are chosen by MENRO and recorded by ${branding.name}.` : `Progress is calculated by ${branding.name} from MENRO-verified records. It cannot be entered manually.`}
            </p>
          </Card>

          {data.is_contest && (
            <Card title="Entries" description={`${formatNumber(data.entries_count ?? 0)} approved`}>
              <ContestEntries challengeId={data.id} />
            </Card>
          )}

          {data.barangay_standings?.length > 0 && (
            <Card title="Barangay standings">
              <ol className="divide-y divide-line">
                {standings.items.map((row, index) => (
                  <li key={row.barangay_id} className="flex items-center gap-3 py-2.5 text-sm">
                    <span className="tabular w-6 font-bold text-muted">{(standings.meta.current_page - 1) * standings.meta.per_page + index + 1}</span>
                    <Link to={`/app/barangays/${row.barangay_id}`} className="min-w-0 flex-1 truncate font-semibold hover:text-brand-700">
                      {row.name}
                      {(user?.barangay?.id === row.barangay_id || user?.represented_barangays?.some((item) => item.id === row.barangay_id)) && (
                        <span className="ml-1 text-xs font-medium text-brand-700">(your barangay)</span>
                      )}
                    </Link>
                    <span className="tabular text-muted">{formatNumber(row.total)} counted</span>
                  </li>
                ))}
              </ol>
              <Pagination meta={standings.meta} onPageChange={standings.setPage} />
            </Card>
          )}
        </div>

        <div className="min-w-0 space-y-5">
          {data.is_contest ? (
            <ContestPanel data={data} unverified={unverified} />
          ) : (
            <Card title="Your progress">
              {mine ? (
                <div className="space-y-3">
                  <ProgressBar value={mine.progress} max={data.target_value} label={data.metric.label} />
                  {mine.completed_at && (
                    <Notice tone="success" title="Challenge complete">
                      {mine.rewarded_at ? 'Your reward has been credited.' : 'Completed. Rewards are issued according to the challenge rules.'}
                    </Notice>
                  )}
                  {data.my_contributions?.length > 0 && (
                    <div>
                      <p className="text-xs font-semibold tracking-wide text-faint uppercase">What counted</p>
                      <ul className="mt-1 space-y-1 text-sm">
                        {contributions.items.map((item, index) => {
                          const to = contributionLink(item)
                          return (
                            <li key={`${item.kind}-${item.concern_id ?? item.gallery_post_id ?? item.eco_event_id ?? index}`}>
                              {to ? (
                                <Link to={to} className={item.kind === 'report' ? 'font-mono text-brand-700 hover:underline' : 'font-semibold text-brand-700 hover:underline'}>
                                  {item.label}
                                </Link>
                              ) : (
                                <span className="text-muted">{item.label}</span>
                              )}
                              <span className="text-xs text-muted"> · {formatDateTime(item.occurred_at, timeZone)}</span>
                            </li>
                          )
                        })}
                      </ul>
                      <Pagination meta={contributions.meta} onPageChange={contributions.setPage} />
                    </div>
                  )}
                  {canEnroll && mine.progress === 0 && (
                    <Button variant="ghost" size="sm" onClick={() => withdraw.mutate()} loading={withdraw.isPending} disabled={unverified}>
                      Leave challenge
                    </Button>
                  )}
                </div>
              ) : canEnroll ? (
                <div className="space-y-3">
                  <p className="text-sm text-muted">{data.requires_enrollment ? 'Join to start counting your progress.' : 'Your activity counts automatically. Joining lets you track progress here.'}</p>
                  {unverified && <p className="text-sm font-medium text-attention-700">Verify your email address to join missions.</p>}
                  <Button icon={UserPlus} onClick={() => enroll.mutate()} loading={enroll.isPending} disabled={unverified} className="w-full">
                    Join challenge
                  </Button>
                </div>
              ) : (
                <p className="text-sm text-muted">This challenge is closed for new participants.</p>
              )}
            </Card>
          )}

          {!data.is_contest && (
            <Card title="Leaders" description={`${formatNumber(data.participants_count ?? 0)} participants`}>
              {data.leaderboard?.length ? (
                <ol className="space-y-2">
                  {data.leaderboard.map((entry) => (
                    <li key={`${entry.rank}-${entry.name}`} className="flex items-center gap-3 text-sm">
                      <span className="tabular inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-canvas text-xs font-bold text-muted">{entry.rank}</span>
                      <span className="min-w-0 flex-1 truncate font-semibold">
                        {entry.name}
                        {entry.is_me && <span className="ml-1 text-xs text-brand-700">(you)</span>}
                      </span>
                      <span className="tabular text-muted">{formatNumber(entry.progress)}</span>
                    </li>
                  ))}
                </ol>
              ) : (
                <p className="text-sm text-muted">No contributions counted yet.</p>
              )}
            </Card>
          )}
        </div>
      </div>
    </div>
  )
}
