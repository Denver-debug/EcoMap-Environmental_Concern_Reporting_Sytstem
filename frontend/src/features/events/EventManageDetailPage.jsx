import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowLeft, Ban, CalendarClock, CircleCheck, CircleX, Coins, Pencil, Send, TriangleAlert, UserCheck, Users } from 'lucide-react'
import { useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card, StatCard } from '../../components/ui/Card'
import { DemoBanner, EmptyState, ErrorState, Notice, PageLoader, SkeletonList } from '../../components/ui/feedback'
import { TextareaField, TextField } from '../../components/ui/inputs'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { PageHeader, Pagination, SearchInput, Tabs } from '../../components/ui/navigation'
import { ResponsiveTable } from '../../components/ui/ResponsiveTable'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { eventSchedule, mapLink, parseTicket } from '../../lib/events'
import { formatDateTime, formatNumber } from '../../lib/format'
import { EventStatusBadge } from './EventCard'
import { QrScanner } from './QrScanner'

const RESULT_STYLES = {
  success: { icon: CircleCheck, className: 'bg-success-100 text-success-800 ring-success-200' },
  repeat: { icon: TriangleAlert, className: 'bg-attention-50 text-attention-700 ring-attention-100' },
  error: { icon: CircleX, className: 'bg-danger-50 text-danger-700 ring-danger-100' },
}

function CheckInResult({ result, large = false }) {
  const style = RESULT_STYLES[result.kind]

  return (
    <div className={clsx('flex items-start gap-3 rounded-xl ring-1 ring-inset', style.className, large ? 'p-4' : 'px-3 py-2')}>
      <style.icon aria-hidden="true" className={clsx('shrink-0', large ? 'mt-0.5 size-6' : 'mt-0.5 size-4')} />
      <div className="min-w-0">
        <p className={clsx('font-semibold break-words', large ? 'text-base' : 'text-sm')}>{result.title}</p>
        {result.detail && <p className="text-sm break-words opacity-90">{result.detail}</p>}
      </div>
    </div>
  )
}

/**
 * Scan or type tickets. Each result is announced to screen readers and
 * kept in a short list so staff can see the last few check-ins at a glance.
 */
function CheckInPanel({ event, timeZone }) {
  const queryClient = useQueryClient()
  const [code, setCode] = useState('')
  const [results, setResults] = useState([])
  // Tickets already handled here: the camera keeps seeing a ticket while the
  // resident holds it up, and those repeat scans are ignored.
  const handledRef = useRef(new Set())

  const report = (result) => setResults((current) => [{ ...result, id: Date.now() + Math.random() }, ...current].slice(0, 6))

  const checkIn = useMutation({
    mutationFn: (ticket) => api.post(`/manage/events/${event.id}/check-ins`, { ticket }),
    onSuccess: (response, ticket) => {
      handledRef.current.add(ticket)
      const { registration, already_checked_in: repeat, points_awarded: points } = response.data
      const who = `${registration.user.name}${registration.barangay ? ` · Brgy. ${registration.barangay}` : ''}`
      report(
        repeat
          ? { kind: 'repeat', title: `Already checked in · ${registration.user.name}`, detail: `Recorded ${formatDateTime(registration.checked_in_at, timeZone)}. No points added.` }
          : { kind: 'success', title: `Checked in · ${who}`, detail: points > 0 ? `+${formatNumber(points)} EcoPoints credited.` : 'Attendance recorded.' },
      )
      setCode('')
      queryClient.invalidateQueries({ queryKey: ['manage', 'event', event.id] })
    },
    onError: (error) => report({ kind: 'error', title: error.field?.('ticket') ?? error.message }),
  })

  const submit = (text, { scanned = false } = {}) => {
    if (checkIn.isPending) return
    const ticket = parseTicket(text)
    if (!ticket) {
      report({ kind: 'error', title: 'That is not an EcoMap ticket.', detail: 'Ask the resident to open their ticket on the event page in EcoMap.' })
      return
    }
    if (scanned && handledRef.current.has(ticket)) return
    checkIn.mutate(ticket)
  }

  const [latest, ...earlier] = results

  return (
    <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <div className="space-y-4">
        <QrScanner onScan={(text) => submit(text, { scanned: true })} busy={checkIn.isPending} />
        <form
          className="flex items-end gap-2"
          onSubmit={(form) => {
            form.preventDefault()
            submit(code)
          }}
        >
          <TextField
            label="Or type the ticket code"
            value={code}
            onChange={(change) => setCode(change.target.value)}
            placeholder="K7QM-4D2P"
            autoComplete="off"
            autoCapitalize="characters"
            spellCheck={false}
            className="min-w-0 flex-1"
            inputClassName="font-mono uppercase tracking-widest"
          />
          <Button type="submit" variant="secondary" loading={checkIn.isPending} disabled={!code.trim()}>
            Check in
          </Button>
        </form>
        <p className="text-xs text-muted">Confirm the name shown after each scan matches the person in front of you.</p>
      </div>

      <div className="space-y-3" aria-live="polite">
        {latest ? (
          <>
            <CheckInResult result={latest} large />
            {earlier.length > 0 && (
              <div>
                <p className="mb-1.5 text-xs font-semibold tracking-wide text-faint uppercase">Earlier</p>
                <ul className="space-y-2">
                  {earlier.map((result) => (
                    <li key={result.id}>
                      <CheckInResult result={result} />
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </>
        ) : (
          <EmptyState icon={UserCheck} title="Ready to check residents in" description="Scan a ticket or type its code. Each resident is credited once." className="py-6" />
        )}
      </div>
    </div>
  )
}

const ATTENDANCE_FILTERS = [
  { value: '', label: 'Everyone' },
  { value: 'yes', label: 'Checked in' },
  { value: 'no', label: 'Not yet' },
]

function AttendanceTab({ event, timeZone, canCheckIn }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [attended, setAttended] = useState('')
  const [search, setSearch] = useState('')
  const [pending, setPending] = useState(null)
  const term = useDebouncedValue(search)

  const query = { page, attended: attended || undefined, search: term || undefined }
  const registrations = useQuery({
    queryKey: ['manage', 'event', event.id, 'registrations', query],
    queryFn: () => api.get(`/manage/events/${event.id}/registrations`, query),
    placeholderData: keepPreviousData,
  })

  const checkIn = useMutation({
    mutationFn: (registration) => api.post(`/manage/events/${event.id}/check-ins`, { registration_id: registration.id }),
    onSuccess: (response) => {
      toast.success(`${response.data.registration.user.name} is checked in.`)
      setPending(null)
      queryClient.invalidateQueries({ queryKey: ['manage', 'event', event.id] })
    },
    onError: (error) => {
      toast.error(error.field?.('ticket') ?? error.message)
      setPending(null)
    },
  })

  const rosterCheckIn = canCheckIn && event.check_in_open

  return (
    <div className="space-y-3">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <Tabs
          tabs={ATTENDANCE_FILTERS}
          value={attended}
          onChange={(value) => {
            setAttended(value)
            setPage(1)
          }}
          label="Attendance filter"
        />
        <SearchInput
          label="Search registrants"
          value={search}
          onChange={(value) => {
            setSearch(value)
            setPage(1)
          }}
          placeholder="Name"
          className="sm:max-w-xs"
        />
      </div>

      {registrations.isLoading ? (
        <SkeletonList rows={4} />
      ) : registrations.isError ? (
        <ErrorState error={registrations.error} onRetry={registrations.refetch} />
      ) : registrations.data?.data?.length ? (
        <div className={registrations.isFetching ? 'opacity-70' : undefined}>
          <ResponsiveTable
            caption="Registrants"
            rows={registrations.data.data}
            columns={[
              { key: 'name', header: 'Resident', primary: true, render: (row) => row.user.name },
              { key: 'barangay', header: 'Barangay', render: (row) => row.barangay ?? '—' },
              { key: 'registered', header: 'Registered', hideOnMobile: true, render: (row) => formatDateTime(row.registered_at, timeZone) },
              {
                key: 'attendance',
                header: 'Attendance',
                render: (row) =>
                  row.checked_in_at ? (
                    <span className="block">
                      <Badge tone="success">Checked in {formatDateTime(row.checked_in_at, timeZone)}</Badge>
                      <span className="mt-0.5 block text-xs text-muted">
                        {row.check_in_method === 'roster' ? 'From the list' : 'Ticket'}
                        {row.checked_in_by ? ` · ${row.checked_in_by}` : ''}
                      </span>
                    </span>
                  ) : rosterCheckIn ? (
                    <Button size="sm" variant="secondary" icon={UserCheck} onClick={() => setPending(row)}>
                      Check in
                    </Button>
                  ) : (
                    <span className="text-muted">Not checked in</span>
                  ),
              },
            ]}
          />
          <Pagination meta={registrations.data.meta} onPageChange={setPage} />
        </div>
      ) : (
        <EmptyState icon={Users} title={term || attended ? 'No matching registrants' : 'No registrations yet'} description={term || attended ? undefined : 'Residents who register appear here.'} />
      )}

      {pending && (
        <ConfirmDialog
          open
          onClose={() => setPending(null)}
          title={`Check in ${pending.user.name}?`}
          message="Use this when the resident cannot show their ticket. Confirm who they are first: attendance credits EcoPoints and cannot be undone."
          confirmLabel="Check in"
          loading={checkIn.isPending}
          onConfirm={() => checkIn.mutate(pending)}
        />
      )}
    </div>
  )
}

function CancelDialog({ event, onClose, onCancelled }) {
  const [reason, setReason] = useState('')
  const published = event.status.value === 'published'
  const cancel = useMutation({
    mutationFn: () => api.post(`/manage/events/${event.id}/transitions`, { action: 'cancel', reason: reason.trim() || null }),
    onSuccess: onCancelled,
  })

  return (
    <Modal
      open
      onClose={onClose}
      title={published ? `Cancel ${event.title}?` : 'Discard this draft?'}
      size="sm"
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={cancel.isPending}>
            Keep event
          </Button>
          <Button variant="danger" onClick={() => cancel.mutate()} loading={cancel.isPending}>
            {published ? 'Cancel event' : 'Discard draft'}
          </Button>
        </>
      }
    >
      <div className="space-y-3">
        <p className="text-sm leading-6 text-ink-soft">
          {published
            ? `Registrants (${formatNumber(event.registrations_count ?? 0)}) are notified with your reason. This cannot be undone.`
            : 'The draft was never shown to residents. It stays in the cancelled list for the record.'}
        </p>
        {cancel.error && !cancel.error.field?.('reason') && <Notice tone="danger">{cancel.error.field?.('action') ?? cancel.error.message}</Notice>}
        <TextareaField
          label="Reason"
          required={published}
          rows={3}
          maxLength={500}
          value={reason}
          onChange={(change) => setReason(change.target.value)}
          error={cancel.error?.field?.('reason')}
          hint={published ? 'For example: storm signal raised, moved to a later date.' : 'Optional.'}
        />
      </div>
    </Modal>
  )
}

export function EventManageDetailPage({ basePath }) {
  const { id } = useParams()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [tab, setTab] = useState(null)
  const [dialog, setDialog] = useState(null)

  const event = useQuery({
    queryKey: ['manage', 'event', Number(id)],
    queryFn: () => api.get(`/manage/events/${id}`).then((response) => response.data),
  })
  useDocumentTitle(event.data?.title ?? 'Event')

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['manage'] })
    queryClient.invalidateQueries({ queryKey: ['events'] })
  }
  const publish = useMutation({
    mutationFn: () => api.post(`/manage/events/${id}/transitions`, { action: 'publish' }),
    onSuccess: () => {
      toast.success('Published. Residents of the municipality have been notified.')
      setDialog(null)
      refresh()
    },
    onError: (error) => {
      toast.error(error.field?.('action') ?? error.message)
      setDialog(null)
    },
  })

  if (event.isLoading) return <PageLoader label="Loading event" />
  if (event.isError) return <ErrorState error={event.error} onRetry={event.refetch} />

  const data = event.data
  const timeZone = data.municipality?.timezone ?? 'Asia/Manila'
  const { can_manage: canManage, can_edit: canEdit, can_check_in: canCheckIn, actions } = data.permissions
  const tabs = [
    ...(canCheckIn ? [{ value: 'checkin', label: 'Check-in' }] : []),
    ...(data.status.value !== 'draft' ? [{ value: 'attendance', label: 'Attendance', count: data.registrations_count }] : []),
    { value: 'details', label: 'Details' },
  ]
  const defaultTab = canCheckIn && data.check_in_open ? 'checkin' : data.status.value === 'draft' ? 'details' : 'attendance'
  const current = tabs.some((item) => item.value === tab) ? tab : defaultTab
  const directions = mapLink(data.location)

  return (
    <div className="space-y-5">
      <Link to={basePath} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Eco events
      </Link>

      <div className="space-y-1">
        <DemoBanner show={data.is_demo} />
        <PageHeader
          title={data.title}
          subtitle={`${data.type.label} · ${eventSchedule(data.starts_at, data.ends_at, timeZone)} · ${data.location_name}`}
          eyebrow={<EventStatusBadge event={data} />}
          actions={
            <>
              {canEdit && (
                <Button variant="secondary" icon={Pencil} to={`${basePath}/${data.id}/edit`}>
                  Edit
                </Button>
              )}
              {actions.includes('cancel') && (
                <Button variant="danger-outline" icon={Ban} onClick={() => setDialog('cancel')}>
                  {data.status.value === 'draft' ? 'Discard' : 'Cancel event'}
                </Button>
              )}
              {actions.includes('publish') && (
                <Button icon={Send} onClick={() => setDialog('publish')}>
                  Publish
                </Button>
              )}
            </>
          }
        />
      </div>

      {data.status.value === 'cancelled' && (
        <Notice tone="danger" title="Cancelled">
          {data.cancellation_reason ?? 'No reason was recorded.'}
        </Notice>
      )}
      {!canManage && data.status.value !== 'cancelled' && <Notice tone="info">You can check residents in. Changes to the event are made by MENRO administrators.</Notice>}

      <div className="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <StatCard
          label="Registered"
          value={formatNumber(data.registrations_count ?? 0)}
          hint={data.capacity ? `of ${formatNumber(data.capacity)} places` : 'No capacity limit'}
          icon={Users}
          accent="water"
        />
        <StatCard label="Checked in" value={formatNumber(data.attended_count ?? 0)} hint={data.phase === 'ended' ? 'Final attendance' : 'So far'} icon={UserCheck} />
        <StatCard label="EcoPoints each" value={data.points ? `+${formatNumber(data.points)}` : '—'} hint="On check-in" icon={Coins} accent="sun" />
        <StatCard
          label="Check-in"
          value={data.status.value !== 'published' ? '—' : data.check_in_open ? 'Open' : data.phase === 'ended' ? 'Closed' : 'Not yet'}
          hint={data.status.value === 'published' ? `${formatDateTime(data.check_in_opens_at, timeZone)} – ${formatDateTime(data.check_in_closes_at, timeZone)}` : 'After publishing'}
          icon={CalendarClock}
          accent="coral"
        />
      </div>

      <Tabs tabs={tabs} value={current} onChange={setTab} label="Event sections" />

      <Card>
        {current === 'checkin' &&
          (data.check_in_open ? (
            <CheckInPanel event={data} timeZone={timeZone} />
          ) : (
            <EmptyState
              icon={CalendarClock}
              title={data.phase === 'ended' ? 'Check-in has closed' : 'Check-in is not open yet'}
              description={
                data.phase === 'ended'
                  ? `Check-in closed ${formatDateTime(data.check_in_closes_at, timeZone, { withYear: true })}.`
                  : `Scanning opens ${formatDateTime(data.check_in_opens_at, timeZone, { withYear: true })}, an hour before the start.`
              }
            />
          ))}
        {current === 'attendance' && <AttendanceTab event={data} timeZone={timeZone} canCheckIn={canCheckIn} />}
        {current === 'details' && (
          <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div>
              <h2 className="text-sm font-semibold text-ink">Description</h2>
              <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.description}</p>
              {data.what_to_bring && (
                <>
                  <h2 className="mt-4 text-sm font-semibold text-ink">What to bring</h2>
                  <p className="mt-1 text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{data.what_to_bring}</p>
                </>
              )}
            </div>
            <dl className="grid grid-cols-1 gap-3 text-sm min-[420px]:grid-cols-2">
              {[
                ['Schedule', eventSchedule(data.starts_at, data.ends_at, timeZone)],
                ['Municipality', data.municipality?.name ?? '—'],
                ['Barangay', data.barangay?.name ?? 'Not in one barangay'],
                [
                  'Meeting place',
                  directions ? (
                    <a href={directions} target="_blank" rel="noreferrer" className="text-brand-700 hover:underline">
                      {data.location_name}
                    </a>
                  ) : (
                    data.location_name
                  ),
                ],
                ['Published', data.published_at ? formatDateTime(data.published_at, timeZone, { withYear: true }) : 'Not yet'],
                ['Created', `${data.created_by ?? '—'} · ${formatDateTime(data.created_at, timeZone)}`],
                ['Last edited', `${data.updated_by ?? '—'} · ${formatDateTime(data.updated_at, timeZone)}`],
              ].map(([label, value]) => (
                <div key={label} className="min-w-0 rounded-lg bg-canvas-raised p-3">
                  <dt className="text-xs text-muted">{label}</dt>
                  <dd className="mt-0.5 font-medium break-words text-ink">{value}</dd>
                </div>
              ))}
            </dl>
          </div>
        )}
      </Card>

      {dialog === 'publish' && (
        <ConfirmDialog
          open
          onClose={() => setDialog(null)}
          title={`Publish ${data.title}?`}
          message="Every verified resident of the municipality is notified and can register. EcoPoints are locked once published."
          confirmLabel="Publish"
          loading={publish.isPending}
          onConfirm={() => publish.mutate()}
        />
      )}
      {dialog === 'cancel' && (
        <CancelDialog
          event={data}
          onClose={() => setDialog(null)}
          onCancelled={() => {
            toast.info(data.status.value === 'draft' ? 'Draft discarded.' : 'Event cancelled. Registrants have been notified.')
            setDialog(null)
            refresh()
          }}
        />
      )}
    </div>
  )
}
