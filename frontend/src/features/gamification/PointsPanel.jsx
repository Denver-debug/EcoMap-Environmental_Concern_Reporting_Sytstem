import clsx from 'clsx'
import { ArrowRight, Coins, Sparkles } from 'lucide-react'
import { Link } from 'react-router'
import { AnimatedNumber } from '../../components/ui/AnimatedNumber'
import { formatNumber } from '../../lib/format'

/** The resident's EcoPoints balance on a warm reward surface. */
/** Where the resident is on the level ladder and how far the next level is. */
export function LevelMeter({ level }) {
  if (!level) return null

  return (
    <div className="mt-3 rounded-xl bg-surface/60 p-3 shadow-sm">
      <div className="flex items-center justify-between gap-2 text-sm">
        <span className="font-bold text-sun-900">
          Level {level.level} · {level.name}
        </span>
        <span className="tabular text-xs font-semibold text-sun-900/80">
          {level.next_name ? `${formatNumber(level.next_min - level.points)} to ${level.next_name}` : 'Top level'}
        </span>
      </div>
      <div
        className="mt-2 h-2 overflow-hidden rounded-full bg-sun-100"
        role="progressbar"
        aria-label={level.next_name ? `Progress to ${level.next_name}` : 'Top level reached'}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={level.progress}
      >
        <div className="h-full origin-left animate-grow-x rounded-full bg-gradient-to-r from-sun-400 to-coral-400" style={{ width: `${level.progress}%` }} />
      </div>
    </div>
  )
}

export function PointsPanel({ balance, level, loading = false, children, linkTo, linkLabel = 'Points history', className }) {
  return (
    <section className={clsx('surface-sun rounded-[var(--radius-card)] p-5 shadow-[var(--shadow-card)]', className)}>
      <Sparkles aria-hidden="true" className="absolute -right-4 -bottom-5 -z-10 size-32 rotate-12 text-white/45" />
      <p className="flex items-center gap-2 text-sm font-semibold text-sun-900">
        <span className="inline-flex size-8 items-center justify-center rounded-full bg-surface/70 text-sun-700 shadow-sm">
          <Coins aria-hidden="true" className="size-4.5" />
        </span>
        Your EcoPoints
      </p>
      <p className="tabular mt-2 font-display text-4xl font-extrabold tracking-tight text-ink">
        {loading ? '–' : <AnimatedNumber value={formatNumber(balance ?? 0)} />}
      </p>
      <LevelMeter level={level} />
      {children && <p className="mt-2 text-sm text-sun-900">{children}</p>}
      {linkTo && (
        <Link
          to={linkTo}
          className="group/link mt-3 inline-flex items-center gap-1 rounded-full bg-surface/70 px-3 py-1.5 text-sm font-semibold text-sun-900 shadow-sm transition-colors hover:bg-surface"
        >
          {linkLabel}
          <ArrowRight aria-hidden="true" className="size-4 transition-transform group-hover/link:translate-x-0.5" />
        </Link>
      )}
    </section>
  )
}
