import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowLeft, ArrowRight, CircleCheck, Lock, Mail, Navigation, Phone, RotateCcw, TriangleAlert } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { MapLegend } from '../../components/map/MapLegend'
import { LocationFacts } from '../../components/map/LocationFacts'
import { MapViewToggle } from '../../components/map/MapViewToggle'
import { MunicipalityMap } from '../../components/map/MunicipalityMap'
import { Badge, StatusBadge } from '../../components/ui/Badge'
import { Avatar } from '../../components/ui/brand'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { FileDropzone } from '../../components/ui/FileDropzone'
import { DemoBanner, ErrorState, Notice, PageLoader, SkeletonList } from '../../components/ui/feedback'
import { Checkbox, SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { ConfirmDialog, Modal } from '../../components/ui/Modal'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useToast } from '../../hooks/useToast'
import { api, toFormData } from '../../lib/api'
import { formatDate, formatDateTime, formatNumber, toDateInput } from '../../lib/format'
import { formatDistance, toPoint } from '../../lib/geo'
import { mapConfigQuery, staffQuery } from '../../lib/queries'
import { EvidenceGallery } from '../reports/EvidenceGallery'
import { ReportJourney } from '../reports/ReportJourney'
import { ReportListItem } from '../reports/ReportListItem'

function useConcernAction(concernId, successMessage) {
  const queryClient = useQueryClient()
  const toast = useToast()

  return useMutation({
    mutationFn: ({ path, body, method = 'post' }) => api[method](`/menro/concerns/${concernId}${path}`, body),
    onSuccess: (response) => {
      queryClient.setQueryData(['menro', 'concern', Number(concernId)], response.data)
      queryClient.invalidateQueries({ queryKey: ['menro'], refetchType: 'none' })
      queryClient.invalidateQueries({ queryKey: ['notifications'] })
      if (successMessage) toast.success(typeof successMessage === 'function' ? successMessage(response.data) : successMessage)
    },
    onError: (error) => {
      if (!Object.keys(error.errors ?? {}).length) toast.error(error.message)
    },
  })
}

function errorFor(mutation, ...fields) {
  for (const field of fields) {
    const message = mutation.error?.field?.(field)
    if (message) return message
  }
  return undefined
}

function VerificationPanel({ concern, actions, points, nearby }) {
  const action = useConcernAction(concern.id, (data) => `${data.reference} is now ${data.status.label}.`)
  const [internalNote, setInternalNote] = useState('')
  const [rejecting, setRejecting] = useState(false)
  const [reason, setReason] = useState('')
  const [duplicating, setDuplicating] = useState(false)

  const transition = (status, extra = {}) =>
    action.mutate({ path: '/transitions', body: { status, internal_note: internalNote || null, ...extra } }, { onSuccess: () => setInternalNote('') })

  return (
    <Card title="Verification" description="Review the report details and evidence before deciding.">
      <div className="space-y-3">
        {(actions.includes('verify') || actions.includes('start_verification')) && (
          <TextareaField
            label="Verification note (MENRO only)"
            rows={2}
            value={internalNote}
            onChange={(event) => setInternalNote(event.target.value)}
            placeholder="e.g. Photo matches the barangay road drainage"
          />
        )}
        <div className="flex flex-wrap gap-2">
          {actions.includes('start_verification') && (
            <Button onClick={() => transition('under_verification')} loading={action.isPending} iconRight={ArrowRight}>
              Start verification
            </Button>
          )}
          {actions.includes('verify') && (
            <Button onClick={() => transition('verified')} loading={action.isPending} icon={CircleCheck}>
              Verify report
            </Button>
          )}
          {actions.includes('reject') && (
            <Button variant="danger-outline" onClick={() => setRejecting(true)}>
              Reject
            </Button>
          )}
          {actions.includes('mark_duplicate') && (
            <Button variant="secondary" onClick={() => setDuplicating(true)}>
              Mark duplicate
            </Button>
          )}
        </div>
        {actions.includes('verify') && (
          <p className="text-xs text-muted">
            Verifying credits the reporter {points > 0 ? `+${points} EcoPoints` : 'any configured EcoPoints'} once. Rejected and duplicate reports earn nothing.
          </p>
        )}
        {errorFor(action, 'status') && <Notice tone="danger">{errorFor(action, 'status')}</Notice>}
      </div>

      <Modal
        open={rejecting}
        onClose={() => setRejecting(false)}
        title={`Reject ${concern.reference}`}
        description="The reporter sees this reason in their report history."
        footer={
          <>
            <Button variant="secondary" onClick={() => setRejecting(false)}>
              Cancel
            </Button>
            <Button
              variant="danger"
              loading={action.isPending}
              onClick={() =>
                action.mutate(
                  { path: '/transitions', body: { status: 'rejected', note: reason, internal_note: internalNote || null } },
                  { onSuccess: () => setRejecting(false) },
                )
              }
            >
              Reject report
            </Button>
          </>
        }
      >
        <TextareaField label="Reason for the reporter" required rows={3} value={reason} onChange={(event) => setReason(event.target.value)} error={errorFor(action, 'note')} />
      </Modal>

      <DuplicateDialog concern={concern} open={duplicating} onClose={() => setDuplicating(false)} action={action} nearby={nearby} />
    </Card>
  )
}

function DuplicateOption({ item, selected, onSelect, hint }) {
  return (
    <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-line p-3 has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50">
      <input type="radio" name="duplicate_of" className="mt-1 accent-primary" checked={selected} onChange={onSelect} />
      <span className="min-w-0 text-sm">
        <span className="font-mono">{item.reference}</span> · {item.category?.name}
        <span className="block text-xs text-muted">
          {[hint, item.barangay?.name ?? 'No barangay', formatDate(item.submitted_at), item.status.label].filter(Boolean).join(' · ')}
        </span>
      </span>
    </label>
  )
}

function DuplicateDialog({ concern, open, onClose, action, nearby = [] }) {
  const [search, setSearch] = useState('')
  const [selected, setSelected] = useState(null)
  const term = useDebouncedValue(search)

  const candidates = useQuery({
    queryKey: ['menro', 'concerns', 'duplicates', concern.municipality.id, term],
    queryFn: () =>
      api.get('/menro/concerns', {
        municipality_id: concern.municipality.id,
        search: term || undefined,
        status: 'verified,assigned,in_progress,resolved,submitted,under_verification',
        per_page: 8,
      }),
    enabled: open,
  })

  const nearbyIds = new Set(nearby.map((item) => item.id))
  const options = (candidates.data?.data ?? []).filter((item) => item.id !== concern.id && !nearbyIds.has(item.id))

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Mark as duplicate"
      description="Link this report to the original report from the same municipality."
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button
            disabled={!selected}
            loading={action.isPending}
            onClick={() =>
              action.mutate(
                { path: '/transitions', body: { status: 'duplicate', duplicate_of_id: selected, note: 'This concern is already being handled under an earlier report.' } },
                { onSuccess: onClose },
              )
            }
          >
            Link duplicate
          </Button>
        </>
      }
    >
      <fieldset className="space-y-2">
        <legend className="sr-only">Original report</legend>
        {nearby.length > 0 && (
          <>
            <p className="text-xs font-semibold tracking-wide text-muted uppercase">Nearby</p>
            {nearby.map((item) => (
              <DuplicateOption
                key={item.id}
                item={item}
                selected={selected === item.id}
                onSelect={() => setSelected(item.id)}
                hint={`${formatDistance(item.distance_m)} away${item.same_category ? ', same category' : ''}`}
              />
            ))}
          </>
        )}
        <TextField
          label="Find the original report"
          className={nearby.length > 0 ? 'pt-2' : undefined}
          value={search}
          onChange={(event) => setSearch(event.target.value)}
          placeholder="Reference or description"
        />
        {options.map((item) => (
          <DuplicateOption key={item.id} item={item} selected={selected === item.id} onSelect={() => setSelected(item.id)} />
        ))}
        {!options.length && <p className="text-sm text-muted">{candidates.isLoading ? 'Searching…' : 'No matching reports.'}</p>}
      </fieldset>
      {errorFor(action, 'duplicate_of_id') && <p className="mt-2 text-xs font-medium text-danger-700">{errorFor(action, 'duplicate_of_id')}</p>}
    </Modal>
  )
}

function AssignmentPanel({ concern, actions, timeZone }) {
  const action = useConcernAction(concern.id, (data) => `${data.reference} assigned to ${data.assignee?.name}.`)
  const staff = useQuery({ ...staffQuery(concern.municipality.id), enabled: actions.includes('assign') || actions.includes('reassign') })
  const [values, setValues] = useState({ assigned_to_id: '', target_date: '', note: '' })
  const current = concern.current_assignment
  const canAssign = actions.includes('assign') || actions.includes('reassign')

  return (
    <Card title="Assignment">
      {current ? (
        <div className="space-y-1">
          <p className="font-semibold text-ink">{current.assignee.name}</p>
          <p className="text-sm text-muted">
            Assigned by {current.assigned_by ?? 'MENRO'} · {formatDateTime(current.assigned_at, timeZone)}
          </p>
          <p className="text-sm text-muted">
            {concern.office_name}
            {current.target_date ? ` · Target: ${formatDate(current.target_date, 'UTC')}` : ''}
          </p>
          {current.note && <p className="mt-2 rounded-lg bg-canvas-raised p-2 text-sm text-ink-soft">{current.note}</p>}
        </div>
      ) : (
        <p className="text-sm text-muted">{concern.status.value === 'verified' ? 'Verified and ready for assignment.' : 'Not assigned yet.'}</p>
      )}

      {canAssign && (
        <form
          className="mt-4 space-y-3 border-t border-line pt-4"
          onSubmit={(event) => {
            event.preventDefault()
            action.mutate(
              { path: '/assignments', body: { ...values, assigned_to_id: Number(values.assigned_to_id) || null, target_date: values.target_date || null } },
              { onSuccess: () => setValues({ assigned_to_id: '', target_date: '', note: '' }) },
            )
          }}
        >
          <SelectField
            label={current ? 'Reassign to' : 'Assign to'}
            required
            placeholder="Select staff"
            value={values.assigned_to_id}
            onChange={(event) => setValues({ ...values, assigned_to_id: event.target.value })}
            options={(staff.data ?? [])
              .filter((member) => member.id !== current?.assignee.id)
              .map((member) => ({ value: member.id, label: `${member.name} · ${member.open_assignments} open` }))}
            error={errorFor(action, 'assigned_to_id')}
          />
          <TextField
            label="Target date"
            type="date"
            min={toDateInput(new Date(), timeZone)}
            value={values.target_date}
            onChange={(event) => setValues({ ...values, target_date: event.target.value })}
            error={errorFor(action, 'target_date')}
          />
          <TextareaField label="Instructions (MENRO only)" rows={2} value={values.note} onChange={(event) => setValues({ ...values, note: event.target.value })} />
          <Button type="submit" loading={action.isPending} className="w-full sm:w-auto">
            {current ? 'Reassign' : 'Assign report'}
          </Button>
        </form>
      )}

      {concern.assignments.length > 1 && (
        <details className="mt-4 text-sm">
          <summary className="cursor-pointer font-semibold text-brand-700">Assignment history ({concern.assignments.length})</summary>
          <ul className="mt-2 space-y-1.5">
            {concern.assignments.map((assignment) => (
              <li key={assignment.id} className="text-muted">
                {assignment.assignee.name} · {formatDateTime(assignment.assigned_at, timeZone)}
                {assignment.ended_at ? ` → ${formatDateTime(assignment.ended_at, timeZone)}` : ' (current)'}
              </li>
            ))}
          </ul>
        </details>
      )}
    </Card>
  )
}

function ResponsePanel({ concern, actions, timeZone }) {
  const action = useConcernAction(concern.id, 'Response note saved.')
  const [values, setValues] = useState({ notes: '', visibility: 'public', start_work: true })
  const [photos, setPhotos] = useState([])
  const canRespond = actions.includes('record_response')

  return (
    <>
      <Card title="Response notes">
        {concern.responses.length ? (
          <ol className="space-y-4">
            {concern.responses.map((response) => (
              <li key={response.id}>
                <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-ink">
                  {formatDateTime(response.responded_at, timeZone)} — {response.responder}
                  {response.visibility === 'internal' && (
                    <Badge tone="neutral">
                      <Lock aria-hidden="true" className="mr-0.5 inline size-3" />
                      MENRO only
                    </Badge>
                  )}
                </p>
                <p className="mt-1 text-sm break-words whitespace-pre-line text-ink-soft">{response.notes}</p>
              </li>
            ))}
          </ol>
        ) : (
          <p className="text-sm text-muted">No response activity recorded yet.</p>
        )}
      </Card>

      {canRespond && (
        <Card title="Update response" description={`Current status · ${concern.status.label}`}>
          <form
            className="space-y-3"
            onSubmit={(event) => {
              event.preventDefault()
              action.mutate(
                {
                  path: '/responses',
                  body: toFormData({ ...values, start_work: actions.includes('start_work') ? values.start_work : false, photos }),
                },
                {
                  onSuccess: () => {
                    setValues({ notes: '', visibility: 'public', start_work: true })
                    setPhotos([])
                  },
                },
              )
            }}
          >
            <TextareaField
              label="Action note"
              required
              rows={3}
              value={values.notes}
              onChange={(event) => setValues({ ...values, notes: event.target.value })}
              placeholder="What was done on site, and what happens next?"
              error={errorFor(action, 'notes')}
            />
            <SelectField
              label="Visibility"
              value={values.visibility}
              onChange={(event) => setValues({ ...values, visibility: event.target.value })}
              options={[
                { value: 'public', label: 'Visible to the reporter' },
                { value: 'internal', label: 'MENRO only' },
              ]}
            />
            {actions.includes('start_work') && (
              <Checkbox label="Mark the report as In Progress" checked={values.start_work} onChange={(event) => setValues({ ...values, start_work: event.target.checked })} />
            )}
            <FileDropzone files={photos} onChange={setPhotos} label="Response photos" error={errorFor(action, 'photos', 'photos.0')} />
            <Button type="submit" variant="secondary" loading={action.isPending} iconRight={ArrowRight}>
              Save response note
            </Button>
          </form>
        </Card>
      )}
    </>
  )
}

function ResolutionPanel({ concern }) {
  const action = useConcernAction(concern.id, (data) => `${data.reference} marked resolved. The resident has been notified.`)
  const [description, setDescription] = useState('')
  const [photos, setPhotos] = useState([])
  const [checks, setChecks] = useState({ evidence: false, location: false })

  return (
    <Card title="Complete the resolution" description="Required evidence and confirmation before the report is marked Resolved.">
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault()
          action.mutate({
            path: '/resolution',
            body: toFormData({ description, photos, evidence_confirmed: checks.evidence, location_confirmed: checks.location }),
          })
        }}
      >
        <TextareaField
          label="Resolution description"
          required
          rows={4}
          value={description}
          onChange={(event) => setDescription(event.target.value)}
          placeholder="What was removed or fixed, and how is follow-up handled?"
          error={errorFor(action, 'description')}
        />
        <FileDropzone files={photos} onChange={setPhotos} label="Resolution evidence" required error={errorFor(action, 'photos', 'photos.0')} />
        <div className="space-y-1">
          <Checkbox label="Evidence shows the completed work" checked={checks.evidence} onChange={(event) => setChecks({ ...checks, evidence: event.target.checked })} error={errorFor(action, 'evidence_confirmed')} />
          <Checkbox label="Location and completion details confirmed" checked={checks.location} onChange={(event) => setChecks({ ...checks, location: event.target.checked })} error={errorFor(action, 'location_confirmed')} />
        </div>
        <Notice tone="success" title="Completion will notify the resident" icon={CircleCheck}>
          The existing verification credit is not awarded again.
        </Notice>
        {errorFor(action, 'status') && <Notice tone="danger">{errorFor(action, 'status')}</Notice>}
        <Button type="submit" loading={action.isPending} iconRight={ArrowRight} className="w-full sm:w-auto">
          Confirm resolution
        </Button>
      </form>
    </Card>
  )
}

function ReopenPanel({ concern, initialReason = '' }) {
  const action = useConcernAction(concern.id, (data) => `${data.reference} reopened as ${data.status.label}.`)
  const [reason, setReason] = useState(initialReason)
  const [confirming, setConfirming] = useState(false)

  return (
    <Card title="Reopen report" description="History and previous resolutions are kept. The reporter sees your reason.">
      <TextareaField
        label="Reason"
        required
        rows={2}
        value={reason}
        onChange={(event) => setReason(event.target.value)}
        error={errorFor(action, 'reason')}
        autoFocus={Boolean(initialReason)}
      />
      <Button variant="secondary" icon={RotateCcw} className="mt-3" disabled={reason.trim().length < 5} onClick={() => setConfirming(true)}>
        Reopen
      </Button>
      <ConfirmDialog
        open={confirming}
        onClose={() => setConfirming(false)}
        title={`Reopen ${concern.reference}?`}
        message="The report returns to the workflow and the reporter is notified with your reason."
        confirmLabel="Reopen report"
        loading={action.isPending}
        onConfirm={() => action.mutate({ path: '/reopen', body: { reason } }, { onSettled: () => setConfirming(false) })}
      />
    </Card>
  )
}

const FOLLOW_UP_OUTCOMES = {
  reopened: 'Reopened',
  kept_resolved: 'Kept resolved',
}

/**
 * The reporter says a resolved concern persists. While it is open,
 * administrators reopen the report or keep it resolved with a reply.
 */
function FollowUpCard({ concern, actions, timeZone, onReopen }) {
  const action = useConcernAction(concern.id, 'Reply sent. The report stays resolved.')
  const [replying, setReplying] = useState(false)
  const [reply, setReply] = useState('')
  const followUp = concern.follow_up
  const open = !followUp.closed_at

  return (
    <Card
      title={open ? 'Reporter says it persists' : 'Reporter follow-up'}
      description={`Sent ${formatDateTime(followUp.created_at, timeZone)}`}
      className={open ? 'ring-2 ring-attention-200' : undefined}
    >
      <p className="text-sm break-words whitespace-pre-line text-ink-soft">{followUp.note}</p>
      {!open && (
        <p className="mt-3 border-t border-line pt-3 text-sm text-muted">
          <span className="font-semibold text-ink">{FOLLOW_UP_OUTCOMES[followUp.outcome] ?? 'Answered'}</span>
          {' · '}
          {formatDateTime(followUp.closed_at, timeZone)}
          {followUp.reply && <span className="mt-1 block break-words text-ink-soft">{followUp.reply}</span>}
        </p>
      )}
      {open && actions.includes('answer_follow_up') && (
        <div className="mt-4 flex flex-wrap gap-2">
          {actions.includes('reopen') && (
            <Button icon={RotateCcw} onClick={onReopen}>
              Reopen report
            </Button>
          )}
          <Button variant="secondary" onClick={() => setReplying(true)}>
            Keep resolved
          </Button>
        </div>
      )}

      <Modal
        open={replying}
        onClose={() => setReplying(false)}
        title={`Keep ${concern.reference} resolved`}
        description="The reporter sees your reply with their report."
        footer={
          <>
            <Button variant="secondary" onClick={() => setReplying(false)}>
              Cancel
            </Button>
            <Button
              loading={action.isPending}
              onClick={() => action.mutate({ path: '/follow-up/close', body: { reply } }, { onSuccess: () => setReplying(false) })}
            >
              Send reply
            </Button>
          </>
        }
      >
        <TextareaField
          label="Reply to the reporter"
          required
          rows={3}
          value={reply}
          onChange={(event) => setReply(event.target.value)}
          placeholder="e.g. The site was inspected again on Monday and is clear."
          error={errorFor(action, 'reply')}
        />
      </Modal>
    </Card>
  )
}

/** Other reports close to this one, to spot duplicates before deciding. */
function NearbyReportsCard({ nearby, timeZone }) {
  const rows = nearby.data?.data ?? []
  const meta = nearby.data?.meta

  return (
    <Card
      title="Possible duplicates nearby"
      description={meta ? `Other reports within ${meta.radius_m} m, submitted within ${meta.window_days} days` : 'Other reports close to this location'}
    >
      {nearby.isLoading ? (
        <SkeletonList rows={2} />
      ) : nearby.isError ? (
        <p className="text-sm text-muted">Nearby reports could not be loaded.</p>
      ) : rows.length ? (
        <ul className="-mx-2.5 -my-1">
          {rows.map((row) => (
            <li key={row.id}>
              <ReportListItem
                report={row}
                to={`/menro/concerns/${row.id}`}
                timeZone={timeZone}
                extra={
                  <>
                    {row.same_category && <Badge tone="brand">Same category</Badge>}
                    <Badge tone="neutral">{formatDistance(row.distance_m)} away</Badge>
                  </>
                }
              />
            </li>
          ))}
        </ul>
      ) : (
        <p className="text-sm text-muted">No other open or resolved reports nearby.</p>
      )}
    </Card>
  )
}

function PriorityControl({ concern }) {
  const action = useConcernAction(concern.id, (data) => `Priority set to ${data.priority}.`)
  const high = concern.priority === 'high'

  return (
    <Button
      variant="secondary"
      size="sm"
      icon={TriangleAlert}
      loading={action.isPending}
      onClick={() => action.mutate({ method: 'patch', path: '', body: { priority: high ? 'normal' : 'high' } })}
    >
      {high ? 'Clear high priority' : 'Flag high priority'}
    </Button>
  )
}

/** What the resident submitted: photos beside the description once the card is wide enough. */
function ReportDetails({ concern, photos, timeZone }) {
  const place = [concern.barangay && `Brgy. ${concern.barangay.name}`, concern.municipality.name].filter(Boolean).join(', ')

  return (
    <Card title="Report details" bodyClassName="@container">
      <div className={clsx('grid grid-cols-1 gap-5', photos.length > 0 && '@lg:grid-cols-2')}>
        {photos.length > 0 && <EvidenceGallery items={photos} timeZone={timeZone} label="Report photo" columns={photos.length > 1 ? 'grid-cols-2' : 'grid-cols-1'} />}
        <div className="min-w-0">
          <p className="text-sm leading-6 break-words whitespace-pre-line text-ink-soft">{concern.description}</p>
          <dl className="mt-4 grid grid-cols-[minmax(0,7.5rem)_minmax(0,1fr)] gap-x-4 gap-y-2.5 border-t border-line pt-4 text-sm">
            <dt className="text-muted">Submitted</dt>
            <dd className="text-ink">{formatDateTime(concern.submitted_at, timeZone, { withYear: true })}</dd>
            <dt className="text-muted">Location</dt>
            <dd className="break-words text-ink">{place}</dd>
            {concern.location_description && (
              <>
                <dt className="text-muted">Location details</dt>
                <dd className="break-words text-ink">{concern.location_description}</dd>
              </>
            )}
            <dt className="text-muted">Pinned by</dt>
            <dd className="text-ink">{concern.location_source_label}</dd>
            {concern.duplicate_of && (
              <>
                <dt className="text-muted">Duplicate of</dt>
                <dd>
                  <Link to={`/menro/concerns/${concern.duplicate_of.id}`} className="font-mono font-semibold text-brand-700 hover:underline">
                    {concern.duplicate_of.reference}
                  </Link>
                </dd>
              </>
            )}
          </dl>
        </div>
      </div>
    </Card>
  )
}

/** The reporter's other reports in this municipality, to weigh this one. */
function ReporterRecord({ history, municipalityName }) {
  if (!history.total) return <p className="text-muted">First report in {municipalityName}.</p>

  const parts = [`${formatNumber(history.verified)} verified`, `${formatNumber(history.rejected)} rejected`, `${formatNumber(history.duplicate)} duplicate`]
  if (history.pending) parts.push(`${formatNumber(history.pending)} awaiting review`)

  return (
    <p className="text-muted">
      Other reports in {municipalityName}: {parts.join(' · ')}
    </p>
  )
}

function ReporterCard({ reporter, municipalityName }) {
  return (
    <Card title="Reporter" description="Visible to authorized MENRO personnel only">
      <div className="flex items-start gap-3">
        <Avatar name={reporter.name} />
        <div className="min-w-0 space-y-1 text-sm">
          <p className="pt-0.5 font-semibold text-ink">{reporter.name}</p>
          {reporter.history && <ReporterRecord history={reporter.history} municipalityName={municipalityName} />}
          {reporter.email && (
            <a href={`mailto:${reporter.email}`} className="flex items-center gap-2 break-all text-muted hover:text-brand-700">
              <Mail aria-hidden="true" className="size-4 shrink-0" />
              {reporter.email}
            </a>
          )}
          {reporter.phone && (
            <a href={`tel:${reporter.phone}`} className="flex items-center gap-2 text-muted hover:text-brand-700">
              <Phone aria-hidden="true" className="size-4 shrink-0" />
              {reporter.phone}
            </a>
          )}
        </div>
      </div>
    </Card>
  )
}

/**
 * One report's workspace: the record on the left (details, activity,
 * history) and a rail on the right with the actions open to this user,
 * then the reporter and the map.
 */
export function ConcernWorkspacePage() {
  const { id } = useParams()
  const concern = useQuery({
    queryKey: ['menro', 'concern', Number(id)],
    queryFn: () => api.get(`/menro/concerns/${id}`).then((response) => response.data),
  })
  const config = useQuery(mapConfigQuery(concern.data?.municipality?.id))
  const verificationActions = ['start_verification', 'verify', 'reject', 'mark_duplicate'].filter((action) => concern.data?.permissions.actions.includes(action))
  const nearby = useQuery({
    queryKey: ['menro', 'concern', Number(id), 'nearby'],
    queryFn: () => api.get(`/menro/concerns/${id}/nearby`),
    enabled: verificationActions.length > 0,
  })
  // Set by "Reopen report" on a follow-up; remounts the reopen form with a suggested reason.
  const [reopenSeed, setReopenSeed] = useState('')
  useDocumentTitle(concern.data ? `${concern.data.reference} · Response` : 'Report')

  if (concern.isLoading) return <PageLoader label="Loading report" />
  if (concern.isError) return <ErrorState error={concern.error} onRetry={concern.refetch} />

  const data = concern.data
  const actions = data.permissions.actions
  const timeZone = config.data?.timezone
  const reportPhotos = data.evidence.filter((item) => item.purpose === 'report')
  const workPhotos = data.evidence.filter((item) => item.purpose !== 'report')
  const showAssignment = ['verified', 'assigned', 'in_progress', 'resolved'].includes(data.status.value)
  const verifying = data.status.value === 'submitted' || data.status.value === 'under_verification'
  const nearbyRows = verificationActions.length > 0 ? (nearby.data?.data ?? []) : []
  const markers = [
    { id: data.id, reference: data.reference, lat: data.latitude, lng: data.longitude, status: data.status, category: data.category, is_mine: true },
    ...nearbyRows.map((row) => ({ id: row.id, reference: row.reference, lat: row.latitude, lng: row.longitude, status: row.status, category: row.category, is_mine: false })),
  ]

  return (
    <div className="space-y-5">
      <Link to="/menro/concerns" className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        Concern management
      </Link>

      <header className="space-y-1">
        <DemoBanner show={data.is_demo} scope={`${data.municipality.name} coverage enforced`} />
        <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div className="min-w-0">
            <p className="eyebrow">
              {verifying ? 'Verification' : 'Response & resolution'} · <span className="font-mono tracking-normal normal-case">{data.reference}</span>
            </p>
            <h1 className="mt-1 text-2xl leading-tight font-bold tracking-tight sm:text-[1.75rem]">{data.category.name}</h1>
            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm text-muted">
              <StatusBadge status={data.status} />
              {data.priority === 'high' && (
                <Badge tone="attention">
                  <TriangleAlert aria-hidden="true" className="mr-0.5 inline size-3" />
                  High priority
                </Badge>
              )}
              <span className="inline-flex min-w-0 items-center gap-1.5">
                <Lock aria-hidden="true" className="size-3.5 shrink-0" />
                {data.office_name} · Locked to {data.municipality.name}
              </span>
            </div>
          </div>
          {actions.includes('set_priority') && (
            <div className="shrink-0">
              <PriorityControl concern={data} />
            </div>
          )}
        </div>
      </header>

      {data.status.value === 'in_progress' && (
        <Notice tone="attention" title={`In progress · ${data.current_assignment ? `assigned to ${data.current_assignment.assignee.name}` : 'response under way'}`}>
          Completion is not confirmed until the resolution is documented; the report remains In Progress.
        </Notice>
      )}

      <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] xl:grid-cols-[minmax(0,1fr)_26rem]">
        <div className="min-w-0 space-y-5">
          <ReportDetails concern={data} photos={reportPhotos} timeZone={timeZone} />
          {(showAssignment || data.responses.length > 0) && <ResponsePanel concern={data} actions={actions} timeZone={timeZone} />}
          {data.resolution && (
            <Card title="Resolution">
              <p className="text-sm leading-6 break-words text-ink">{data.resolution.description}</p>
              <p className="mt-2 text-xs text-muted">
                {data.resolution.resolved_by} · {formatDateTime(data.resolution.resolved_at, timeZone, { withYear: true })}
              </p>
            </Card>
          )}
          {data.previous_resolutions?.length > 0 && (
            <Card title="Earlier resolutions" description="Superseded when the report was reopened">
              <ul className="space-y-3 text-sm">
                {data.previous_resolutions.map((resolution) => (
                  <li key={resolution.id}>
                    <p className="text-ink-soft">{resolution.description}</p>
                    <p className="text-xs text-muted">
                      {resolution.resolved_by} · {formatDateTime(resolution.resolved_at, timeZone)} · reopened {formatDateTime(resolution.superseded_at, timeZone)}
                    </p>
                  </li>
                ))}
              </ul>
            </Card>
          )}
          {workPhotos.length > 0 && (
            <Card title="Response & resolution evidence">
              <EvidenceGallery items={workPhotos} timeZone={timeZone} label="Evidence" />
            </Card>
          )}
          <Card title="Previous status events">
            <ReportJourney timeline={data.timeline} currentStatus={data.status.value} points={data.points_awarded} timeZone={timeZone} showActors />
          </Card>
        </div>

        <aside aria-label="Actions and context" className="min-w-0 space-y-5">
          {data.permissions.own_report && data.permissions.can_manage && (
            <Notice title="Your own report">You submitted this report, so another administrator reviews it. This keeps EcoPoints fair.</Notice>
          )}
          {data.follow_up && (
            <FollowUpCard
              concern={data}
              actions={actions}
              timeZone={timeZone}
              onReopen={() => setReopenSeed('Reopened after your follow-up: the concern persists. MENRO will check the site again.')}
            />
          )}
          {verificationActions.length > 0 && <VerificationPanel concern={data} actions={actions} points={config.data?.verification_points ?? 0} nearby={nearbyRows} />}
          {verificationActions.length > 0 && <NearbyReportsCard nearby={nearby} timeZone={timeZone} />}
          {showAssignment && <AssignmentPanel concern={data} actions={actions} timeZone={timeZone} />}
          {actions.includes('resolve') && <ResolutionPanel concern={data} />}
          {actions.includes('reopen') && <ReopenPanel key={reopenSeed} concern={data} initialReason={reopenSeed} />}
          {!actions.length && (
            <Notice tone="info" title="Read-only">
              You can view this report, but its current status has no actions available to you.
            </Notice>
          )}
          {data.reporter && <ReporterCard reporter={data.reporter} municipalityName={data.municipality.name} />}
          <Card title="Location" description={nearbyRows.length > 0 ? 'This report is outlined; nearby reports are shown around it.' : undefined}>
            <MapViewToggle destination={toPoint(data.latitude, data.longitude)} destinationLabel={`Report ${data.reference}`} className="h-60">
              <MunicipalityMap
                config={config.data}
                markers={markers}
                focus={{ lat: data.latitude, lng: data.longitude }}
                className="h-60"
                renderPopup={(marker) => (
                  <div className="w-44 space-y-1 text-ink">
                    <p className="font-mono text-xs text-muted">{marker.reference}</p>
                    <p className="font-semibold">{marker.category?.name}</p>
                    <StatusBadge status={marker.status} />
                    {marker.id !== data.id && (
                      <Link to={`/menro/concerns/${marker.id}`} className="block text-sm font-semibold text-brand-700">
                        Open report
                      </Link>
                    )}
                  </div>
                )}
              />
            </MapViewToggle>
            <MapLegend config={config.data} approximate={false} demo={data.is_demo} />
            <div className="mt-4 space-y-4 border-t border-line pt-4">
              <LocationFacts concern={data} />
              {data.permissions.can_navigate &&
                (toPoint(data.latitude, data.longitude) ? (
                  <Button to={`/menro/concerns/${data.id}/navigate`} state={{ autoLocate: true }} icon={Navigation} className="w-full">
                    Navigate to report
                  </Button>
                ) : (
                  <p className="text-sm text-muted">Directions are unavailable because this report has no valid map location.</p>
                ))}
            </div>
          </Card>
        </aside>
      </div>
    </div>
  )
}
