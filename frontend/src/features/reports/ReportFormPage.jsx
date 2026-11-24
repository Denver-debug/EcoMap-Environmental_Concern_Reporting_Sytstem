import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowRight, MapPin, TriangleAlert } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router'
import { LocationPicker } from '../../components/map/LocationPicker'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { FileDropzone } from '../../components/ui/FileDropzone'
import { DemoBanner, FormError, Notice, Skeleton } from '../../components/ui/feedback'
import { Checkbox, SelectField, TextareaField, TextField } from '../../components/ui/inputs'
import { PageHeader } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useDraft } from '../../hooks/useDraft'
import { geolocationBlocker } from '../../hooks/useGeolocation'
import { useReverseGeocode } from '../../hooks/useReverseGeocode'
import { useSettings } from '../../hooks/useSettings'
import { api, toFormData } from '../../lib/api'
import { formatDateTime } from '../../lib/format'
import { toPoint } from '../../lib/geo'
import { DynamicIcon } from '../../components/ui/DynamicIcon'
import { barangaysQuery, categoriesQuery, mapConfigQuery, municipalitiesQuery } from '../../lib/queries'
import { LocationPrompt } from './LocationPrompt'
import { NearbyReportsHint } from './NearbyReportsHint'

function CategoryPicker({ categories, value, onChange, error }) {
  return (
    <fieldset className="min-w-0">
      <legend className="text-sm font-medium text-ink">
        Concern category<span className="text-danger-600" aria-hidden="true"> *</span>
      </legend>
      <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
        {categories.map((category) => {
          const selected = String(value) === String(category.id)
          return (
            <label
              key={category.id}
              className={clsx(
                'flex min-h-14 cursor-pointer items-center gap-2.5 rounded-xl border p-3 text-sm font-semibold transition-colors has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-brand-100',
                selected ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-line-strong bg-surface text-ink-soft hover:border-brand-200',
              )}
            >
              <input
                type="radio"
                name="concern_category_id"
                value={category.id}
                checked={selected}
                onChange={() => onChange(category.id)}
                className="sr-only"
              />
              <DynamicIcon name={category.icon} className={clsx('size-5 shrink-0', selected ? 'text-brand-700' : 'text-muted')} />
              <span className="min-w-0 leading-tight">{category.name}</span>
            </label>
          )
        })}
      </div>
      {error && <p className="mt-1.5 text-xs font-medium text-danger-700">{error}</p>}
    </fieldset>
  )
}

export function ReportFormPage() {
  useDocumentTitle('Report a concern')
  const { user } = useAuth()
  // The API refuses reports until the email is verified.
  const unverified = user?.email_verified === false
  const { celebrate } = useCelebration()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { reports: rules } = useSettings()
  const locationRef = useRef(null)

  const emptyValues = {
    municipality_id: user?.municipality?.id ?? '',
    barangay_id: user?.barangay?.id ?? '',
    concern_category_id: '',
    description: '',
    location_description: '',
    accuracy_confirmed: false,
  }
  const emptyLocation = { position: null, source: 'manual', accuracy: null }

  // An unsent report survives a reload or a failed upload. Photos are not
  // kept, and the accuracy confirmation is always given again.
  const [draft, saveDraft, clearDraft] = useDraft(`report.${user?.id}`)
  const [showDraftNotice, setShowDraftNotice] = useState(Boolean(draft))
  const [values, setValues] = useState(() => ({ ...emptyValues, ...draft?.data?.values, accuracy_confirmed: false }))
  const [location, setLocation] = useState(() => draft?.data?.location ?? emptyLocation)
  const [locationError, setLocationError] = useState(null)
  const [photos, setPhotos] = useState([])
  const address = useReverseGeocode(location.position)

  // Camera first, then one prompt to fill the location from the device.
  const [locationPrompt, setLocationPrompt] = useState(false)
  const [initialFix, setInitialFix] = useState(null)
  const [autofill, setAutofill] = useState(null)
  const pendingDetails = useRef(null)

  const snapshot = useDebouncedValue(JSON.stringify({ values: { ...values, accuracy_confirmed: undefined }, location }), 500)
  useEffect(() => {
    const { values: saved, location: savedLocation } = JSON.parse(snapshot)
    if (saved.concern_category_id || saved.description.trim() || saved.location_description.trim() || savedLocation.position) {
      saveDraft({ values: saved, location: savedLocation })
    }
  }, [snapshot, saveDraft])

  function discardDraft() {
    clearDraft()
    setValues(emptyValues)
    setLocation(emptyLocation)
    setShowDraftNotice(false)
  }

  const municipalities = useQuery(municipalitiesQuery())
  const categories = useQuery(categoriesQuery())
  const barangays = useQuery(barangaysQuery(values.municipality_id))
  const config = useQuery(mapConfigQuery(values.municipality_id))

  const submit = useMutation({
    mutationFn: () =>
      api.post(
        '/reports',
        toFormData({
          ...values,
          barangay_id: values.barangay_id || null,
          latitude: location.position?.lat,
          longitude: location.position?.lng,
          location_source: location.source,
          // Accuracy describes the device fix, so it is only sent while the pin stays on it.
          location_accuracy_m: location.source === 'gps' ? location.accuracy : undefined,
          location_address: address.label ?? undefined,
          photos,
        }),
      ),
    onSuccess: (response) => {
      clearDraft()
      queryClient.invalidateQueries({ queryKey: ['reports'] })
      queryClient.invalidateQueries({ queryKey: ['map'] })
      celebrate({
        tone: 'water',
        icon: MapPin,
        eyebrow: response.data.reference,
        title: 'Report sent!',
        message: `Thank you for looking out for ${municipalityName ?? 'your community'}. ${officeName ?? 'MENRO'} will review it, and you will be notified at every step.`,
        points: 0,
        detail: config.data?.verification_points > 0 && (
          <p className="text-sm font-semibold text-brand-700">+{config.data.verification_points} EcoPoints once MENRO verifies it.</p>
        ),
        actions: [{ label: 'Track my report' }],
      })
      navigate(`/app/reports/${response.data.id}`, { replace: true })
    },
  })

  const handleLocation = useCallback((position, source, accuracy = null) => {
    setLocation({ position, source, accuracy: source === 'gps' ? accuracy : null })
    setLocationError(null)
  }, [])
  function askForLocation() {
    if (!location.position && !geolocationBlocker()) setLocationPrompt(true)
  }

  function handleLocated({ fix, place }) {
    setLocationPrompt(false)
    if (place && !place.municipality) {
      setAutofill({ outside: true })
      return
    }

    const municipalityId = place?.municipality?.id ?? values.municipality_id
    setValues((current) => ({
      ...current,
      municipality_id: municipalityId,
      barangay_id: place?.barangay?.id ?? (String(municipalityId) === String(current.municipality_id) ? current.barangay_id : ''),
    }))
    setLocation({ position: { lat: fix.lat, lng: fix.lng }, source: 'gps', accuracy: fix.accuracy })
    setLocationError(null)
    setInitialFix(fix)
    setAutofill({ barangayGuess: place?.barangay?.match === 'nearest' })
    pendingDetails.current = { position: fix, skip: [place?.municipality?.name, place?.barangay?.name].filter(Boolean) }
  }

  // Once the address for the device fix arrives, offer its most specific
  // part (usually the street) as the location details, unless typed already.
  useEffect(() => {
    const pending = pendingDetails.current
    if (!pending || !address.label || location.position?.lat !== pending.position.lat || location.position?.lng !== pending.position.lng) return
    pendingDetails.current = null
    const skip = pending.skip.map((name) => name.toLowerCase())
    const street = address.label
      .split(', ')
      .slice(0, -1)
      .find((part) => !skip.some((name) => name.includes(part.toLowerCase()) || part.toLowerCase().includes(name)))
    if (street) setValues((current) => (current.location_description.trim() ? current : { ...current, location_description: street.slice(0, 160) }))
  }, [address.label, location.position])

  const fieldError = (name) => submit.error?.field?.(name)
  const municipalityName = municipalities.data?.find((item) => String(item.id) === String(values.municipality_id))?.name
  const officeName = municipalities.data?.find((item) => String(item.id) === String(values.municipality_id))?.office?.name

  return (
    <div className="mx-auto max-w-3xl space-y-5">
      <PageHeader
        title="Report a concern"
        subtitle={municipalityName ? `${municipalityName} · Community` : 'Tell your MENRO office what you found'}
        eyebrow={<DemoBanner show={Boolean(user?.is_demo)} />}
      />

      <Notice tone="attention" icon={TriangleAlert}>
        For environmental concerns, not emergencies. For fires, injuries, or immediate danger, contact local emergency hotlines.
      </Notice>

      {showDraftNotice && draft && (
        <Notice tone="info" title="Your unsent report was restored">
          Saved {formatDateTime(draft.savedAt, config.data?.timezone)}. Photos are not kept, so add them again before submitting.{' '}
          <button type="button" onClick={discardDraft} className="font-semibold underline underline-offset-2 hover:no-underline">
            Discard draft
          </button>
        </Notice>
      )}

      {unverified && (
        <Notice tone="info" title="Verify your email to submit">
          Confirm your email address with the link we sent you. You can fill in the report now; the banner above can send a new link.
        </Notice>
      )}

      <form
        noValidate
        onSubmit={(event) => {
          event.preventDefault()
          if (values.municipality_id && !toPoint(location.position?.lat, location.position?.lng)) {
            setLocationError('Set the concern location first: use your current location, tap the map, or enter coordinates.')
            locationRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' })
            return
          }
          submit.mutate()
        }}
        className="space-y-5"
      >
        <FormError error={submit.error} />

        <Card>
          <div className="space-y-5">
            {categories.isLoading ? (
              <Skeleton className="h-32" />
            ) : (
              <CategoryPicker
                categories={categories.data ?? []}
                value={values.concern_category_id}
                onChange={(id) => setValues({ ...values, concern_category_id: id })}
                error={fieldError('concern_category_id')}
              />
            )}

            <TextareaField
              label="Description"
              required
              rows={4}
              maxLength={2000}
              placeholder="What did you see, how big is it, and how long has it been there?"
              value={values.description}
              onChange={(event) => setValues({ ...values, description: event.target.value })}
              error={fieldError('description')}
              hint={`${values.description.length}/2000 characters (at least ${rules.min_description_length}). Avoid sharing other people's personal details.`}
            />
          </div>
        </Card>

        <Card ref={locationRef} className="scroll-mt-24" title="Location" description={municipalityName && values.barangay_id ? `${barangays.data?.find((item) => String(item.id) === String(values.barangay_id))?.name ?? ''}, ${municipalityName}` : undefined}>
          <div className="space-y-4">
            {autofill?.outside && (
              <Notice tone="attention" title="You seem to be outside the covered area">
                Choose the municipality and place the pin on the map where the concern is.
              </Notice>
            )}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <SelectField
                label="Municipality"
                required
                placeholder="Select municipality"
                options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                value={values.municipality_id}
                onChange={(event) => {
                  setValues({ ...values, municipality_id: event.target.value, barangay_id: '' })
                  setLocation({ position: null, source: 'manual', accuracy: null })
                  setInitialFix(null)
                  setAutofill(null)
                }}
                error={fieldError('municipality_id')}
              />
              <SelectField
                label="Barangay"
                placeholder="Select barangay (if known)"
                disabled={!values.municipality_id}
                options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                value={values.barangay_id}
                onChange={(event) => {
                  setValues({ ...values, barangay_id: event.target.value })
                  setAutofill((current) => current && { ...current, barangayGuess: false })
                }}
                error={fieldError('barangay_id')}
                hint={autofill?.barangayGuess ? 'Closest match to your location. Change it if it is wrong.' : undefined}
              />
            </div>
            <TextField
              label="Location details"
              placeholder="e.g. Roadside drainage near the chapel"
              maxLength={160}
              value={values.location_description}
              onChange={(event) => setValues({ ...values, location_description: event.target.value })}
              error={fieldError('location_description')}
            />
            {values.municipality_id ? (
              <LocationPicker
                key={`${values.municipality_id}-${initialFix?.at ?? ''}`}
                config={config.data}
                initialFix={initialFix}
                value={location.position}
                source={location.source}
                address={address}
                onChange={handleLocation}
                error={locationError ?? fieldError('latitude') ?? fieldError('longitude') ?? fieldError('location_source')}
              />
            ) : (
              <p className="text-sm text-muted">Choose a municipality to place the pin.</p>
            )}
            <NearbyReportsHint
              municipalityId={values.municipality_id}
              category={categories.data?.find((item) => String(item.id) === String(values.concern_category_id))}
              position={location.position}
              timeZone={config.data?.timezone}
            />
          </div>
        </Card>

        <Card>
          <FileDropzone
            files={photos}
            onChange={setPhotos}
            label="Supporting photos"
            required={rules.require_photo}
            max={rules.max_photos}
            maxMegabytes={rules.max_photo_mb}
            autoOpenCamera
            onAutoCameraDone={askForLocation}
            error={fieldError('photos') ?? fieldError('photos.0') ?? fieldError('photos.1') ?? fieldError('photos.2') ?? fieldError('photos.3') ?? fieldError('photos.4')}
          />
        </Card>

        <Card>
          <div className="space-y-4">
            <Checkbox
              checked={values.accuracy_confirmed}
              onChange={(event) => setValues({ ...values, accuracy_confirmed: event.target.checked })}
              label="I confirm this report is accurate."
              description={`Only authorized ${officeName ?? 'MENRO'} personnel can view private reporter details.`}
              error={fieldError('accuracy_confirmed')}
            />
            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
              <p className="text-sm text-brand-700">
                No points for submission.{' '}
                {config.data?.verification_points > 0 ? `+${config.data.verification_points} EcoPoints only after verification.` : 'Rewards follow verification.'}
              </p>
              <Button type="submit" size="lg" loading={submit.isPending} disabled={unverified} iconRight={ArrowRight} className="w-full sm:w-auto">
                Submit concern
              </Button>
            </div>
          </div>
        </Card>
      </form>

      <LocationPrompt open={locationPrompt} onClose={() => setLocationPrompt(false)} onLocated={handleLocated} />
    </div>
  )
}
