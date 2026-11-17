import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, Lock } from 'lucide-react'
import { useMemo, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { LocationPicker } from '../../components/map/LocationPicker'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, FormError, Notice, PageLoader, Skeleton } from '../../components/ui/feedback'
import { SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useStaffMunicipality } from '../../hooks/useStaffMunicipality'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { fromLocalInput, toLocalInput } from '../../lib/format'
import { barangaysQuery, mapConfigQuery, municipalitiesQuery } from '../../lib/queries'
import { EVENT_TYPES } from '../../lib/status'

function initialValues(event, municipalityId, timeZone) {
  if (event) {
    return {
      title: event.title,
      type: event.type.value,
      description: event.description,
      municipality_id: event.municipality_id,
      barangay_id: event.barangay?.id ?? '',
      location_name: event.location_name,
      location: event.location ?? null,
      starts_local: toLocalInput(event.starts_at, timeZone),
      ends_local: toLocalInput(event.ends_at, timeZone),
      capacity: event.capacity ?? '',
      points: event.points,
      what_to_bring: event.what_to_bring ?? '',
    }
  }

  // Next Saturday, 7:00 to 10:00 AM: a typical clean-up slot.
  const start = new Date()
  start.setDate(start.getDate() + (((6 - start.getDay() + 7) % 7) || 7))
  start.setHours(7, 0, 0, 0)
  const end = new Date(start.getTime() + 3 * 3600000)

  return {
    title: '',
    type: 'clean_up',
    description: '',
    municipality_id: municipalityId ?? '',
    barangay_id: '',
    location_name: '',
    location: null,
    starts_local: toLocalInput(start, timeZone),
    ends_local: toLocalInput(end, timeZone),
    capacity: '',
    points: 30,
    what_to_bring: '',
  }
}

export function EventFormPage({ basePath }) {
  const { id } = useParams()
  const editing = Boolean(id)
  useDocumentTitle(editing ? 'Edit event' : 'New event')
  const { user } = useAuth()
  const { municipality } = useStaffMunicipality()
  const navigate = useNavigate()
  const toast = useToast()
  const queryClient = useQueryClient()

  const event = useQuery({
    queryKey: ['manage', 'event', Number(id)],
    queryFn: () => api.get(`/manage/events/${id}`).then((response) => response.data),
    enabled: editing,
  })

  if (editing && event.isLoading) return <PageLoader label="Loading event" />
  if (editing && event.isError) return <ErrorState error={event.error} onRetry={event.refetch} />

  return (
    <EventForm
      key={event.data?.updated_at ?? 'new'}
      basePath={basePath}
      event={event.data}
      municipality={municipality}
      isSystemAdmin={Boolean(user?.abilities?.manage_platform)}
      onSaved={(saved) => {
        queryClient.invalidateQueries({ queryKey: ['manage'] })
        queryClient.invalidateQueries({ queryKey: ['events'] })
        toast.success(editing ? 'Event updated.' : 'Draft saved. Publish it to tell residents.')
        navigate(`${basePath}/${saved.id}`)
      }}
    />
  )
}

function EventForm({ basePath, event, municipality, isSystemAdmin, onSaved }) {
  const editing = Boolean(event)
  const published = event?.status.value === 'published'
  const [values, setValues] = useState(() => initialValues(event, municipality?.id, municipality?.timezone))
  const initial = useMemo(() => initialValues(event, municipality?.id, municipality?.timezone), [event, municipality])

  const municipalities = useQuery({ ...municipalitiesQuery(), enabled: isSystemAdmin })
  const municipalityId = values.municipality_id || municipality?.id
  const selectedMunicipality = (municipalities.data ?? []).find((item) => item.id === Number(municipalityId)) ?? municipality
  const timeZone = selectedMunicipality?.timezone ?? 'Asia/Manila'
  const barangays = useQuery(barangaysQuery(municipalityId))
  const config = useQuery(mapConfigQuery(municipalityId))

  const save = useMutation({
    mutationFn: () => {
      const pinned = values.location && values.location.lat !== '' && values.location.lng !== ''
      const body = {
        title: values.title,
        type: values.type,
        description: values.description,
        municipality_id: Number(municipalityId) || null,
        barangay_id: values.barangay_id ? Number(values.barangay_id) : null,
        location_name: values.location_name,
        latitude: pinned ? Number(values.location.lat) : null,
        longitude: pinned ? Number(values.location.lng) : null,
        // Unchanged times are sent exactly as stored, so registrants are
        // only told about a real schedule change.
        starts_at: editing && values.starts_local === initial.starts_local ? event.starts_at : fromLocalInput(values.starts_local, timeZone),
        ends_at: editing && values.ends_local === initial.ends_local ? event.ends_at : fromLocalInput(values.ends_local, timeZone),
        capacity: values.capacity ? Number(values.capacity) : null,
        points: Number(values.points),
        what_to_bring: values.what_to_bring || null,
      }
      return editing ? api.put(`/manage/events/${event.id}`, body) : api.post('/manage/events', body)
    },
    onSuccess: (response) => onSaved(response.data),
  })

  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (input) => setValues((current) => ({ ...current, [field]: input.target.value }))

  return (
    <div className="space-y-5">
      <Link to={editing ? `${basePath}/${event.id}` : basePath} className="inline-flex min-h-10 items-center gap-1.5 text-sm font-semibold text-brand-700 hover:text-brand-800">
        <ArrowLeft aria-hidden="true" className="size-4" />
        {editing ? 'Back to event' : 'Eco events'}
      </Link>
      <PageHeader title={editing ? `Edit · ${event.title}` : 'New event'} subtitle="Drafts are not visible to residents. Publishing tells every resident of the municipality." />

      {published && (
        <Notice tone="attention" icon={Lock} title="This event is published">
          EcoPoints and the municipality are locked. Registrants are told if you change the time or place.
        </Notice>
      )}

      <form
        noValidate
        onSubmit={(submit) => {
          submit.preventDefault()
          save.mutate()
        }}
        className="space-y-5"
      >
        <FormError error={save.error} />
        {fieldError('status') && <Notice tone="danger">{fieldError('status')}</Notice>}

        <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
          <Card title="Details">
            <div className="space-y-4">
              <TextField label="Title" required maxLength={160} value={values.title} onChange={set('title')} error={fieldError('title')} placeholder="Coastal Clean-up Day · Malamig Shoreline" />
              <SelectField label="Type" required value={values.type} onChange={set('type')} options={EVENT_TYPES} error={fieldError('type')} />
              <TextareaField label="Description" required rows={4} value={values.description} onChange={set('description')} error={fieldError('description')} hint="What residents will do and why it matters." />
              <TextareaField label="What to bring" rows={2} value={values.what_to_bring} onChange={set('what_to_bring')} error={fieldError('what_to_bring')} hint="Optional, e.g. gloves, a hat, and drinking water." />
            </div>
          </Card>

          <div className="space-y-5">
            <Card title="Schedule" description={`Times are in ${timeZone}. Check-in opens an hour before the start.`}>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <TextField label="Starts" type="datetime-local" required value={values.starts_local} onChange={set('starts_local')} error={fieldError('starts_at')} />
                <TextField label="Ends" type="datetime-local" required value={values.ends_local} onChange={set('ends_local')} error={fieldError('ends_at')} />
              </div>
            </Card>

            <Card title="Places & reward">
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <TextField label="Capacity" type="number" min={1} value={values.capacity} onChange={set('capacity')} error={fieldError('capacity')} hint="Optional. Leave empty for no limit." />
                <TextField
                  label="EcoPoints per attendee"
                  type="number"
                  min={0}
                  max={200}
                  required
                  disabled={published}
                  value={values.points}
                  onChange={set('points')}
                  error={fieldError('points')}
                  hint="Credited only when staff check the resident in."
                />
              </div>
            </Card>
          </div>
        </div>

        <Card title="Location">
          <div className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              {isSystemAdmin ? (
                <SelectField
                  label="Municipality"
                  required
                  disabled={published}
                  placeholder="Select municipality"
                  value={values.municipality_id}
                  onChange={(change) => setValues((current) => ({ ...current, municipality_id: change.target.value, barangay_id: '', location: null }))}
                  options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                  error={fieldError('municipality_id')}
                />
              ) : (
                <p className="self-end pb-2 text-sm text-muted">Municipality: {selectedMunicipality?.name}</p>
              )}
              <SelectField
                label="Barangay"
                placeholder="Not in one barangay"
                value={values.barangay_id}
                onChange={set('barangay_id')}
                options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                error={fieldError('barangay_id')}
              />
              <TextField
                label="Meeting place"
                required
                maxLength={200}
                value={values.location_name}
                onChange={set('location_name')}
                error={fieldError('location_name')}
                placeholder="Malamig shoreline, near the chapel"
                className="sm:col-span-2"
              />
            </div>
            {config.isLoading ? (
              <Skeleton className="h-64 w-full" />
            ) : config.data ? (
              <LocationPicker
                key={municipalityId}
                config={config.data}
                purpose="center"
                label="Event location"
                value={values.location}
                onChange={(position) => setValues((current) => ({ ...current, location: position }))}
                error={fieldError('latitude') ?? fieldError('longitude')}
              />
            ) : (
              <p className="text-sm text-muted">Choose a municipality to pin the meeting place.</p>
            )}
            <p className="text-xs text-muted">Optional. With a pin, residents get an “Open in map” link for directions.</p>
          </div>
        </Card>

        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <Button variant="secondary" to={editing ? `${basePath}/${event.id}` : basePath}>
            Cancel
          </Button>
          <Button type="submit" loading={save.isPending}>
            {editing ? 'Save changes' : 'Save draft'}
          </Button>
        </div>
      </form>
    </div>
  )
}
