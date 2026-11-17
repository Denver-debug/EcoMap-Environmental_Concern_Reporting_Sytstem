import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Flag, Plus } from 'lucide-react'
import { useSearchParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { formatDate, formatNumber } from '../../lib/format'

const STATUS_TABS = [
  { value: '', label: 'All' },
  { value: 'draft', label: 'Drafts' },
  { value: 'scheduled', label: 'Scheduled' },
  { value: 'active', label: 'Active' },
  { value: 'paused', label: 'Paused' },
  { value: 'completed', label: 'Completed' },
  { value: 'archived', label: 'Archived' },
]

export function ChallengeManageListPage({ basePath }) {
  useDocumentTitle('Challenge management')
  const [params, setParams] = useSearchParams()
  const status = params.get('status') ?? ''
  const search = params.get('search') ?? ''
  const page = Number(params.get('page') ?? 1)
  const term = useDebouncedValue(search)

  const query = { status: status || undefined, search: term || undefined, page, per_page: 15 }
  const challenges = useQuery({
    queryKey: ['manage', 'challenges', query],
    queryFn: () => api.get('/manage/challenges', query),
    placeholderData: keepPreviousData,
  })

  const update = (next) => {
    const merged = { status, search, page: 1, ...next }
    setParams(Object.fromEntries(Object.entries(merged).filter(([key, value]) => value && !(key === 'page' && value === 1)).map(([key, value]) => [key, String(value)])), { replace: true })
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="Challenge management"
        subtitle="Configure challenges and missions without code changes. Rules lock once a challenge goes live."
        actions={
          <Button to={`${basePath}/new`} icon={Plus}>
            New challenge
          </Button>
        }
      />

      <Tabs tabs={STATUS_TABS} value={status} onChange={(value) => update({ status: value })} label="Challenge status" />

      <Card bodyClassName="p-3 sm:p-4">
        <SearchInput label="Search challenges" value={search} onChange={(value) => update({ search: value })} placeholder="Title" className="mb-3 max-w-sm" />
        {challenges.isLoading ? (
          <SkeletonList rows={4} />
        ) : challenges.isError ? (
          <ErrorState error={challenges.error} onRetry={challenges.refetch} />
        ) : challenges.data?.data?.length ? (
          <div className={challenges.isFetching ? 'opacity-70' : undefined}>
            <ResponsiveTable
              caption="Challenges"
              rows={challenges.data.data}
              rowLink={(row) => `${basePath}/${row.id}`}
              rowLabel={(row) => `Open ${row.title}`}
              columns={[
                {
                  key: 'title',
                  header: 'Challenge',
                  primary: true,
                  render: (row) => (
                    <span className="block min-w-0">
                      <span className="block break-words">{row.title}</span>
                      <span className="mt-0.5 flex flex-wrap gap-1.5 text-xs font-normal text-muted">
                        {row.type.label}
                        {row.is_demo && <Badge>Demo</Badge>}
                      </span>
                    </span>
                  ),
                },
                { key: 'scope', header: 'Scope', render: (row) => (row.scope.value === 'platform' ? 'All municipalities' : (row.municipality?.name ?? '—')) },
                { key: 'status', header: 'Status', render: (row) => <StatusBadge status={row.status} /> },
                { key: 'schedule', header: 'Schedule', render: (row) => `${formatDate(row.starts_at)} – ${formatDate(row.ends_at)}` },
                {
                  key: 'participation',
                  header: 'Participants',
                  render: (row) => `${formatNumber(row.participants_count ?? 0)} · ${formatNumber(row.completed_count ?? 0)} done · ${formatNumber(row.rewarded_count ?? 0)} rewarded`,
                },
                { key: 'reward', header: 'Reward', render: (row) => (row.reward_points ? `+${formatNumber(row.reward_points)} pts` : '—') },
              ]}
            />
            <Pagination meta={challenges.data.meta} onPageChange={(next) => update({ page: next })} />
          </div>
        ) : (
          <EmptyState
            icon={Flag}
            title="No challenges here"
            description="Create a challenge to encourage verified reporting in your municipality."
            action={<Button to={`${basePath}/new`}>New challenge</Button>}
          />
        )}
      </Card>
    </div>
  )
}
