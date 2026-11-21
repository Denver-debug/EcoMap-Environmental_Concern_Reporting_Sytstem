import clsx from 'clsx'
import { CalendarClock, Gift, Users } from 'lucide-react'
import { Link } from 'react-router'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { formatDate, formatNumber } from '../../lib/format'

export function ProgressBar({ value, max, label }) {
  const percent = max > 0 ? Math.min(100, Math.round((value / max) * 100)) : 0
  const reached = max > 0 && value >= max

  return (
    <div>
      <div className="flex items-center justify-between text-xs">
        <span className="text-muted">{label}</span>
        <span className="tabular font-semibold text-ink">
          {reached ? `Goal reached · ${formatNumber(value)} counted` : `${formatNumber(value)} / ${formatNumber(max)}`}
        </span>
      </div>
      <div
        className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-canvas ring-1 ring-line ring-inset"
        role="progressbar"
        aria-valuemin={0}
        aria-valuemax={max}
        aria-valuenow={Math.min(value, max)}
        aria-label={label}
      >
        <div
          className={clsx(
            'h-full origin-left animate-grow-x rounded-full transition-[width] duration-500',
            reached ? 'bg-gradient-to-r from-sun-400 to-coral-400' : 'bg-gradient-to-r from-brand-500 to-lagoon-500',
          )}
          style={{ width: `${percent}%` }}
        />
      </div>
    </div>
  )
}

export function ChallengeCard({ challenge, to, timeZone }) {
  const mine = challenge.my_participation
  const ranked = challenge.scoring_method?.value !== 'goal_completion'

  return (
    <Link to={to} className="card card-interactive flex min-w-0 flex-col gap-3 p-4">
      <div className="flex flex-wrap items-center gap-2">
        <StatusBadge status={challenge.status} />
        <Badge tone={challenge.is_contest ? 'sun' : challenge.is_mission ? 'water' : 'neutral'}>{challenge.is_mission ? 'Mission' : challenge.type.label}</Badge>
        {challenge.is_demo && <Badge tone="neutral">Demo</Badge>}
      </div>
      <div className="min-w-0">
        <h3 className="font-semibold break-words text-ink">{challenge.title}</h3>
        <p className="mt-1 line-clamp-2 text-sm text-muted">{challenge.description}</p>
      </div>
      {challenge.is_contest ? (
        <p className="text-xs text-muted">
          Photo contest · {challenge.entrant_type?.value === 'barangay' ? 'barangays enter' : 'residents enter'} · up to {formatNumber(challenge.winner_limit ?? 3)} winners
          {mine ? ` · you entered ${formatNumber(mine.progress)} approved` : ''}
        </p>
      ) : mine ? (
        <ProgressBar value={mine.progress} max={challenge.target_value} label={challenge.metric.label} />
      ) : (
        <p className="text-xs text-muted">
          {challenge.requires_enrollment ? 'Enrollment required' : 'Counts automatically'} · Target {formatNumber(challenge.target_value)} {challenge.metric.label.toLowerCase()}
        </p>
      )}
      <div className="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted">
        <span className="inline-flex items-center gap-1">
          <CalendarClock aria-hidden="true" className="size-3.5" />
          {challenge.status.value === 'scheduled' ? `Starts ${formatDate(challenge.starts_at, timeZone)}` : `Ends ${formatDate(challenge.ends_at, timeZone)}`}
        </span>
        <span className="inline-flex items-center gap-1">
          <Gift aria-hidden="true" className="size-3.5" />
          {challenge.reward_points > 0 ? `+${formatNumber(challenge.reward_points)} EcoPoints` : 'Recognition'}
          {challenge.is_contest ? ' per winner' : ranked ? ' · ranked' : ''}
        </span>
        {challenge.participants_count !== undefined && (
          <span className="inline-flex items-center gap-1">
            <Users aria-hidden="true" className="size-3.5" />
            {formatNumber(challenge.participants_count)}
          </span>
        )}
      </div>
    </Link>
  )
}
