import clsx from 'clsx'
import { Check, CircleDot, X } from 'lucide-react'
import { formatDateTime } from '../../lib/format'

const PATH = [
  { value: 'submitted', label: 'Submitted' },
  { value: 'under_verification', label: 'Under Verification' },
  { value: 'verified', label: 'Verified' },
  { value: 'assigned', label: 'Assigned' },
  { value: 'in_progress', label: 'In Progress' },
  { value: 'resolved', label: 'Resolved' },
]

/**
 * Chronological status history from the server, followed by the steps that
 * remain. Personnel also see who acted and internal notes.
 */
export function ReportJourney({ timeline = [], currentStatus, points = 0, timeZone, showActors = false }) {
  const currentIndex = PATH.findIndex((step) => step.value === currentStatus)
  // Closed (rejected/duplicate) and resolved reports have no remaining steps.
  const upcoming = currentIndex === -1 ? [] : PATH.slice(currentIndex + 1)

  return (
    <ol className="space-y-0">
      {timeline.map((entry, index) => {
        const negative = ['rejected', 'duplicate'].includes(entry.to.value)
        const isVerified = entry.to.value === 'verified'
        const isLast = index === timeline.length - 1 && upcoming.length === 0

        return (
          <li key={entry.id} className="relative flex gap-3 pb-4">
            {!isLast && <span aria-hidden="true" className="absolute top-6 bottom-0 left-[11px] w-px bg-brand-200" />}
            <span
              className={clsx(
                'relative z-10 mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full',
                negative ? 'bg-danger-50 text-danger-600' : 'bg-brand-100 text-brand-700',
              )}
            >
              {negative ? <X aria-hidden="true" className="size-3.5" /> : <Check aria-hidden="true" className="size-3.5" />}
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                <p className={clsx('text-sm font-semibold', negative ? 'text-danger-700' : 'text-brand-800')}>{entry.to.label}</p>
                <p className="tabular text-xs text-muted">
                  {formatDateTime(entry.at, timeZone)}
                  {isVerified && points > 0 && <span className="ml-1.5 font-semibold text-brand-700">+{points}</span>}
                </p>
              </div>
              {showActors && entry.actor && <p className="text-xs text-muted">{entry.actor}</p>}
              {entry.note && <p className="mt-1 text-sm break-words text-ink-soft">{entry.note}</p>}
              {showActors && entry.internal_note && (
                <p className="mt-1 rounded-md bg-canvas px-2 py-1 text-xs break-words text-ink-soft">
                  <span className="font-semibold">Internal:</span> {entry.internal_note}
                </p>
              )}
            </div>
          </li>
        )
      })}

      {upcoming.map((step, index) => (
        <li key={step.value} className="relative flex gap-3 pb-4 last:pb-0">
          {index < upcoming.length - 1 && <span aria-hidden="true" className="absolute top-6 bottom-0 left-[11px] w-px bg-line" />}
          <span className="relative z-10 mt-0.5 inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-canvas text-faint ring-1 ring-line">
            <CircleDot aria-hidden="true" className="size-3" />
          </span>
          <p className="text-sm text-faint">
            {step.label}
            <span className="sr-only"> (not yet reached)</span>
          </p>
        </li>
      ))}
    </ol>
  )
}
