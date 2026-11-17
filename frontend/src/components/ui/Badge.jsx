import clsx from 'clsx'
import { TONE_CLASSES, statusTone } from '../../lib/status'

export function Badge({ tone = 'neutral', children, className, dot = false }) {
  return (
    <span
      className={clsx(
        'inline-flex max-w-full items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ring-1 ring-inset',
        TONE_CLASSES[tone],
        className,
      )}
    >
      {dot && <span aria-hidden="true" className="size-1.5 shrink-0 rounded-full bg-current" />}
      <span className="truncate">{children}</span>
    </span>
  )
}

/** Accepts the API status shape ({ value, label }) or a plain value. */
export function StatusBadge({ status, className }) {
  if (!status) return null
  const value = typeof status === 'string' ? status : status.value
  const label = typeof status === 'string' ? status : status.label

  return (
    <Badge tone={statusTone(value)} dot className={className}>
      {label}
    </Badge>
  )
}
