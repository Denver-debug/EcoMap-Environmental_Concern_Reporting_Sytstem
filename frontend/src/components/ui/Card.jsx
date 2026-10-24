import clsx from 'clsx'
import { ArrowRight } from 'lucide-react'
import { Link } from 'react-router'

export function Card({ as: Tag = 'section', title, description, actions, children, className, bodyClassName, padded = true, titleAs: Heading = 'h2' }) {
  const hasHeader = title || actions

  return (
    <Tag className={clsx('card min-w-0', className)}>
      {hasHeader && (
        <header className="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 px-4 pt-4 sm:px-5 sm:pt-5">
          <div className="min-w-0">
            {title && <Heading className="text-base leading-6 font-semibold">{title}</Heading>}
            {description && <p className="mt-0.5 text-sm text-muted">{description}</p>}
          </div>
          {actions && <div className="flex shrink-0 flex-wrap items-center gap-2">{actions}</div>}
        </header>
      )}
      <div className={clsx(padded && 'p-4 sm:p-5', hasHeader && padded && 'pt-3 sm:pt-4', bodyClassName)}>{children}</div>
    </Tag>
  )
}

const STAT_TONES = {
  default: 'bg-white',
  dark: 'bg-forest-900 text-white border-forest-900 [&_.stat-label]:text-white/75 [&_.stat-hint]:text-white/70 [&_.stat-value]:text-white',
  attention: 'bg-white [&_.stat-value]:text-attention-700',
}

export function StatCard({ label, value, hint, tone = 'default', icon: Icon, to, className }) {
  const body = (
    <>
      <div className="flex items-start justify-between gap-3">
        <p className="stat-label text-sm font-medium text-muted">{label}</p>
        {Icon && <Icon aria-hidden="true" className="size-5 shrink-0 text-brand-600" />}
      </div>
      <p className="stat-value tabular mt-2 text-3xl leading-none font-semibold tracking-tight text-ink">{value}</p>
      {hint && <p className="stat-hint mt-2 text-sm text-muted">{hint}</p>}
    </>
  )

  const classes = clsx('card block min-w-0 p-4 sm:p-5', STAT_TONES[tone], className)

  if (to) {
    return (
      <Link to={to} className={clsx(classes, 'transition-shadow hover:shadow-[var(--shadow-raised)]')}>
        {body}
      </Link>
    )
  }

  return <div className={classes}>{body}</div>
}

export function CardLink({ to, children }) {
  return (
    <Link to={to} className="inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800">
      {children}
      <ArrowRight aria-hidden="true" className="size-4" />
    </Link>
  )
}
