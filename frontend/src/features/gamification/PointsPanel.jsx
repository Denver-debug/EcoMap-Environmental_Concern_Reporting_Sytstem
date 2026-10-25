import clsx from 'clsx'
import { ArrowRight, Coins, Sparkles } from 'lucide-react'
import { Link } from 'react-router'
import { AnimatedNumber } from '../../components/ui/AnimatedNumber'
import { formatNumber } from '../../lib/format'

/** The resident's EcoPoints balance on a warm reward surface. */
export function PointsPanel({ balance, loading = false, children, linkTo, linkLabel = 'Points history', className }) {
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
