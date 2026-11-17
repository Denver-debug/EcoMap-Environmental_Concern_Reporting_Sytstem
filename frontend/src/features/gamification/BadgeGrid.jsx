import clsx from 'clsx'
import { Lock } from 'lucide-react'
import { formatDate } from '../../lib/format'
import { DynamicIcon } from '../../components/ui/DynamicIcon'

/** `wide` allows a third column when the grid spans the full page. */
export function BadgeGrid({ badges = [], timeZone, wide = false }) {
  return (
    <ul className={clsx('grid grid-cols-1 gap-3 min-[420px]:grid-cols-2', wide && 'lg:grid-cols-3')}>
      {badges.map((badge) => {
        const earned = Boolean(badge.earned_at)

        return (
          <li
            key={badge.id}
            className={clsx(
              'group flex gap-3 rounded-xl border p-3 transition-[transform,box-shadow] duration-200',
              earned ? 'border-sun-200 bg-gradient-to-br from-sun-50 to-surface hover:-translate-y-0.5 hover:shadow-[var(--shadow-raised)]' : 'border-dashed border-line-strong bg-surface',
            )}
          >
            <span
              className={clsx(
                'inline-flex size-11 shrink-0 items-center justify-center rounded-full transition-transform duration-300',
                earned ? 'bg-gradient-to-br from-sun-200 via-sun-300 to-sun-500 text-sun-900 shadow-[0_6px_14px_-6px_rgb(217_127_6/0.7)] ring-2 ring-surface group-hover:scale-110 group-hover:rotate-12' : 'bg-canvas text-faint',
              )}
            >
              {earned ? <DynamicIcon name={badge.icon} className="size-5" /> : <Lock aria-hidden="true" className="size-4.5" />}
            </span>
            <div className="min-w-0">
              <p className={clsx('font-semibold', earned ? 'text-sun-900' : 'text-ink')}>{badge.name}</p>
              <p className="text-xs text-muted">{badge.description}</p>
              <p className="mt-1 text-xs font-medium text-ink-soft">
                {earned
                  ? `Earned ${formatDate(badge.earned_at, timeZone)}`
                  : badge.progress !== null && badge.progress !== undefined
                    ? `${badge.progress} / ${badge.threshold} · ${badge.criteria_label.toLowerCase()}`
                    : 'Awarded through challenges'}
              </p>
            </div>
          </li>
        )
      })}
    </ul>
  )
}
