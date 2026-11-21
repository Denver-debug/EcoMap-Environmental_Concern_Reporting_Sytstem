import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Camera, ChevronRight, Images, Plus, Trophy } from 'lucide-react'
import { Link, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, SkeletonList } from '../../components/ui/feedback'
import { FilterSelect } from '../../components/ui/inputs'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { formatDate } from '../../lib/format'
import { KIND_FILTERS, SORTS } from '../../lib/gallery'
import { barangaysQuery } from '../../lib/queries'
import { GalleryCard } from './GalleryCard'

const VIEWS = [
  { value: 'all', label: 'Latest' },
  { value: 'featured', label: 'Featured' },
  { value: 'winners', label: 'Contest winners' },
  { value: 'mine', label: 'My posts' },
]

const EMPTY = {
  all: { title: 'No posts yet', description: 'Be the first to share a place you helped clean.' },
  featured: { title: 'Nothing featured yet', description: 'MENRO features standout clean-ups here.' },
  winners: { title: 'No winners yet', description: 'Winning photos appear here when MENRO announces contest results.' },
  mine: { title: 'You have not posted yet', description: 'Share a clean-up: MENRO reviews it, and approved clean-ups earn EcoPoints.' },
}

/** Photo contests open right now, as a call to enter. */
function OpenContests({ timeZone }) {
  const { features } = useSettings()
  const contests = useQuery({
    queryKey: ['challenges', { filter: 'active', type: 'photo_contest', per_page: 3 }],
    queryFn: () => api.get('/challenges', { filter: 'active', type: 'photo_contest', per_page: 3 }).then((response) => response.data),
    enabled: features.challenges,
  })

  if (!contests.data?.length) return null

  return (
    <ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
      {contests.data.map((contest) => (
        <li key={contest.id}>
          <Link
            to={`/app/missions/${contest.id}`}
            className="palette-light group flex items-center gap-3 rounded-2xl bg-gradient-to-r from-sun-100 via-sun-50 to-coral-50 p-4 ring-1 ring-sun-200 transition-transform hover:-translate-y-0.5"
          >
            <span className="inline-flex size-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sun-300 to-coral-400 text-sun-900 shadow-sm">
              <Trophy aria-hidden="true" className="size-5" />
            </span>
            <span className="min-w-0 flex-1">
              <span className="block text-xs font-semibold tracking-wide text-sun-800 uppercase">Photo contest · open</span>
              <span className="block truncate font-semibold text-ink">{contest.title}</span>
              <span className="block text-xs text-ink-soft">Enter by {formatDate(contest.ends_at, timeZone)}</span>
            </span>
            <ChevronRight aria-hidden="true" className="size-5 shrink-0 text-sun-800 transition-transform group-hover:translate-x-0.5" />
          </Link>
        </li>
      ))}
    </ul>
  )
}

export function GalleryPage() {
  useDocumentTitle('Gallery')
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const view = VIEWS.some((item) => item.value === params.get('view')) ? params.get('view') : 'all'
  const kind = params.get('kind') ?? ''
  const barangayId = params.get('barangay') ?? ''
  const sort = params.get('sort') ?? 'latest'
  const page = Number(params.get('page') ?? 1)
  const timeZone = user?.municipality?.timezone

  const update = (changes) => {
    const next = { view, kind, barangay: barangayId, sort, page: '1', ...changes }
    setParams(Object.fromEntries(Object.entries(next).filter(([key, value]) => value && !(key === 'view' && value === 'all') && !(key === 'sort' && value === 'latest') && !(key === 'page' && value === '1'))), { replace: true })
  }

  const barangays = useQuery(barangaysQuery(user?.municipality?.id))
  const query = { view, kind: kind || undefined, barangay_id: view === 'mine' ? undefined : barangayId || undefined, sort: view === 'mine' ? undefined : sort, page, per_page: 12 }
  const posts = useQuery({
    queryKey: ['gallery', 'list', query],
    queryFn: () => api.get('/gallery', query),
    placeholderData: keepPreviousData,
  })

  return (
    <div className="space-y-5">
      <PageHeader
        title="Gallery"
        subtitle={`Clean-ups and contest photos from ${user?.municipality?.name ?? 'your community'}`}
        actions={
          <Button to="/app/gallery/new" icon={Plus}>
            Share a clean-up
          </Button>
        }
      />

      <OpenContests timeZone={timeZone} />

      <Tabs tabs={VIEWS} value={view} onChange={(value) => update({ view: value })} label="Gallery sections" />

      {view !== 'winners' && (
        <div className="grid grid-cols-1 gap-3 min-[480px]:grid-cols-3 sm:max-w-2xl">
          <FilterSelect label="Show" value={kind} onChange={(event) => update({ kind: event.target.value })} options={KIND_FILTERS} />
          {view !== 'mine' && (
            <>
              <FilterSelect
                label="Barangay"
                value={barangayId}
                onChange={(event) => update({ barangay: event.target.value })}
                options={[{ value: '', label: 'All barangays' }, ...(barangays.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))]}
              />
              <FilterSelect label="Sort" value={sort} onChange={(event) => update({ sort: event.target.value })} options={SORTS} />
            </>
          )}
        </div>
      )}

      <section aria-label="Posts">
        {posts.isLoading ? (
          <SkeletonList rows={3} />
        ) : posts.isError ? (
          <ErrorState error={posts.error} onRetry={posts.refetch} />
        ) : posts.data?.data?.length ? (
          <>
            <div className={posts.isPlaceholderData ? 'grid grid-cols-1 gap-4 opacity-60 transition-opacity sm:grid-cols-2 xl:grid-cols-3' : 'grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3'}>
              {posts.data.data.map((post) => (
                <GalleryCard key={post.id} post={post} to={`/app/gallery/${post.id}`} showStatus={view === 'mine'} />
              ))}
            </div>
            <Pagination meta={posts.data.meta} onPageChange={(next) => update({ page: String(next) })} />
          </>
        ) : (
          <Card>
            <EmptyState
              icon={view === 'winners' ? Trophy : view === 'mine' ? Camera : Images}
              title={EMPTY[view].title}
              description={EMPTY[view].description}
              action={view !== 'winners' && <Button to="/app/gallery/new" size="sm" icon={Plus}>Share a clean-up</Button>}
            />
          </Card>
        )}
      </section>
    </div>
  )
}
