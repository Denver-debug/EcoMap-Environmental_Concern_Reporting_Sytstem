import clsx from 'clsx'
import { CircleAlert, CircleCheck, Info, LoaderCircle, RefreshCw, TriangleAlert } from 'lucide-react'
import { Button } from './Button'

export function Spinner({ label = 'Loading', className }) {
  return (
    <span role="status" className={clsx('inline-flex items-center gap-2 text-sm text-muted', className)}>
      <LoaderCircle aria-hidden="true" className="size-5 animate-spin text-brand-600" />
      <span>{label}…</span>
    </span>
  )
}

export function PageLoader({ label = 'Loading' }) {
  return (
    <div className="flex min-h-[40vh] items-center justify-center">
      <Spinner label={label} />
    </div>
  )
}

export function Skeleton({ className }) {
  return <div aria-hidden="true" className={clsx('skeleton rounded-lg', className)} />
}

export function SkeletonList({ rows = 4 }) {
  return (
    <div role="status" aria-label="Loading" className="space-y-3">
      {Array.from({ length: rows }, (_, index) => (
        <Skeleton key={index} className="h-16 w-full" />
      ))}
    </div>
  )
}

export function EmptyState({ icon: Icon, title, description, action, className }) {
  return (
    <div className={clsx('flex flex-col items-center px-4 py-10 text-center', className)}>
      {Icon && (
        <span className="relative mb-4 inline-flex size-14 animate-float items-center justify-center rounded-2xl bg-gradient-to-br from-brand-50 to-lagoon-100 text-brand-700 shadow-[var(--shadow-card)] ring-4 ring-surface">
          <span aria-hidden="true" className="absolute -top-1 -right-1 size-3 rounded-full bg-sun-300 ring-2 ring-surface" />
          <Icon aria-hidden="true" className="size-6" />
        </span>
      )}
      <p className="font-display text-base font-bold text-ink">{title}</p>
      {description && <p className="mt-1 max-w-sm text-sm text-muted">{description}</p>}
      {action && <div className="mt-4">{action}</div>}
    </div>
  )
}

export function ErrorState({ error, onRetry, title = 'This could not be loaded', className }) {
  return (
    <div role="alert" className={clsx('flex flex-col items-center px-4 py-10 text-center', className)}>
      <span className="mb-3 inline-flex size-12 items-center justify-center rounded-full bg-danger-50 text-danger-600">
        <CircleAlert aria-hidden="true" className="size-6" />
      </span>
      <p className="text-base font-semibold text-ink">{error?.status === 403 ? 'You do not have access to this' : title}</p>
      <p className="mt-1 max-w-sm text-sm text-muted">{error?.message ?? 'Please try again.'}</p>
      {onRetry && error?.status !== 403 && error?.status !== 404 && (
        <Button variant="secondary" size="sm" icon={RefreshCw} className="mt-4" onClick={onRetry}>
          Try again
        </Button>
      )}
    </div>
  )
}

const NOTICE_TONES = {
  info: 'border-water-100 bg-water-50 text-water-700',
  attention: 'border-attention-100 bg-attention-50 text-attention-700',
  danger: 'border-danger-100 bg-danger-50 text-danger-700',
  success: 'border-success-200 bg-success-50 text-success-800',
}

const NOTICE_ICONS = { info: Info, attention: TriangleAlert, danger: CircleAlert, success: CircleCheck }

export function Notice({ tone = 'info', title, children, className, icon }) {
  const Icon = icon ?? NOTICE_ICONS[tone]

  return (
    <div className={clsx('flex gap-3 rounded-xl border px-4 py-3 text-sm', NOTICE_TONES[tone], className)}>
      <Icon aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
      <div className="min-w-0 leading-5">
        {title && <p className="font-semibold">{title}</p>}
        {children && <div className={clsx(title && 'mt-0.5', 'opacity-95')}>{children}</div>}
      </div>
    </div>
  )
}

/**
 * Shown wherever demonstration records are in scope, so sample data is
 * never mistaken for live municipal records.
 */
export function DemoBanner({ show = true, scope, className }) {
  if (!show) return null

  return (
    <p className={clsx('eyebrow text-[11px] leading-5 tracking-wider', className)}>
      Demonstration data · Not live municipal records
      {scope && <span className="text-muted normal-case"> · {scope}</span>}
    </p>
  )
}

export function FormError({ error }) {
  if (!error) return null
  const fieldCount = Object.keys(error.errors ?? {}).length

  return (
    <Notice tone="danger" title={fieldCount ? 'Please check the highlighted fields.' : 'Something went wrong'}>
      {fieldCount ? null : error.message}
    </Notice>
  )
}
