import clsx from 'clsx'
import { Columns2, Crown, ImageOff, Medal, Play, Star } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { formatRelative } from '../../lib/format'
import { coverMedia, medalTone, ordinal } from '../../lib/gallery'
import { AuthorChip } from './AuthorChip'
import { CheerButton } from './CheerButton'

export function RankMedal({ rank, className, size = 'sm' }) {
  const Icon = rank === 1 ? Crown : Medal

  return (
    <span
      className={clsx(
        'inline-flex items-center gap-1 rounded-full font-bold shadow-sm ring-2 ring-surface',
        size === 'lg' ? 'px-3 py-1 text-sm' : 'px-2 py-0.5 text-xs',
        medalTone(rank),
        className,
      )}
    >
      <Icon aria-hidden="true" className={size === 'lg' ? 'size-4' : 'size-3.5'} />
      {ordinal(rank)} place
    </span>
  )
}

/**
 * One post in the gallery grid. The picture and title open the post; the
 * cheer button works in place. `showStatus` shows the review state, for a
 * person's own posts.
 */
export function GalleryCard({ post, to, showStatus = false }) {
  const cover = coverMedia(post)

  return (
    <article className="card group relative flex min-w-0 flex-col overflow-hidden">
      <Link to={to} className="relative block aspect-[4/3] overflow-hidden bg-canvas" aria-label={post.title}>
        {cover?.thumbnail_url ? (
          <img
            src={cover.thumbnail_url}
            alt=""
            loading="lazy"
            className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.04]"
          />
        ) : post.has_video ? (
          <span className="palette-light flex size-full items-center justify-center bg-gradient-to-br from-lagoon-300 to-water-500 text-white">
            <Play aria-hidden="true" className="size-10 fill-current" />
          </span>
        ) : (
          <span className="flex size-full items-center justify-center text-faint">
            <ImageOff aria-hidden="true" className="size-8" />
          </span>
        )}
        {post.has_video && cover?.thumbnail_url && (
          <span aria-hidden="true" className="absolute top-1/2 left-1/2 inline-flex size-12 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-nav-deep/70 text-white backdrop-blur-sm transition-transform group-hover:scale-110">
            <Play className="size-5 fill-current" />
          </span>
        )}
        <span className="absolute inset-x-2 top-2 flex flex-wrap items-start gap-1.5">
          {post.contest_rank && <RankMedal rank={post.contest_rank} />}
          {post.featured && (
            <span className="palette-light inline-flex items-center gap-1 rounded-full bg-sun-300 px-2 py-0.5 text-xs font-bold text-sun-900 shadow-sm">
              <Star aria-hidden="true" className="size-3.5 fill-current" />
              Featured
            </span>
          )}
          {post.has_before_after && (
            <span className="inline-flex items-center gap-1 rounded-full bg-nav-deep/75 px-2 py-0.5 text-xs font-semibold text-white">
              <Columns2 aria-hidden="true" className="size-3.5" />
              Before &amp; after
            </span>
          )}
        </span>
      </Link>

      <div className="flex flex-1 flex-col gap-3 p-4">
        <div className="min-w-0">
          <div className="mb-1.5 flex flex-wrap items-center gap-1.5">
            <Badge tone={post.kind.value === 'contest_entry' ? 'sun' : 'brand'}>{post.kind.value === 'contest_entry' ? 'Contest entry' : 'Clean-up'}</Badge>
            {showStatus && post.status.value !== 'approved' && <StatusBadge status={post.status} />}
            {post.is_demo && <Badge>Demo</Badge>}
          </div>
          <h3 className="line-clamp-2 font-semibold break-words text-ink">
            <Link to={to} className="hover:text-brand-700">
              {post.title}
            </Link>
          </h3>
        </div>
        <AuthorChip author={post.author} />
        <div className="mt-auto flex items-center justify-between gap-2 border-t border-line pt-3">
          <span className="min-w-0 truncate text-xs text-muted">
            {[post.barangay ? `Brgy. ${post.barangay.name}` : post.municipality?.name, formatRelative(post.published_at ?? post.created_at)].filter(Boolean).join(' · ')}
          </span>
          {post.status.value === 'approved' && <CheerButton post={post} className="shrink-0" />}
        </div>
      </div>
    </article>
  )
}
