import clsx from 'clsx'
import { Check, Landmark, MapPin, RefreshCw } from 'lucide-react'
import { useId } from 'react'
import { Button } from '../../components/ui/Button'
import { Notice, Skeleton } from '../../components/ui/feedback'
import { SelectField } from '../../components/ui/inputs'
import { useSettings } from '../../hooks/useSettings'

/** Municipalities are shown as cards up to this many, then as a dropdown. */
const PICKER_LIMIT = 6

/** Municipality choice as cards while the list is short; a dropdown beyond that. */
export function MunicipalityPicker({ query, value, onChange, error }) {
  const { branding } = useSettings()
  const id = useId()
  const municipalities = query.data ?? []

  if (query.isLoading) {
    return (
      <div role="status" aria-label="Loading municipalities" className="space-y-2">
        <Skeleton className="h-4 w-28" />
        <Skeleton className="h-16 w-full" />
      </div>
    )
  }

  if (query.isError) {
    return (
      <div role="alert">
        <Notice tone="danger" title="Municipalities could not be loaded">
          <p>{query.error?.message}</p>
          <Button variant="secondary" size="sm" icon={RefreshCw} className="mt-2" loading={query.isFetching} onClick={() => query.refetch()}>
            Try again
          </Button>
        </Notice>
      </div>
    )
  }

  if (!municipalities.length) {
    return (
      <Notice tone="attention" title="No municipalities yet">
        {branding.name} is set up one municipality at a time. Ask your local environment office about joining.
      </Notice>
    )
  }

  if (municipalities.length > PICKER_LIMIT) {
    return (
      <SelectField
        label="Municipality"
        icon={Landmark}
        required
        placeholder="Select municipality"
        options={municipalities.map((item) => ({ value: item.id, label: item.name }))}
        value={value}
        onChange={onChange}
        error={error}
      />
    )
  }

  return (
    <fieldset aria-describedby={error ? `${id}-error` : undefined} className="min-w-0">
      <legend className="text-sm font-medium text-ink">
        Municipality
        <span className="text-danger-600" aria-hidden="true">
          {' '}
          *
        </span>
      </legend>
      <div className="mt-1.5 grid grid-cols-1 gap-2">
        {municipalities.map((municipality) => {
          const checked = String(municipality.id) === String(value)

          return (
            <label
              key={municipality.id}
              className={clsx(
                'flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition-[transform,border-color,background-color,box-shadow] duration-200 has-[input:focus-visible]:ring-3 has-[input:focus-visible]:ring-brand-300',
                checked && 'border-brand-500 bg-brand-50/60 shadow-[var(--shadow-card)]',
                !checked && (error ? 'border-danger-600' : 'border-line-strong hover:-translate-y-px hover:border-brand-300 hover:shadow-sm'),
              )}
            >
              <input
                type="radio"
                name="municipality_id"
                value={municipality.id}
                checked={checked}
                onChange={onChange}
                aria-invalid={error ? true : undefined}
                className="sr-only"
              />
              <span
                className={clsx(
                  'inline-flex size-10 shrink-0 items-center justify-center rounded-xl transition-colors',
                  checked ? 'bg-primary text-on-primary' : 'bg-lagoon-50 text-lagoon-700',
                )}
              >
                <Landmark aria-hidden="true" className="size-5" />
              </span>
              <span className="min-w-0 flex-1">
                <span className="block font-semibold text-ink">{municipality.name}</span>
                <span className="block truncate text-xs text-muted">{[municipality.office?.name, municipality.province?.name].filter(Boolean).join(' · ')}</span>
              </span>
              <span
                aria-hidden="true"
                className={clsx(
                  'inline-flex size-5 shrink-0 items-center justify-center rounded-full border-2 transition-colors',
                  checked ? 'border-primary bg-primary text-on-primary' : 'border-line-strong',
                )}
              >
                {checked && <Check className="size-3 animate-pop-in" strokeWidth={3} />}
              </span>
            </label>
          )
        })}
      </div>
      {error && (
        <p id={`${id}-error`} className="mt-1.5 text-xs leading-5 font-medium text-danger-700">
          {error}
        </p>
      )}
    </fieldset>
  )
}

/** Barangay within the chosen municipality; optional, so a failed load never blocks the form. */
export function BarangaySelect({ query, municipalityId, value, onChange, error }) {
  return (
    <SelectField
      label="Barangay"
      icon={MapPin}
      hint={
        query.isError ? (
          <span className="text-danger-700">
            Barangays could not be loaded. You can continue without one or{' '}
            <button type="button" onClick={() => query.refetch()} className="font-semibold underline underline-offset-2">
              try again
            </button>
            .
          </span>
        ) : municipalityId ? (
          'Optional. Helps MENRO spot recurring concerns.'
        ) : undefined
      }
      placeholder={municipalityId ? (query.isLoading ? 'Loading…' : query.isError ? 'Barangays unavailable' : 'Select barangay') : 'Choose a municipality first'}
      disabled={!municipalityId}
      options={(query.data ?? []).map((barangay) => ({ value: barangay.id, label: barangay.name }))}
      value={value}
      onChange={onChange}
      error={error}
    />
  )
}
