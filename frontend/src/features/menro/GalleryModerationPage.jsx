import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Check, EyeOff, Images, Plus, Star, StarOff, X } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Notice, SkeletonList } from '../../components/ui/feedback'
import { TextareaField } from '../../components/ui/inputs'
import { Modal } from '../../components/ui/Modal'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime, formatNumber } from '../../lib/format'
import { beforeAfterPair } from '../../lib/gallery'
import { AuthorChip } from '../gallery/AuthorChip'
import { BeforeAfter } from '../gallery/BeforeAfter'
import { RankMedal } from '../gallery/GalleryCard'

const TABS = [
  { value: 'pending', label: 'Waiting for review' },
  { value: 'approved', label: 'In the gallery' },
  { value: 'rejected', label: 'Not approved' },
  { value: 'removed', label: 'Removed' },
]

/** Reject and remove need a reason the author reads. */
const NOTE_ACTIONS = {
  reject: { title: 'Do not approve this post?', confirm: 'Do not approve', hint: 'For example: the photo does not show the cleaned area.' },
  remove: { title: 'Remove this post from the gallery?', confirm: 'Remove post', hint: 'For example: a person in the photo asked for it to be taken down. EcoPoints already credited stay.' },
}

function PostMedia({ post }) {
  const pair = beforeAfterPair(post)
  if (pair) return <BeforeAfter before={pair.before} after={pair.after} title={post.title} />

  return (
    <div className="grid grid-cols-2 gap-2">
      {post.media.map((item) =>
        item.type === 'video' ? (
          <video key={item.id} src={item.url} poster={item.thumbnail_url ?? undefined} controls playsInline preload="metadata" className="col-span-2 aspect-video w-full rounded-xl bg-nav-deep object-contain">
            <track kind="captions" />
          </video>
        ) : (
          <a key={item.id} href={item.url} target="_blank" rel="noreferrer" className={post.media.length === 1 ? 'col-span-2' : undefined}>
            <img src={item.thumbnail_url ?? item.url} alt={post.title} loading="lazy" className="aspect-[4/3] w-full rounded-xl object-cover ring-1 ring-line" />
          </a>
        ),
      )}
    </div>
  )
}

function ReviewCard({ post, timeZone, onReview, busy }) {
  const canReview = post.permissions.can_review

  return (
    <Card>
      <div className="grid grid-cols-1 gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        <PostMedia post={post} />
        <div className="flex min-w-0 flex-col gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone={post.kind.value === 'contest_entry' ? 'sun' : 'brand'}>{post.kind.label}</Badge>
            <StatusBadge status={post.status} />
            {post.contest_rank && <RankMedal rank={post.contest_rank} />}
            {post.featured && <Badge tone="sun">Featured</Badge>}
          </div>
          <div className="min-w-0">
            <h2 className="text-lg font-semibold break-words">{post.title}</h2>
            <DemoBanner show={post.is_demo} />
            {post.caption && <p className="mt-1 text-sm break-words whitespace-pre-line text-ink-soft">{post.caption}</p>}
            <p className="mt-2 text-xs text-muted">
              {[post.location_name, post.barangay ? `Brgy. ${post.barangay.name}` : null, post.municipality?.name].filter(Boolean).join(', ')}
              {' · '}
              {formatDateTime(post.created_at, timeZone)}
              {post.status.value === 'approved' && ` · ${formatNumber(post.cheers_count)} cheers`}
            </p>
            {post.challenge && <p className="mt-1 text-xs font-semibold text-sun-800">Entry to {post.challenge.title}</p>}
          </div>
          <AuthorChip author={post.author} />
          {post.review_note && post.status.value !== 'approved' && (
            <Notice tone="attention" title="Reason given">
              {post.review_note}
            </Notice>
          )}

          {canReview && (
            <div className="mt-auto flex flex-wrap gap-2 pt-1">
              {post.status.value === 'pending' && (
                <>
                  <Button size="sm" icon={Check} loading={busy === 'approve'} onClick={() => onReview(post, 'approve')}>
                    Approve
                  </Button>
                  <Button size="sm" variant="danger-outline" icon={X} onClick={() => onReview(post, 'reject')}>
                    Do not approve
                  </Button>
                </>
              )}
              {post.status.value === 'approved' && (
                <>
                  <Button size="sm" variant="secondary" icon={post.featured ? StarOff : Star} loading={busy === 'feature' || busy === 'unfeature'} onClick={() => onReview(post, post.featured ? 'unfeature' : 'feature')}>
                    {post.featured ? 'Unfeature' : 'Feature'}
                  </Button>
                  <Button size="sm" variant="ghost" icon={EyeOff} onClick={() => onReview(post, 'remove')}>
                    Remove
                  </Button>
                </>
              )}
            </div>
          )}
          {!canReview && post.status.value === 'pending' && <p className="mt-auto text-xs text-muted">A MENRO administrator reviews posts.</p>}
        </div>
      </div>
    </Card>
  )
}

/**
 * The review queue for gallery posts. Approving a clean-up pays the
 * clean-up point rule; nobody reviews their own post.
 */
export function GalleryModerationPage({ basePath }) {
  useDocumentTitle('Gallery review')
  const { municipality } = useStaffMunicipality()
  const { user } = useAuth()
  const toast = useToast()
  const { burst } = useCelebration()
  const queryClient = useQueryClient()
  const [params, setParams] = useSearchParams()
  const [pending, setPending] = useState(null)
  const [note, setNote] = useState('')
  const status = TABS.some((item) => item.value === params.get('status')) ? params.get('status') : 'pending'
  const search = params.get('search') ?? ''
  const page = Number(params.get('page') ?? 1)
  const term = useDebouncedValue(search)
  const timeZone = municipality?.timezone

  const query = { status, municipality_id: municipality?.id, search: term || undefined, page, per_page: 10 }
  const posts = useQuery({
    queryKey: ['manage', 'gallery', query],
    queryFn: () => api.get('/manage/gallery', query),
    placeholderData: keepPreviousData,
    enabled: Boolean(municipality?.id),
  })

  const review = useMutation({
    mutationFn: ({ post, action, reason }) => api.post(`/manage/gallery/${post.id}/review`, { action, note: reason || undefined }),
    onSuccess: (response, { action }) => {
      queryClient.invalidateQueries({ queryKey: ['manage', 'gallery'] })
      queryClient.invalidateQueries({ queryKey: ['gallery'] })
      setPending(null)
      setNote('')
      if (action === 'approve') {
        burst()
        toast.success(response.meta.points_awarded > 0 ? `Approved. The author earned ${response.meta.points_awarded} EcoPoints.` : 'Approved. It is in the gallery now.')
      } else {
        toast.success({ reject: 'The author was told why.', remove: 'Removed from the gallery. The author was told why.', feature: 'Featured at the top of the gallery.', unfeature: 'No longer featured.' }[action])
      }
    },
    onError: (error) => {
      if (!error.field?.('note')) toast.error(error.field?.('action') ?? error.message)
    },
  })

  const onReview = (post, action) => {
    if (NOTE_ACTIONS[action]) {
      review.reset()
      setPending({ post, action })
    } else {
      review.mutate({ post, action })
    }
  }

  const update = (next) => {
    const merged = { status, search, page: 1, ...next }
    setParams(Object.fromEntries(Object.entries(merged).filter(([key, value]) => value && !(key === 'page' && value === 1) && !(key === 'status' && value === 'pending')).map(([key, value]) => [key, String(value)])), { replace: true })
  }

  return (
    <div className="space-y-5">
      <PageHeader
        title="Gallery review"
        subtitle={`${municipality?.name ?? ''} · Approve clean-ups and contest entries before residents see them`}
        actions={
          <Button to={`${basePath}/new`} icon={Plus}>
            Post a MENRO update
          </Button>
        }
      />

      <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <Tabs tabs={TABS} value={status} onChange={(value) => update({ status: value })} label="Review status" />
        <SearchInput label="Search posts" value={search} onChange={(value) => update({ search: value })} placeholder="Title or place" className="lg:max-w-xs" />
      </div>

      {!user?.abilities?.moderate_gallery && (
        <Notice tone="info">You can see the queue; MENRO administrators approve posts, because approval pays EcoPoints.</Notice>
      )}

      {posts.isLoading ? (
        <SkeletonList rows={3} />
      ) : posts.isError ? (
        <ErrorState error={posts.error} onRetry={posts.refetch} />
      ) : posts.data?.data?.length ? (
        <div className={posts.isPlaceholderData ? 'space-y-4 opacity-60' : 'space-y-4'}>
          {posts.data.data.map((post) => (
            <ReviewCard key={post.id} post={post} timeZone={timeZone} onReview={onReview} busy={review.isPending && review.variables?.post.id === post.id ? review.variables.action : null} />
          ))}
          <Pagination meta={posts.data.meta} onPageChange={(next) => update({ page: next })} />
        </div>
      ) : (
        <Card>
          <EmptyState icon={Images} title={status === 'pending' ? 'All caught up' : 'Nothing here'} description={status === 'pending' ? 'New clean-ups and contest entries appear here for review.' : undefined} />
        </Card>
      )}

      {pending && (
        <Modal
          open
          onClose={() => setPending(null)}
          title={NOTE_ACTIONS[pending.action].title}
          description={pending.post.title}
          size="sm"
          footer={
            <>
              <Button variant="secondary" onClick={() => setPending(null)} disabled={review.isPending}>
                Cancel
              </Button>
              <Button variant="danger" loading={review.isPending} onClick={() => review.mutate({ ...pending, reason: note.trim() })}>
                {NOTE_ACTIONS[pending.action].confirm}
              </Button>
            </>
          }
        >
          <TextareaField
            label="Reason for the author"
            required
            rows={3}
            maxLength={500}
            value={note}
            onChange={(event) => setNote(event.target.value)}
            hint={NOTE_ACTIONS[pending.action].hint}
            error={review.error?.field?.('note')}
          />
        </Modal>
      )}
    </div>
  )
}
