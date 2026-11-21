import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Backpack, CalendarClock, CircleCheck, ExternalLink, Gift, Landmark, MapPin, Ticket, Users } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { DemoBanner, ErrorState, Notice, PageLoader } from '../../components/ui/feedback'
import { ConfirmDialog } from '../../components/ui/Modal'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { eventSchedule, mapLink } from '../../lib/events'
import { formatDateTime, formatNumber, pluralize } from '../../lib/format'
import { EventStatusBadge } from './EventCard'
import { TicketQr } from './TicketQr'

function TicketCard({ event, timeZone, onRegister, registering, onWithdraw, unverified }) {
  const { features } = useSettings()
  const mine = event.my_registration
  const cancelled = event.status.value === 'cancelled'
  const ended = event.phase === 'ended'

  if (cancelled) {
    return (
      <Card title="Cancelled">
        <Notice tone="danger" title="MENRO cancelled this event">
          {event.cancellation_reason ?? 'No reason was given.'}
        </Notice>
      </Card>
    )
  }

  if (mine?.checked_in_at) {
    return (
      <Card title="You were there">
        <div className="flex flex-col items-center gap-2 py-3 text-center">
          <span className="inline-flex size-14 items-center justify-center rounded-full bg-success-100 text-success-700">
            <CircleCheck aria-hidden="true" className="size-8" />
          </span>
          <p className="font-semibold text-ink">Attendance recorded</p>
          <p className="text-sm text-muted">Checked in {formatDateTime(mine.checked_in_at, timeZone)}</p>
          {features.gamification && event.points > 0 && <Badge tone="sun">+{formatNumber(event.points)} EcoPoints credited</Badge>}
          <p className="mt-1 text-sm text-ink-soft">Thank you for helping your community.</p>
        </div>
      </Card>
    )
  }

  if (mine) {
    return (
      <Card title="Your ticket" description={ended ? undefined : 'Show this at the event so MENRO staff can scan it.'}>
        {ended ? (
          <p className="text-sm text-muted">You registered, but no check-in was recorded for this event.</p>
        ) : (
          <div className="space-y-4">
            <TicketQr code={mine.ticket_code} />
            <ul className="space-y-1.5 text-xs text-muted">
              <li>Check-in opens {formatDateTime(event.check_in_opens_at, timeZone)}.</li>
              <li>Turn up your screen brightness if the scan is slow.</li>
              {features.gamification && event.points > 0 && <li>{formatNumber(event.points)} EcoPoints are credited once you are checked in.</li>}
            </ul>
            <Button variant="ghost" size="sm" onClick={onWithdraw} disabled={unverified}>
              Cancel my registration
            </Button>
          </div>
        )}
      </Card>
    )
  }

  return (
    <Card title="Join this event">
      {event.registration_open ? (
        <div className="space-y-3">
          <p className="text-sm text-muted">
            Register to get your check-in ticket.
            {event.spots_left !== undefined ? ` ${pluralize(event.spots_left, 'spot')} left.` : ''}
          </p>
          {unverified && <p className="text-sm font-medium text-attention-700">Verify your email address to register for events.</p>}
          <Button icon={Ticket} onClick={onRegister} loading={registering} disabled={unverified} className="w-full">
            Register
          </Button>
        </div>
      ) : (
        <p className="text-sm text-muted">{ended ? 'This event has ended.' : 'This event is full.'}</p>
      )}
    </Card>
  )
}

export function EventDetailPage() {
  const { id } = useParams()
  const { user } = useAuth()
  const { features } = useSettings()
  const toast = useToast()
  const { celebrate } = useCelebration()
  const queryClient = useQueryClient()
  const [confirmWithdraw, setConfirmWithdraw] = useState(false)
  // The API refuses registering until the email is verified.
  const unverified = user?.email_verified === false
  const timeZone = user?.municipality?.timezone

  const event = useQuery({
    queryKey: ['events', 'detail', Number(id)],
    queryFn: () => api.get(`/events/${id}`).then((response) => response.data),
  })
  useDocumentTitle(event.data?.title ?? 'Event')

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['events'] })
  const register = useMutation({
    mutationFn: () => api.post(`/events/${id}/registration`),
    onSuccess: () => {
      celebrate({
        tone: 'success',
        icon: Ticket,
        eyebrow: event.data?.title,
        title: "You're going!",
        message: 'Your check-in ticket is ready on this page. Show it at the event so MENRO staff can scan it.',
        points: 0,
        detail: features.gamification && event.data?.points > 0 && <p className="text-sm font-semibold text-brand-700">+{formatNumber(event.data.points)} EcoPoints when you are checked in.</p>,
        actions: [{ label: 'See my ticket' }],
      })
      refresh()
    },
    onError: (error) => toast.error(error.field?.('event') ?? error.message),
  })
  const withdraw = useMutation({
    mutationFn: () => api.delete(`/events/${id}/registration`),
    onSuccess: () => {
      toast.info('Your registration was cancelled.')
      setConfirmWithdraw(false)
      refresh()
    },
    onError: (error) => {
      toast.error(error.field?.('event') ?? error.message)
      setConfirmWithdraw(false)
    },
  })

  if (event.isLoading) return <PageLoader label="Loading event" />
  if (event.isError) return <ErrorState error={event.error} onRetry={event.refetch} />

  const data = event.data
  const directions = mapLink(data.location)
  const details = [
    { icon: CalendarClock, label: 'When', value: eventSchedule(data.starts_at, data.ends_at, timeZone) },
    {
      icon: MapPin,
      label: 'Where',
      value: (
        <>
          {data.location_name}
          {data.barangay ? ` · Brgy. ${data.barangay.name}` : ''}
          {directions && (
            <a href={directions} target="_blank" rel="noreferrer" className="mt-0.5 flex items-center gap-1 font-semibold text-brand-700 hover:underline">
              Open in map <ExternalLink aria-hidden="true" className="size-3.5" />
            </a>
          )}
        </>
      ),
    },
    data.what_to_bring && { icon: Backpack, label: 'What to bring', value: data.what_to_bring },
    features.gamification && data.points > 0 && { icon: Gift, label: 'Reward', value: `+${formatNumber(data.points)} EcoPoints when you are checked in` },
    { icon: Landmark, label: 'Organized by', value: `MENRO ${data.municipality?.name ?? ''}` },
  ].filter(Boolean)

  return (
    <div className="space-y-5">
      <Link to="/app/events" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Events
      </Link>

      <header className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <EventStatusBadge event={data} />
          <Badge tone="water">{data.type.label}</Badge>
        </div>
        <h1 className="text-2xl font-semibold tracking-tight break-words sm:text-3xl">{data.title}</h1>
        <DemoBanner show={data.is_demo} />
      </header>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div className="order-2 min-w-0 space-y-5 lg:order-1">
          <Card title="About this event">
            <p className="text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
          </Card>

          <Card title="Details">
            <ul className="space-y-3 text-sm">
              {details.map((item) => (
                <li key={item.label} className="flex gap-3">
                  <item.icon aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-brand-600" />
                  <span className="min-w-0 break-words">
                    <span className="block text-xs text-muted">{item.label}</span>
                    <span className="text-ink">{item.value}</span>
                  </span>
                </li>
              ))}
            </ul>
          </Card>
        </div>

        <div className="order-1 min-w-0 space-y-5 lg:order-2">
          <TicketCard
            event={data}
            timeZone={timeZone}
            onRegister={() => register.mutate()}
            registering={register.isPending}
            onWithdraw={() => setConfirmWithdraw(true)}
            unverified={unverified}
          />

          <Card title="Who's going">
            <p className="flex items-center gap-2 text-sm text-ink">
              <Users aria-hidden="true" className="size-4 text-brand-600" />
              {data.phase === 'ended'
                ? `${pluralize(data.attended_count ?? 0, 'resident')} attended`
                : `${pluralize(data.registrations_count ?? 0, 'resident')} registered`}
            </p>
            {data.neighbors_going > 0 && user?.barangay && (
              <p className="mt-1.5 text-sm text-muted">
                Including {formatNumber(data.neighbors_going)} from Brgy. {user.barangay.name}.
              </p>
            )}
          </Card>
        </div>
      </div>

      <ConfirmDialog
        open={confirmWithdraw}
        onClose={() => setConfirmWithdraw(false)}
        title="Cancel your registration?"
        message="Your ticket stops working and your place goes to someone else. You can register again while the event is open."
        confirmLabel="Cancel registration"
        tone="danger"
        loading={withdraw.isPending}
        onConfirm={() => withdraw.mutate()}
      />
    </div>
  )
}
