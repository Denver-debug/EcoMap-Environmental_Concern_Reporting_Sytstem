import { ChevronRight, ImageOff, MapPin } from 'lucide-react'
import { Link } from 'react-router'
import { StatusBadge } from '../../components/ui/Badge'
import { formatDateTime } from '../../lib/format'
import { DynamicIcon } from '../../components/ui/DynamicIcon'

export function ReportListItem({ report, to, timeZone, showReporter = false, extra }) {
  return (
    <Link to={to} className="group flex min-w-0 items-center gap-3 rounded-xl p-2.5 transition-colors hover:bg-brand-50/60 sm:gap-4">
      <span className="relative size-14 shrink-0 overflow-hidden rounded-lg bg-canvas ring-1 ring-line">
        {report.cover_photo_url ? (
          <img src={report.cover_thumbnail_url ?? report.cover_photo_url} alt="" loading="lazy" className="size-full object-cover" />
        ) : (
          <span className="flex size-full items-center justify-center text-faint">
            <ImageOff aria-hidden="true" className="size-5" />
          </span>
        )}
        <span className="absolute -right-0.5 -bottom-0.5 inline-flex size-6 items-center justify-center rounded-full bg-surface text-brand-700 ring-1 ring-line">
          <DynamicIcon name={report.category?.icon} className="size-3.5" />
        </span>
      </span>
      <span className="min-w-0 flex-1">
        <span className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span className="truncate font-semibold text-ink">{report.category?.name}</span>
          <StatusBadge status={report.status} />
        </span>
        <span className="mt-0.5 flex min-w-0 items-center gap-1 text-xs text-muted">
          <span className="shrink-0 font-mono">{report.reference}</span>
          <span aria-hidden="true">·</span>
          <MapPin aria-hidden="true" className="size-3 shrink-0" />
          <span className="truncate">{report.barangay?.name ?? report.municipality?.name ?? 'Location pinned'}</span>
        </span>
        <span className="mt-0.5 block truncate text-xs text-faint">
          {formatDateTime(report.submitted_at, timeZone)}
          {showReporter && report.reporter ? ` · ${report.reporter.name}` : ''}
        </span>
        {extra && <span className="mt-1 flex flex-wrap gap-1.5">{extra}</span>}
      </span>
      <ChevronRight aria-hidden="true" className="size-4 shrink-0 text-faint transition-transform group-hover:translate-x-0.5" />
    </Link>
  )
}
