import clsx from 'clsx'
import { CircleCheck, Gift, MapPin, Ticket, Users } from 'lucide-react'
import { Link } from 'react-router'
import { Badge } from '../../components/ui/Badge'
import { useSettings } from '../../hooks/useSettings'
import { dateParts, eventSchedule, PHASES } from '../../lib/events'
import { formatNumber } from '../../lib/format'

/** Cancelled, or where the event is in its schedule. */
export function EventStatusBadge({ event }) {
  if (event.status.value === 'cancelled') return <Badge tone="danger" dot>Cancelled</Badge>
  if (event.status.value === 'draft') return <Badge dot>Draft</Badge>
  const phase = PHASES[event.phase] ?? PHASES.upcoming
  return <Badge tone={phase.tone} dot>{phase.label}</Badge>
}

function DateTile({ value, timeZone, muted }) {
  const { month, day, weekday } = dateParts(value, timeZone)

  return (
    <span
      aria-hidden="true"
      className={clsx(
        'flex w-14 shrink-0 flex-col items-center justify-center rounded-xl py-2 ring-1 ring-inset',
        muted ? 'bg-canvas-raised text-muted ring-line' : 'bg-brand-50 text-brand-800 ring-brand-200',
      )}
    >
      <span className="text-[11px] font-bold tracking-wide uppercase">{month}</span>
      <span className="tabular text-2xl leading-none font-bold">{day}</span>
      <span className="text-[11px] font-medium">{weekday}</span>
    </span>
  )
}

export function EventCard({ event, to, timeZone }) {
  const { features } = useSettings()
  const mine = event.my_registration
  const closed = event.status.value === 'cancelled' || event.phase === 'ended'

  return (
    <Link to={to} className="card card-interactive flex min-w-0 gap-3 p-4">
      <DateTile value={event.starts_at} timeZone={timeZone} muted={closed} />
      <div className="flex min-w-0 flex-1 flex-col gap-1.5">
        <div className="flex flex-wrap items-center gap-1.5">
          <EventStatusBadge event={event} />
          <Badge tone="water">{event.type.label}</Badge>
          {mine?.checked_in_at ? (
            <Badge tone="success">
              <CircleCheck aria-hidden="true" className="-ml-0.5 inline size-3.5" /> Attended
            </Badge>
          ) : (
            mine && (
              <Badge tone="brand">
                <Ticket aria-hidden="true" className="-ml-0.5 inline size-3.5" /> Registered
              </Badge>
            )
          )}
          {event.is_demo && <Badge>Demo</Badge>}
        </div>
        <h3 className="font-semibold break-words text-ink">{event.title}</h3>
        <p className="text-xs text-muted">{eventSchedule(event.starts_at, event.ends_at, timeZone)}</p>
        <p className="flex min-w-0 items-start gap-1 text-xs text-muted">
          <MapPin aria-hidden="true" className="mt-px size-3.5 shrink-0" />
          <span className="min-w-0 break-words">
            {event.location_name}
            {event.barangay ? ` · Brgy. ${event.barangay.name}` : ''}
          </span>
        </p>
        <div className="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-xs text-muted">
          {event.registrations_count !== undefined && (
            <span className="inline-flex items-center gap-1">
              <Users aria-hidden="true" className="size-3.5" />
              {formatNumber(event.registrations_count)} going
              {event.spots_left !== undefined && !closed ? ` · ${formatNumber(event.spots_left)} spots left` : ''}
            </span>
          )}
          {features.gamification && event.points > 0 && (
            <span className="inline-flex items-center gap-1">
              <Gift aria-hidden="true" className="size-3.5" />+{formatNumber(event.points)} EcoPoints
            </span>
          )}
        </div>
      </div>
    </Link>
  )
}
