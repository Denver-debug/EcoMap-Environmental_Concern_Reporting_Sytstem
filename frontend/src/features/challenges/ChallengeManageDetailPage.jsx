import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Archive, ArrowLeft, CircleCheck, Coins, Copy, Gift, Heart, Pause, Pencil, Play, Send, Square, Trophy, Undo2, Users } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Notice, PageLoader, SkeletonList } from '../../components/ui/feedback'
import { ConfirmDialog } from '../../components/ui/Modal'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { coverMedia, medalTone, ordinal } from '../../lib/gallery'
import { AuthorChip } from '../gallery/AuthorChip'

const ACTIONS = {
  publish: { label: 'Publish', icon: Send, message: 'Residents will see this challenge. It becomes active at its start time (or now if the start has passed). Rules lock once it is active.' },
  unpublish: { label: 'Return to draft', icon: Undo2, message: 'The challenge is hidden from residents and becomes editable again.' },
  start: { label: 'Start now', icon: Play, message: 'The challenge starts immediately. The start time is moved to now and recorded in the revision history.' },
  pause: { label: 'Pause', icon: Pause, message: 'Reports verified while paused do not count. Existing progress and rewards are kept.' },
  resume: { label: 'Resume', icon: Play, message: 'Verified reports start counting again.' },
  complete: { label: 'End challenge', icon: Square, tone: 'danger', message: 'The challenge ends now. Ranked rewards are issued and the final standings are frozen; for a photo contest, you then pick the winners. This cannot be undone.' },
  archive: { label: 'Archive', icon: Archive, message: 'Archived challenges are read-only and hidden from active lists. Results stay auditable.' },
}

function ParticipantsTab({ challengeId, timeZone }) {
  const [page, setPage] = useState(1)
  const participants = useQuery({
    queryKey: ['manage', 'challenge', challengeId, 'participants', page],
    queryFn: () => api.get(`/manage/challenges/${challengeId}/participants`, { page }),
    placeholderData: keepPreviousData,
  })

  if (participants.isLoading) return <SkeletonList rows={4} />
  if (!participants.data?.data?.length) return <EmptyState title="No participants yet" description="Participants appear when they enroll or a verified report counts." />

  return (
    <>
      <ResponsiveTable
        caption="Participants"
        rows={participants.data.data}
        columns={[
          { key: 'name', header: 'Participant', primary: true, render: (row) => row.user.name },
          { key: 'barangay', header: 'Barangay', render: (row) => row.barangay ?? '—' },
          { key: 'progress', header: 'Progress', render: (row) => `${formatNumber(row.progress)} / ${formatNumber(row.target)}` },
          { key: 'rank', header: 'Rank', render: (row) => row.final_rank ?? '—' },
          { key: 'completed', header: 'Completed', render: (row) => (row.completed_at ? formatDateTime(row.completed_at, timeZone) : '—') },
          { key: 'rewarded', header: 'Rewarded', render: (row) => (row.rewarded_at ? <Badge tone="success">Rewarded</Badge> : '—') },
        ]}
      />
      <Pagination meta={participants.data.meta} onPageChange={setPage} />
    </>
  )
}

function RevisionsTab({ challengeId, timeZone }) {
  const [page, setPage] = useState(1)
  const revisions = useQuery({
    queryKey: ['manage', 'challenge', challengeId, 'revisions', page],
    queryFn: () => api.get(`/manage/challenges/${challengeId}/revisions`, { page }),
    placeholderData: keepPreviousData,
  })

  if (revisions.isLoading) return <SkeletonList rows={3} />

  return (
    <>
      <ol className="space-y-3">
        {revisions.data.data.map((revision) => (
          <li key={revision.id} className="rounded-xl border border-line p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <p className="text-sm font-semibold text-ink">
                {revision.change_type === 'completed'
                  ? 'Completion snapshot'
                  : revision.change_type === 'status_changed'
                    ? `Status: ${revision.changes?.status?.from} → ${revision.changes?.status?.to}`
                    : revision.change_type === 'created'
                      ? 'Created'
                      : 'Edited'}
                <span className="ml-2 text-xs font-normal text-muted">rules v{revision.rules_version}</span>
              </p>
              <p className="text-xs text-muted">
                {revision.changed_by} · {formatDateTime(revision.created_at, timeZone, { withYear: true })}
              </p>
            </div>
            {revision.change_type === 'updated' && revision.changes && (
              <ul className="mt-2 space-y-1 text-xs text-ink-soft">
                {Object.entries(revision.changes).map(([field, change]) => (
                  <li key={field} className="break-words">
                    <span className="font-semibold">{field.replaceAll('_', ' ')}</span>
                    {change.changed ? ' changed' : `: ${JSON.stringify(change.from)} → ${JSON.stringify(change.to)}`}
                  </li>
                ))}
              </ul>
            )}
            {revision.change_type === 'completed' && (
              <p className="mt-2 text-xs text-ink-soft">
                {formatNumber(revision.snapshot.participants)} participants · {formatNumber(revision.snapshot.completed)} completed · {formatNumber(revision.snapshot.rewarded)} rewarded ·{' '}
                {formatNumber(revision.snapshot.points_issued)} EcoPoints issued. Reward at completion: {formatNumber(revision.snapshot.rules?.reward_points)} points.
              </p>
            )}
          </li>
        ))}
      </ol>
      <Pagination meta={revisions.data.meta} onPageChange={setPage} />
    </>
  )
}

function RewardsTab({ challengeId, timeZone }) {
  const [pages, setPages] = useState({ points_page: 1, badges_page: 1 })
  const rewards = useQuery({
    queryKey: ['manage', 'challenge', challengeId, 'rewards', pages],
    queryFn: () => api.get(`/manage/challenges/${challengeId}/rewards`, pages),
    placeholderData: keepPreviousData,
  })

  if (rewards.isLoading) return <SkeletonList rows={3} />
  const { data, meta } = rewards.data

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted">
        {formatNumber(meta.points.total)} point rewards · {formatNumber(data.points_total)} EcoPoints issued · {formatNumber(meta.badges.total)} badges
      </p>
      {data.points.length ? (
        <div>
          <ul className="divide-y divide-line text-sm">
            {data.points.map((entry) => (
              <li key={entry.id} className="flex justify-between gap-3 py-2">
                <span className="min-w-0">
                  <span className="block font-medium">{entry.user}</span>
                  <span className="block text-xs text-muted">{formatDateTime(entry.created_at, timeZone, { withYear: true })}</span>
                </span>
                <span className="tabular font-semibold text-brand-700">+{formatNumber(entry.points)}</span>
              </li>
            ))}
          </ul>
          <Pagination meta={meta.points} onPageChange={(next) => setPages({ ...pages, points_page: next })} />
        </div>
      ) : (
        <p className="text-sm text-muted">No point rewards issued yet.</p>
      )}
      {data.badges.length > 0 && (
        <div>
          <ul className="flex flex-wrap gap-2">
            {data.badges.map((badge, index) => (
              <li key={`${badge.user}-${index}`}>
                <Badge tone="brand">
                  {badge.badge} · {badge.user}
                </Badge>
              </li>
            ))}
          </ul>
          <Pagination meta={meta.badges} onPageChange={(next) => setPages({ ...pages, badges_page: next })} />
        </div>
      )}
    </div>
  )
}

/**
 * A photo contest's approved entries. Once the contest has ended, tap
 * entries in finishing order and announce the winners (once only).
 */
function EntriesTab({ challenge }) {
  const toast = useToast()
  const { celebrate } = useCelebration()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [picked, setPicked] = useState([])
  const [confirm, setConfirm] = useState(false)
  const judging = challenge.permissions.can_announce_winners
  const limit = challenge.winner_limit ?? 3

  const entries = useQuery({
    queryKey: ['manage', 'challenge', challenge.id, 'entries', page],
    queryFn: () => api.get(`/manage/challenges/${challenge.id}/entries`, { page, per_page: 24 }),
    placeholderData: keepPreviousData,
  })

  const announce = useMutation({
    mutationFn: () => api.post(`/manage/challenges/${challenge.id}/winners`, { winners: picked.map((post) => post.id) }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['manage'] })
      queryClient.invalidateQueries({ queryKey: ['challenges'] })
      queryClient.invalidateQueries({ queryKey: ['gallery'] })
      setConfirm(false)
      setPicked([])
      celebrate({
        tone: 'trophy',
        icon: Trophy,
        eyebrow: challenge.title,
        title: 'Winners announced!',
        message: 'The winners were rewarded and every entrant was told. The winning photos are in the gallery now.',
      })
    },
    onError: (error) => {
      setConfirm(false)
      toast.error(error.field?.('winners') ?? error.message)
    },
  })

  const toggle = (post) =>
    setPicked((current) => {
      if (current.some((item) => item.id === post.id)) return current.filter((item) => item.id !== post.id)
      if (current.length >= limit) {
        toast.info(`This contest names up to ${limit} winners.`)
        return current
      }
      return [...current, post]
    })

  if (challenge.winners?.length) {
    return (
      <ol className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        {challenge.winners.map((winner) => (
          <li key={winner.rank} className="flex items-center gap-3 rounded-xl bg-canvas-raised p-3">
            <span className={`inline-flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-extrabold ${medalTone(winner.rank)}`}>{ordinal(winner.rank)}</span>
            {winner.post?.thumbnail_url && <img src={winner.post.thumbnail_url} alt="" className="size-12 shrink-0 rounded-lg object-cover" />}
            <span className="min-w-0">
              <span className="block truncate font-semibold">{winner.name}</span>
              <span className="block truncate text-xs text-muted">{winner.post?.title ?? 'Entry no longer in the gallery'}</span>
            </span>
          </li>
        ))}
      </ol>
    )
  }

  if (entries.isLoading) return <SkeletonList rows={3} />
  if (!entries.data?.data?.length) return <EmptyState icon={Trophy} title="No approved entries yet" description="Approve entries in Gallery review; they appear here for judging." />

  return (
    <div className="space-y-4">
      {judging ? (
        <Notice tone="info" title="Pick the winners">
          Tap entries in finishing order: first place first. Up to {limit}. Cheers show what residents liked; the decision is yours.
        </Notice>
      ) : (
        challenge.status.value !== 'completed' && <Notice tone="info">Winners can be announced once the contest has ended.</Notice>
      )}

      <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
        {entries.data.data.map((post) => {
          const place = picked.findIndex((item) => item.id === post.id) + 1
          const cover = coverMedia(post)
          return (
            <li key={post.id}>
              <button
                type="button"
                disabled={!judging}
                onClick={() => toggle(post)}
                aria-pressed={judging ? place > 0 : undefined}
                className={`group relative block w-full overflow-hidden rounded-xl text-left ring-1 transition ${place ? 'ring-4 ring-sun-400' : 'ring-line'} ${judging ? 'cursor-pointer hover:-translate-y-0.5' : 'cursor-default'}`}
              >
                {cover?.thumbnail_url ? (
                  <img src={cover.thumbnail_url} alt={post.title} loading="lazy" className="aspect-[4/3] w-full object-cover" />
                ) : (
                  <span className="flex aspect-[4/3] items-center justify-center bg-canvas text-faint">
                    <Trophy aria-hidden="true" className="size-6" />
                  </span>
                )}
                {place > 0 && (
                  <span className={`absolute top-2 left-2 inline-flex items-center rounded-full px-2.5 py-1 text-xs font-extrabold shadow ${medalTone(place)}`}>{ordinal(place)}</span>
                )}
                <span className="absolute top-2 right-2 inline-flex items-center gap-1 rounded-full bg-nav-deep/75 px-2 py-0.5 text-xs font-semibold text-white">
                  <Heart aria-hidden="true" className="size-3" />
                  {formatNumber(post.cheers_count)}
                </span>
                <span className="block bg-surface p-2.5">
                  <span className="block truncate text-sm font-semibold">{post.title}</span>
                  <AuthorChip author={post.author} className="mt-1.5" />
                </span>
              </button>
            </li>
          )
        })}
      </ul>
      <Pagination meta={entries.data.meta} onPageChange={setPage} />

      {judging && (
        <div className="flex flex-col gap-2 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-sm text-muted">{picked.length ? picked.map((post, index) => `${ordinal(index + 1)}: ${post.title}`).join(' · ') : 'No winners picked yet.'}</p>
          <Button icon={Trophy} disabled={!picked.length} onClick={() => setConfirm(true)}>
            Announce winners
          </Button>
        </div>
      )}

      {confirm && (
        <ConfirmDialog
          open
          onClose={() => setConfirm(false)}
          title="Announce these winners?"
          message={`Each winner receives ${challenge.reward_points > 0 ? `+${formatNumber(challenge.reward_points)} EcoPoints` : 'recognition'}${challenge.reward_badge ? ` and the ${challenge.reward_badge.name} badge` : ''}, and every entrant is notified. Results cannot be changed afterwards.`}
          confirmLabel="Announce winners"
          loading={announce.isPending}
          onConfirm={() => announce.mutate()}
        >
          <ol className="mt-3 space-y-1 text-sm">
            {picked.map((post, index) => (
              <li key={post.id}>
                <strong>{ordinal(index + 1)}</strong> · {post.title} ({post.author.name})
              </li>
            ))}
          </ol>
        </ConfirmDialog>
      )}
    </div>
  )
}

export function ChallengeManageDetailPage({ basePath }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [tab, setTab] = useState(null)
  const [pending, setPending] = useState(null)

  const challenge = useQuery({
    queryKey: ['manage', 'challenge', Number(id)],
    queryFn: () => api.get(`/manage/challenges/${id}`).then((response) => response.data),
  })
  useDocumentTitle(challenge.data?.title ?? 'Challenge')

  const transition = useMutation({
    mutationFn: (action) => api.post(`/manage/challenges/${id}/transitions`, { action }),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['manage'] })
      queryClient.invalidateQueries({ queryKey: ['challenges'] })
      toast.success(`Challenge is now ${response.data.status.label.toLowerCase()}.`)
      setPending(null)
    },
    onError: (error) => {
      toast.error(error.field?.('action') ?? error.message)
      setPending(null)
    },
  })
  const duplicate = useMutation({
    mutationFn: () => api.post(`/manage/challenges/${id}/duplicate`),
    onSuccess: (response) => {
      queryClient.invalidateQueries({ queryKey: ['manage'] })
      toast.success('Copied into a new draft.')
      navigate(`${basePath}/${response.data.id}/edit`)
    },
    onError: (error) => toast.error(error.message),
  })

  if (challenge.isLoading) return <PageLoader label="Loading challenge" />
  if (challenge.isError) return <ErrorState error={challenge.error} onRetry={challenge.refetch} />

  const data = challenge.data
  const timeZone = data.municipality?.timezone ?? 'Asia/Manila'
  const canManage = data.permissions.can_manage
  const editable = canManage && !['completed', 'archived'].includes(data.status.value)
  // A contest waiting for its winners opens on its entries.
  const activeTab = tab ?? (data.permissions.can_announce_winners ? 'entries' : 'overview')

  return (
    <div className="space-y-5">
      <Link to={basePath} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Challenge management
      </Link>

      <div className="space-y-1">
        <DemoBanner show={data.is_demo} />
        <PageHeader
          title={data.title}
          subtitle={`${data.type.label} · ${data.scope.value === 'platform' ? 'All municipalities' : (data.municipality?.name ?? '')} · rules v${data.rules_version}`}
          eyebrow={<StatusBadge status={data.status} />}
          actions={
            <>
              {editable && (
                <Button variant="secondary" icon={Pencil} to={`${basePath}/${data.id}/edit`}>
                  Edit
                </Button>
              )}
              {canManage && (
                <Button variant="secondary" icon={Copy} onClick={() => duplicate.mutate()} loading={duplicate.isPending}>
                  Duplicate
                </Button>
              )}
            </>
          }
        />
      </div>

      {!canManage && <Notice tone="info">This platform challenge is managed by system administrators. You can view its progress.</Notice>}

      {canManage && data.permissions.actions.length > 0 && (
        <Card title="Lifecycle" description="Draft → Scheduled → Active ⇄ Paused → Completed → Archived">
          <div className="flex flex-wrap gap-2">
            {data.permissions.actions.map((action) => (
              <Button
                key={action}
                variant={ACTIONS[action].tone === 'danger' ? 'danger-outline' : action === 'publish' || action === 'resume' || action === 'start' ? 'primary' : 'secondary'}
                icon={ACTIONS[action].icon}
                onClick={() => setPending(action)}
              >
                {ACTIONS[action].label}
              </Button>
            ))}
          </div>
        </Card>
      )}

      <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <StatCard label="Participants" value={formatNumber(data.participants_count ?? 0)} icon={Users} accent="water" />
        <StatCard label="Completed" value={formatNumber(data.completed_count ?? 0)} icon={CircleCheck} />
        <StatCard label="Rewarded" value={formatNumber(data.rewarded_count ?? 0)} hint={data.max_rewarded_participants ? `Limit ${formatNumber(data.max_rewarded_participants)}` : 'No limit'} icon={Gift} accent="coral" />
        <StatCard label="Reward" value={data.reward_points ? `+${formatNumber(data.reward_points)}` : '—'} hint={data.reward_badge ? `${data.reward_badge.name} badge` : 'EcoPoints'} icon={Coins} accent="sun" />
      </div>

      <Tabs
        tabs={[
          { value: 'overview', label: 'Overview' },
          ...(data.is_contest ? [{ value: 'entries', label: data.winners?.length ? 'Winners' : 'Entries & winners' }] : []),
          { value: 'participants', label: 'Participants', count: data.participants_count },
          { value: 'revisions', label: 'Revision history' },
          { value: 'rewards', label: 'Rewards issued' },
        ]}
        value={activeTab}
        onChange={setTab}
        label="Challenge details"
      />

      <Card>
        {activeTab === 'overview' && (
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div>
              <h2 className="text-sm font-semibold text-ink">Description</h2>
              <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
              {data.instructions && (
                <>
                  <h2 className="mt-4 text-sm font-semibold text-ink">Instructions</h2>
                  <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.instructions}</p>
                </>
              )}
            </div>
            <dl className="grid grid-cols-1 gap-3 text-sm min-[420px]:grid-cols-2">
              {[
                ['Schedule', `${formatDateTime(data.starts_at, timeZone, { withYear: true })} – ${formatDateTime(data.ends_at, timeZone, { withYear: true })}`],
                ['What counts', data.is_contest ? `Up to ${data.entry_limit} ${data.entry_limit === 1 ? 'entry' : 'entries'} per ${data.entrant_type?.value === 'barangay' ? 'barangay' : 'resident'}` : `${data.target_value} ${data.metric.label.toLowerCase()}`],
                ['Scoring', data.scoring_method.label],
                ['Enrollment', data.requires_enrollment ? 'Required' : 'Automatic'],
                ['Categories', data.categories?.length ? data.categories.map((item) => item.name).join(', ') : 'All categories'],
                ['Barangays', data.barangays?.length ? data.barangays.map((item) => item.name).join(', ') : 'Whole scope'],
                ['Daily cap', data.per_user_daily_cap ? `${data.per_user_daily_cap} per resident` : 'None'],
                ['Created', `${data.created_by ?? '—'} · ${formatDateTime(data.created_at, timeZone)}`],
                ['Last edited', `${data.updated_by ?? '—'} · ${formatDateTime(data.updated_at, timeZone)}`],
              ].map(([label, value]) => (
                <div key={label} className="min-w-0 rounded-lg bg-canvas-raised p-3">
                  <dt className="text-xs text-muted">{label}</dt>
                  <dd className="mt-0.5 font-medium break-words text-ink">{value}</dd>
                </div>
              ))}
            </dl>
          </div>
        )}
        {activeTab === 'entries' && <EntriesTab challenge={data} />}
        {activeTab === 'participants' && <ParticipantsTab challengeId={data.id} timeZone={timeZone} />}
        {activeTab === 'revisions' && <RevisionsTab challengeId={data.id} timeZone={timeZone} />}
        {activeTab === 'rewards' && <RewardsTab challengeId={data.id} timeZone={timeZone} />}
      </Card>

      {pending && (
        <ConfirmDialog
          open
          onClose={() => setPending(null)}
          title={`${ACTIONS[pending].label}: ${data.title}`}
          message={ACTIONS[pending].message}
          confirmLabel={ACTIONS[pending].label}
          tone={ACTIONS[pending].tone}
          loading={transition.isPending}
          onConfirm={() => transition.mutate(pending)}
        />
      )}
    </div>
  )
}
