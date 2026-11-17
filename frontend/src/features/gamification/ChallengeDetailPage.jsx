import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, CalendarClock, CircleCheck, Gift, Target, UserPlus } from 'lucide-react'
import { Link, useParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { Pagination } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { usePagedList } from '../../hooks/usePagedList'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { ProgressBar } from './ChallengeCard'

export function ChallengeDetailPage() {
  const { branding } = useSettings()
  const { id } = useParams()
  const { user } = useAuth()
  // The API refuses joining and leaving until the email is verified.
  const unverified = user?.email_verified === false
  const toast = useToast()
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
      toast.success('You joined the challenge. Verified reports now count toward your progress.')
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

  if (challenge.isLoading) return <PageLoader label="Loading challenge" />
  if (challenge.isError) return <ErrorState error={challenge.error} onRetry={challenge.refetch} />

  const data = challenge.data
  const mine = data.my_participation
  const canEnroll = ['scheduled', 'active'].includes(data.status.value)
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
          <Badge tone={data.is_mission ? 'water' : 'neutral'}>{data.type.label}</Badge>
          <Badge>{data.scope.value === 'platform' ? 'All municipalities' : (data.municipality?.name ?? data.scope.label)}</Badge>
        </div>
        <h1 className="text-2xl font-semibold tracking-tight break-words sm:text-3xl">{data.title}</h1>
        <DemoBanner show={data.is_demo} />
      </header>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <Card title="About this challenge">
            <p className="text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
            {data.instructions && (
              <div className="mt-4 rounded-xl bg-canvas-raised p-4">
                <p className="text-sm font-semibold text-ink">How to take part</p>
                <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.instructions}</p>
              </div>
            )}
          </Card>

          <Card title="What counts">
            <ul className="space-y-3 text-sm">
              <li className="flex gap-3">
                <Target aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                <span>
                  Target: <strong>{formatNumber(data.target_value)}</strong> {data.metric.label.toLowerCase()}. {data.scoring_method.label}.
                </span>
              </li>
              <li className="flex gap-3">
                <CalendarClock aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                <span>
                  Reports submitted from {formatDateTime(data.starts_at, timeZone, { withYear: true })} to {formatDateTime(data.ends_at, timeZone, { withYear: true })}, verified while the
                  challenge is active.
                </span>
              </li>
              <li className="flex gap-3">
                <Gift aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                <span>
                  Reward: {data.reward_points > 0 ? <strong>+{formatNumber(data.reward_points)} EcoPoints</strong> : 'recognition'}
                  {data.reward_badge ? ` and the ${data.reward_badge.name} badge` : ''}
                  {data.max_rewarded_participants ? ` (first ${formatNumber(data.max_rewarded_participants)} participants)` : ''}.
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
                  <span>Up to {data.per_user_daily_cap} reports per day count.</span>
                </li>
              )}
            </ul>
            <p className="mt-4 text-xs text-muted">Progress is calculated by {branding.name} from MENRO-verified records. It cannot be entered manually.</p>
          </Card>

          {data.barangay_standings?.length > 0 && (
            <Card title="Barangay standings">
              <ol className="divide-y divide-line">
                {standings.items.map((row, index) => (
                  <li key={row.barangay_id} className="flex items-center gap-3 py-2.5 text-sm">
                    <span className="tabular w-6 font-bold text-muted">{(standings.meta.current_page - 1) * standings.meta.per_page + index + 1}</span>
                    <span className="min-w-0 flex-1 truncate font-semibold">{row.name}</span>
                    <span className="tabular text-muted">{formatNumber(row.total)} verified</span>
                  </li>
                ))}
              </ol>
              <Pagination meta={standings.meta} onPageChange={standings.setPage} />
            </Card>
          )}
        </div>

        <div className="min-w-0 space-y-5">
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
                    <p className="text-xs font-semibold tracking-wide text-faint uppercase">Counted reports</p>
                    <ul className="mt-1 space-y-1 text-sm">
                      {contributions.items.map((item) => (
                        <li key={item.concern_id}>
                          <Link to={`/app/reports/${item.concern_id}`} className="font-mono text-brand-700 hover:underline">
                            {item.reference}
                          </Link>
                          <span className="text-xs text-muted"> · {formatDateTime(item.occurred_at, timeZone)}</span>
                        </li>
                      ))}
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
                <p className="text-sm text-muted">
                  {data.requires_enrollment
                    ? 'Join to start counting your verified reports.'
                    : 'Your verified reports count automatically. Joining lets you track progress here.'}
                </p>
                {unverified && <p className="text-sm font-medium text-attention-700">Verify your email address to join missions.</p>}
                <Button icon={UserPlus} onClick={() => enroll.mutate()} loading={enroll.isPending} disabled={unverified} className="w-full">
                  Join challenge
                </Button>
              </div>
            ) : (
              <p className="text-sm text-muted">This challenge is closed for new participants.</p>
            )}
          </Card>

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
              <p className="text-sm text-muted">No verified contributions yet.</p>
            )}
          </Card>
        </div>
      </div>
    </div>
  )
}
