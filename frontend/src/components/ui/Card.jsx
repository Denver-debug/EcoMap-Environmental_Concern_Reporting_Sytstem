import clsx from 'clsx'
import { ArrowRight, ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router'
import { AnimatedNumber } from './AnimatedNumber'

export function Card({ ref, as: Tag = 'section', title, description, actions, children, className, bodyClassName, padded = true, titleAs: Heading = 'h2' }) {
  const hasHeader = title || actions

  return (
    <Tag ref={ref} className={clsx('card min-w-0', className)}>
      {hasHeader && (
        <header className="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 px-4 pt-4 sm:px-5 sm:pt-5">
          <div className="min-w-0">
            {title && <Heading className="text-base leading-6 font-bold">{title}</Heading>}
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
  default: 'bg-surface',
  dark: 'surface-hero border-transparent [&_.stat-label]:text-white/85 [&_.stat-hint]:text-white/80 [&_.stat-value]:text-white [&_.stat-icon]:bg-white/15 [&_.stat-icon]:text-white',
  points: 'surface-sun border-transparent [&_.stat-label]:text-sun-900 [&_.stat-hint]:text-sun-900/80 [&_.stat-value]:text-ink [&_.stat-icon]:bg-surface/60 [&_.stat-icon]:text-sun-800',
  attention: 'bg-surface [&_.stat-value]:text-attention-700 [&_.stat-icon]:bg-attention-50 [&_.stat-icon]:text-attention-600',
}

/** Icon chip colours, so a row of stats reads at a glance. */
const STAT_ACCENTS = {
  brand: 'bg-brand-50 text-brand-600',
  lagoon: 'bg-lagoon-50 text-lagoon-700',
  water: 'bg-water-50 text-water-600',
  sun: 'bg-sun-100 text-sun-700',
  coral: 'bg-coral-50 text-coral-600',
  attention: 'bg-attention-50 text-attention-600',
}

export function StatCard({ label, value, hint, tone = 'default', icon: Icon, accent = 'brand', to, className }) {
  const body = (
    <>
      <div className="flex items-start justify-between gap-3">
        <p className="stat-label text-sm font-medium text-muted">{label}</p>
        {Icon ? (
          <span
            className={clsx(
              'stat-icon inline-flex size-9 shrink-0 items-center justify-center rounded-xl transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-6',
              STAT_ACCENTS[accent],
            )}
          >
            <Icon aria-hidden="true" className="size-4.5" />
          </span>
        ) : (
          to && (
            <ArrowUpRight
              aria-hidden="true"
              className="size-4 shrink-0 text-faint opacity-0 transition-all duration-200 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-brand-600 group-hover:opacity-100"
            />
          )
        )}
      </div>
      <p className="stat-value tabular mt-2 font-display text-3xl leading-none font-bold tracking-tight text-ink">
        <AnimatedNumber value={value} />
      </p>
      {hint && <p className="stat-hint mt-2 text-sm text-muted">{hint}</p>}
    </>
  )

  const classes = clsx('card group block min-w-0 p-4 sm:p-5', STAT_TONES[tone], className)

  if (to) {
    return (
      <Link to={to} className={clsx(classes, 'card-interactive')}>
        {body}
      </Link>
    )
  }

  return <div className={classes}>{body}</div>
}

export function CardLink({ to, children }) {
  return (
    <Link to={to} className="group/link inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:text-brand-800">
      {children}
      <ArrowRight aria-hidden="true" className="size-4 transition-transform duration-200 group-hover/link:translate-x-0.5" />
    </Link>
  )
}
