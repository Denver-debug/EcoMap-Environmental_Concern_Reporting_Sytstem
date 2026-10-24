import clsx from 'clsx'
import { Lock } from 'lucide-react'
import { formatDate } from '../../lib/format'
import { DynamicIcon } from '../../components/ui/DynamicIcon'

export function BadgeGrid({ badges = [], timeZone }) {
  return (
    <ul className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:grid-cols-3">
      {badges.map((badge) => {
        const earned = Boolean(badge.earned_at)

        return (
          <li key={badge.id} className={clsx('flex gap-3 rounded-xl border p-3', earned ? 'border-brand-200 bg-brand-50' : 'border-line bg-white')}>
            <span
              className={clsx(
                'inline-flex size-11 shrink-0 items-center justify-center rounded-full',
                earned ? 'bg-forest-900 text-brand-200' : 'bg-canvas text-faint',
              )}
            >
              {earned ? <DynamicIcon name={badge.icon} className="size-5" /> : <Lock aria-hidden="true" className="size-4.5" />}
            </span>
            <div className="min-w-0">
              <p className={clsx('font-semibold', earned ? 'text-brand-800' : 'text-ink')}>{badge.name}</p>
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
