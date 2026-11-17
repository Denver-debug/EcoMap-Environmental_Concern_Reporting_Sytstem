import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Archive, ArrowLeft, CircleCheck, Coins, Copy, Gift, Pause, Pencil, Play, Send, Square, Undo2, Users } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Notice, PageLoader, SkeletonList } from '../../components/ui/feedback'
import { ConfirmDialog } from '../../components/ui/Modal'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'

const ACTIONS = {
  publish: { label: 'Publish', icon: Send, message: 'Residents will see this challenge. It becomes active at its start time (or now if the start has passed). Rules lock once it is active.' },
  unpublish: { label: 'Return to draft', icon: Undo2, message: 'The challenge is hidden from residents and becomes editable again.' },
  start: { label: 'Start now', icon: Play, message: 'The challenge starts immediately. The start time is moved to now and recorded in the revision history.' },
  pause: { label: 'Pause', icon: Pause, message: 'Reports verified while paused do not count. Existing progress and rewards are kept.' },
  resume: { label: 'Resume', icon: Play, message: 'Verified reports start counting again.' },
  complete: { label: 'End challenge', icon: Square, tone: 'danger', message: 'The challenge ends now. Ranked rewards are issued and the final standings are frozen. This cannot be undone.' },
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

export function ChallengeManageDetailPage({ basePath }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [tab, setTab] = useState('overview')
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
          { value: 'participants', label: 'Participants', count: data.participants_count },
          { value: 'revisions', label: 'Revision history' },
          { value: 'rewards', label: 'Rewards issued' },
        ]}
        value={tab}
        onChange={setTab}
        label="Challenge details"
      />

      <Card>
        {tab === 'overview' && (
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
                ['What counts', `${data.target_value} ${data.metric.label.toLowerCase()}`],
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
        {tab === 'participants' && <ParticipantsTab challengeId={data.id} timeZone={timeZone} />}
        {tab === 'revisions' && <RevisionsTab challengeId={data.id} timeZone={timeZone} />}
        {tab === 'rewards' && <RewardsTab challengeId={data.id} timeZone={timeZone} />}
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
