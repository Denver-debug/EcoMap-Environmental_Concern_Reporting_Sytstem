import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Flag, Landmark, Link2, MapPin, Star, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import { beforeAfterPair } from '../../lib/gallery'
import { AuthorChip } from './AuthorChip'
import { BeforeAfter } from './BeforeAfter'
import { CheerButton } from './CheerButton'
import { RankMedal } from './GalleryCard'

const STATUS_NOTES = {
  pending: { tone: 'info', title: 'Waiting for MENRO review', body: 'Only you and MENRO can see this post until it is approved.' },
  rejected: { tone: 'danger', title: 'MENRO did not approve this post' },
  removed: { tone: 'attention', title: 'MENRO removed this post from the gallery' },
}

function MediaViewer({ post }) {
  const [active, setActive] = useState(null)
  const pair = beforeAfterPair(post)
  const rest = post.media.filter((item) => !pair || (item.id !== pair.before.id && item.id !== pair.after.id))

  return (
    <div className="space-y-3">
      {pair && <BeforeAfter before={pair.before} after={pair.after} title={post.title} />}
      {rest.map((item, index) =>
        item.type === 'video' ? (
          <video
            key={item.id}
            src={item.url}
            poster={item.thumbnail_url ?? undefined}
            controls
            playsInline
            preload="metadata"
            className="aspect-video w-full rounded-2xl bg-nav-deep object-contain ring-1 ring-line"
          >
            <track kind="captions" />
          </video>
        ) : (
          <button
            key={item.id}
            type="button"
            onClick={() => setActive(item)}
            className="group block w-full overflow-hidden rounded-2xl bg-canvas ring-1 ring-line focus-visible:ring-2 focus-visible:ring-brand-500"
          >
            <img src={item.url} alt={`${post.title}, photo ${index + 1}`} className="max-h-[70dvh] w-full object-cover transition-transform duration-500 group-hover:scale-[1.01]" />
          </button>
        ),
      )}

      <Modal open={Boolean(active)} onClose={() => setActive(null)} title={post.title} size="lg">
        {active && <img src={active.url} alt={post.title} className="max-h-[70dvh] w-full rounded-lg object-contain" />}
      </Modal>
    </div>
  )
}

export function GalleryPostPage({ backTo = '/app/gallery' }) {
  const { id } = useParams()
  const { user } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [confirmDelete, setConfirmDelete] = useState(false)
  const timeZone = user?.municipality?.timezone

  const post = useQuery({
    queryKey: ['gallery', 'detail', Number(id)],
    queryFn: () => api.get(`/gallery/${id}`).then((response) => response.data),
  })
  useDocumentTitle(post.data?.title ?? 'Gallery post')

  const remove = useMutation({
    mutationFn: () => api.delete(`/gallery/${id}`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['gallery'] })
      toast.info('Your post was deleted.')
      navigate(backTo, { replace: true })
    },
    onError: (error) => toast.error(error.message),
  })

  async function share() {
    const url = window.location.href
    try {
      if (navigator.share) await navigator.share({ title: post.data.title, url })
      else {
        await navigator.clipboard.writeText(url)
        toast.success('Link copied. People need to sign in to see it.')
      }
    } catch {
      // Sharing was cancelled.
    }
  }

  if (post.isLoading) return <PageLoader label="Loading post" />
  if (post.isError) return <ErrorState error={post.error} onRetry={post.refetch} />

  const data = post.data
  const note = data.author.is_me ? STATUS_NOTES[data.status.value] : null

  return (
    <div className="space-y-5">
      <Link to={backTo} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Gallery
      </Link>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <div className="min-w-0">
          <MediaViewer post={data} />
        </div>

        <div className="min-w-0 space-y-5 lg:sticky lg:top-20 lg:self-start">
          {note && (
            <Notice tone={note.tone} title={note.title}>
              {data.review_note ?? note.body}
            </Notice>
          )}

          <Card>
            <div className="flex flex-wrap items-center gap-2">
              <Badge tone={data.kind.value === 'contest_entry' ? 'sun' : 'brand'}>{data.kind.label}</Badge>
              {data.contest_rank && <RankMedal rank={data.contest_rank} />}
              {data.featured && (
                <Badge tone="sun">
                  <Star aria-hidden="true" className="inline size-3 fill-current" /> Featured by MENRO
                </Badge>
              )}
              {data.status.value !== 'approved' && <StatusBadge status={data.status} />}
            </div>
            <h1 className="mt-3 text-2xl font-bold tracking-tight break-words">{data.title}</h1>
            <DemoBanner show={data.is_demo} className="mt-1" />
            {data.caption && <p className="mt-3 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.caption}</p>}

            <ul className="mt-4 space-y-2 text-sm text-ink-soft">
              {(data.location_name || data.barangay) && (
                <li className="flex items-start gap-2">
                  <MapPin aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <span className="min-w-0 break-words">
                    {[data.location_name, data.barangay ? `Brgy. ${data.barangay.name}` : null, data.municipality?.name].filter(Boolean).join(', ')}
                  </span>
                </li>
              )}
              {data.barangay && (
                <li className="flex items-start gap-2">
                  <Landmark aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <Link to={`/app/barangays/${data.barangay.id}`} className="font-semibold text-brand-700 hover:underline">
                    See Barangay {data.barangay.name}
                  </Link>
                </li>
              )}
              {data.challenge && (
                <li className="flex items-start gap-2">
                  <Flag aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <Link to={`/app/missions/${data.challenge.id}`} className="font-semibold text-brand-700 hover:underline">
                    {data.challenge.title}
                  </Link>
                </li>
              )}
            </ul>

            <div className="mt-5 border-t border-line pt-4">
              <AuthorChip author={data.author} size="lg" />
              <p className="mt-2 text-xs text-muted">Shared {formatDateTime(data.published_at ?? data.created_at, timeZone, { withYear: true })}</p>
            </div>

            <div className="mt-5 flex flex-wrap items-center gap-2">
              {data.status.value === 'approved' && <CheerButton post={data} size="lg" />}
              {data.status.value === 'approved' && (
                <Button variant="secondary" icon={Link2} onClick={share}>
                  Share
                </Button>
              )}
              {data.permissions.can_delete && (
                <Button variant="ghost" icon={Trash2} onClick={() => setConfirmDelete(true)} className="ml-auto text-danger-700">
                  Delete
                </Button>
              )}
            </div>
          </Card>
        </div>
      </div>

      <ConfirmDialog
        open={confirmDelete}
        onClose={() => setConfirmDelete(false)}
        onConfirm={() => remove.mutate()}
        loading={remove.isPending}
        tone="danger"
        title="Delete this post?"
        message="The photos and videos are deleted for good. EcoPoints already credited for it stay."
        confirmLabel="Delete post"
      />
    </div>
  )
}
