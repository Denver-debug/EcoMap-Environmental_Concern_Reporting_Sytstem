import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { ArrowLeft, ArrowRight, Check, CircleCheck, EyeOff, Landmark, Mail, MapPin, MapPinned, Phone, RefreshCw, Send, ShieldCheck, UserRound } from 'lucide-react'
import { useId, useRef, useState } from 'react'
import { flushSync } from 'react-dom'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice, Skeleton } from '../../components/ui/feedback'
import { PasswordField, SelectField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { barangaysQuery, municipalitiesQuery } from '../../lib/queries'

const STEPS = [
  {
    title: 'You',
    heading: 'About you',
    description: 'How your MENRO office can reach you about your reports.',
    icon: UserRound,
    fields: ['name', 'email', 'phone'],
  },
  {
    title: 'Community',
    heading: 'Your community',
    description: 'Your reports go to the MENRO office of the municipality you choose.',
    icon: MapPinned,
    fields: ['municipality_id', 'barangay_id'],
  },
  {
    title: 'Security',
    heading: 'Secure your account',
    description: 'Choose a password you do not use anywhere else.',
    icon: ShieldCheck,
    fields: ['password', 'password_confirmation'],
  },
]

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/** Municipalities are shown as cards up to this many, then as a dropdown. */
const PICKER_LIMIT = 6

const PASSWORD_RULES = [
  { label: '8+ characters', test: (value) => value.length >= 8 },
  { label: 'Mixed case', test: (value) => /[a-z]/.test(value) && /[A-Z]/.test(value) },
  { label: 'A number', test: (value) => /\d/.test(value) },
  { label: 'A symbol', test: (value) => /[^A-Za-z0-9]/.test(value) },
]

const STRENGTH = [
  { label: 'Too short', bar: 'bg-danger-solid', text: 'text-danger-700' },
  { label: 'Weak', bar: 'bg-coral-500', text: 'text-danger-600' },
  { label: 'Fair', bar: 'bg-sun-500', text: 'text-sun-800' },
  { label: 'Good', bar: 'bg-lagoon-500', text: 'text-lagoon-700' },
  { label: 'Strong', bar: 'bg-brand-500', text: 'text-brand-700' },
]

/** Quick checks before moving on; the API stays the final word. */
function checkStep(step, values) {
  const problems = {}

  if (step === 0) {
    if (!values.name.trim()) problems.name = 'Enter your full name.'
    if (!EMAIL.test(values.email.trim())) problems.email = 'Enter a valid email address.'
  }
  if (step === 1 && !values.municipality_id) problems.municipality_id = 'Choose the municipality you live in.'
  if (step === 2) {
    if (values.password.length < 8) problems.password = 'Use at least 8 characters.'
    else if (values.password !== values.password_confirmation) problems.password_confirmation = 'The passwords do not match.'
  }

  return problems
}

/** First message per field from an API validation error. */
function fieldErrors(error) {
  return Object.fromEntries(Object.keys(error?.errors ?? {}).map((field) => [field, error.field(field)]))
}

function without(object, key) {
  const next = { ...object }
  delete next[key]
  return next
}

function Stepper({ step, onSelect }) {
  return (
    <ol aria-label="Registration steps" className="grid grid-cols-3 gap-2">
      {STEPS.map((item, index) => {
        const done = index < step
        const current = index === step

        return (
          <li key={item.title}>
            <button
              type="button"
              onClick={() => onSelect(index)}
              disabled={index > step}
              aria-current={current ? 'step' : undefined}
              className="group w-full rounded-lg text-left disabled:cursor-default"
            >
              <span className="block h-1.5 overflow-hidden rounded-full bg-line">
                <span
                  className={clsx(
                    'block h-full rounded-full bg-gradient-to-r from-brand-400 to-lagoon-400 transition-[width] duration-500 ease-out',
                    done ? 'w-full' : current ? 'w-1/2' : 'w-0',
                  )}
                />
              </span>
              <span
                className={clsx(
                  'mt-2 flex items-center gap-1.5 text-xs font-semibold transition-colors',
                  done || current ? 'text-ink' : 'text-faint',
                  done && 'group-hover:text-brand-700',
                )}
              >
                <span
                  className={clsx(
                    'hidden size-5 shrink-0 items-center justify-center rounded-full transition-colors min-[400px]:inline-flex',
                    done ? 'bg-brand-500 text-white' : current ? 'bg-brand-100 text-brand-700' : 'bg-line text-faint',
                  )}
                >
                  {done ? <Check aria-hidden="true" className="size-3" strokeWidth={3} /> : <item.icon aria-hidden="true" className="size-3" />}
                </span>
                <span className="truncate">
                  <span className="sr-only">Step {index + 1}: </span>
                  {item.title}
                  {done && <span className="sr-only"> (done)</span>}
                </span>
              </span>
            </button>
          </li>
        )
      })}
    </ol>
  )
}

/** Municipality choice as cards while the list is short; a dropdown beyond that. */
function MunicipalityPicker({ query, value, onChange, error }) {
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

function PasswordStrength({ value }) {
  const passed = PASSWORD_RULES.map((rule) => rule.test(value))
  const level = value.length < 8 ? 0 : Math.min(4, passed.filter(Boolean).length + (value.length >= 12 ? 1 : 0))
  const strength = STRENGTH[level]

  return (
    <div className="space-y-2.5 rounded-xl bg-canvas-raised p-3 ring-1 ring-line">
      <div className="flex items-center gap-3">
        <div aria-hidden="true" className="grid flex-1 grid-cols-4 gap-1.5">
          {[1, 2, 3, 4].map((bar) => (
            <span key={bar} className={clsx('h-1.5 rounded-full transition-colors duration-300', value && bar <= Math.max(level, 1) ? strength.bar : 'bg-line')} />
          ))}
        </div>
        <p aria-live="polite" className={clsx('w-16 text-right text-xs font-semibold', value ? strength.text : 'text-faint')}>
          <span className="sr-only">Password strength: </span>
          {value ? strength.label : 'Strength'}
        </p>
      </div>
      <ul className="grid grid-cols-2 gap-x-3 gap-y-1">
        {PASSWORD_RULES.map((rule, index) => (
          <li key={rule.label} className={clsx('flex items-center gap-1.5 text-xs transition-colors', passed[index] ? 'text-brand-700' : 'text-muted')}>
            <span
              aria-hidden="true"
              className={clsx(
                'inline-flex size-4 shrink-0 items-center justify-center rounded-full transition-[background-color,color,transform] duration-300',
                passed[index] ? 'scale-100 bg-brand-500 text-white' : 'scale-90 bg-line text-transparent',
              )}
            >
              <Check className="size-3" strokeWidth={3} />
            </span>
            <span className="sr-only">{passed[index] ? 'Done: ' : 'Not yet: '}</span>
            {rule.label}
          </li>
        ))}
      </ul>
    </div>
  )
}

export function RegisterPage() {
  useDocumentTitle('Create an account')
  const { register } = useAuth()
  const navigate = useNavigate()
  const [values, setValues] = useState({
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    municipality_id: '',
    barangay_id: '',
  })
  const [step, setStep] = useState(0)
  const [direction, setDirection] = useState('forward')
  const [problems, setProblems] = useState({})
  const [failure, setFailure] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const [shaking, setShaking] = useState(false)
  const stepRefs = useRef([])

  const municipalities = useQuery(municipalitiesQuery())
  const barangays = useQuery(barangaysQuery(values.municipality_id))
  const municipality = municipalities.data?.find((item) => String(item.id) === String(values.municipality_id))

  const last = step === STEPS.length - 1
  const passwordsMatch = values.password_confirmation !== '' && values.password_confirmation === values.password

  function update(field, value, extra) {
    setValues((current) => ({ ...current, [field]: value, ...extra }))
    setProblems((current) => (current[field] ? without(current, field) : current))
  }

  const set = (field) => (event) => update(field, event.target.value)
  const chooseMunicipality = (event) => update('municipality_id', event.target.value, { barangay_id: '' })

  /** Focus the first field needing attention in a step, or its first field. */
  function focusStep(index) {
    const fieldset = stepRefs.current[index]
    const target = fieldset?.querySelector('[aria-invalid="true"]') ?? fieldset?.querySelector('input, select')
    target?.focus()
  }

  function goTo(index) {
    flushSync(() => {
      setDirection(index < step ? 'back' : 'forward')
      setStep(index)
    })
    focusStep(index)
  }

  async function handleSubmit(event) {
    event.preventDefault()
    setFailure(null)

    const found = checkStep(step, values)
    if (Object.keys(found).length) {
      flushSync(() => {
        setProblems((current) => ({ ...current, ...found }))
        setShaking(true)
      })
      focusStep(step)
      return
    }

    if (!last) {
      goTo(step + 1)
      return
    }

    setSubmitting(true)
    try {
      await register({
        ...values,
        municipality_id: values.municipality_id ? Number(values.municipality_id) : null,
        barangay_id: values.barangay_id ? Number(values.barangay_id) : null,
        phone: values.phone || null,
      })
      navigate('/app', { replace: true })
    } catch (caught) {
      const fields = fieldErrors(caught)
      const target = STEPS.findIndex((item) => item.fields.some((field) => fields[field]))

      flushSync(() => {
        setProblems(fields)
        setFailure(target < 0 ? caught : null)
        setShaking(true)
        if (target >= 0) {
          setDirection(target < step ? 'back' : 'forward')
          setStep(target)
        }
      })
      if (target >= 0) focusStep(target)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div>
      <p className="eyebrow">Community account</p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">Create your account</h1>

      <div className="mt-4">
        <Stepper step={step} onSelect={(index) => index < step && goTo(index)} />
      </div>

      <form
        onSubmit={handleSubmit}
        onAnimationEnd={(event) => event.target === event.currentTarget && setShaking(false)}
        className={clsx('mt-5', shaking && 'animate-shake')}
        noValidate
      >
        {failure && (
          <Notice tone="danger" className="mb-4">
            {failure.message}
          </Notice>
        )}

        {STEPS.map((item, index) => (
          <fieldset
            key={item.title}
            ref={(node) => {
              stepRefs.current[index] = node
            }}
            hidden={index !== step}
            className={clsx('min-w-0', index === step && (direction === 'back' ? 'animate-step-back' : 'animate-step-forward'))}
          >
            <legend className="flex items-center gap-2 font-display text-base font-bold text-ink">
              <span className="inline-flex size-6 items-center justify-center rounded-md bg-gradient-to-br from-brand-50 to-lagoon-100 text-brand-700">
                <item.icon aria-hidden="true" className="size-3.5" />
              </span>
              {item.heading}
            </legend>
            <p className="mt-0.5 text-xs text-muted">{item.description}</p>

            <div className="mt-4 space-y-3.5">
              {index === 0 && (
                <>
                  <TextField
                    label="Full name"
                    name="name"
                    icon={UserRound}
                    placeholder="Juan dela Cruz"
                    autoComplete="name"
                    required
                    value={values.name}
                    onChange={set('name')}
                    error={problems.name}
                  />
                  <TextField
                    label="Email"
                    type="email"
                    name="email"
                    icon={Mail}
                    placeholder="you@example.com"
                    autoComplete="email"
                    inputMode="email"
                    required
                    value={values.email}
                    onChange={set('email')}
                    error={problems.email}
                  />
                  <TextField
                    label="Mobile number"
                    type="tel"
                    name="phone"
                    icon={Phone}
                    placeholder="0917 123 4567"
                    autoComplete="tel"
                    inputMode="tel"
                    hint="Optional. Only MENRO administrators can see it."
                    value={values.phone}
                    onChange={set('phone')}
                    error={problems.phone}
                  />
                </>
              )}

              {index === 1 && (
                <>
                  <MunicipalityPicker query={municipalities} value={values.municipality_id} onChange={chooseMunicipality} error={problems.municipality_id} />
                  <SelectField
                    label="Barangay"
                    icon={MapPin}
                    hint={
                      barangays.isError ? (
                        <span className="text-danger-700">
                          Barangays could not be loaded. You can continue without one or{' '}
                          <button type="button" onClick={() => barangays.refetch()} className="font-semibold underline underline-offset-2">
                            try again
                          </button>
                          .
                        </span>
                      ) : values.municipality_id ? (
                        'Optional. Helps MENRO spot recurring concerns.'
                      ) : undefined
                    }
                    placeholder={values.municipality_id ? (barangays.isLoading ? 'Loading…' : barangays.isError ? 'Barangays unavailable' : 'Select barangay') : 'Choose a municipality first'}
                    disabled={!values.municipality_id}
                    options={(barangays.data ?? []).map((barangay) => ({ value: barangay.id, label: barangay.name }))}
                    value={values.barangay_id}
                    onChange={set('barangay_id')}
                    error={problems.barangay_id}
                  />
                  {municipality && (
                    <div key={municipality.id} className="flex animate-pop-in items-center gap-3 rounded-xl bg-gradient-to-r from-brand-50 to-lagoon-50 p-3 text-sm ring-1 ring-brand-100">
                      <span aria-hidden="true" className="flex shrink-0 items-center gap-1 text-brand-600">
                        <MapPin className="size-4" />
                        <span className="w-5 border-t-2 border-dashed border-brand-300" />
                        <Send className="size-4" />
                      </span>
                      <p className="text-ink-soft">
                        Your reports go to <strong className="font-semibold text-ink">{municipality.office?.name ?? `MENRO ${municipality.name}`}</strong> for
                        verification.
                      </p>
                    </div>
                  )}
                </>
              )}

              {index === 2 && (
                <>
                  <div className="space-y-2">
                    <PasswordField
                      label="Password"
                      name="password"
                      autoComplete="new-password"
                      required
                      value={values.password}
                      onChange={set('password')}
                      error={problems.password}
                    />
                    <PasswordStrength value={values.password} />
                  </div>
                  <PasswordField
                    label="Confirm password"
                    name="password_confirmation"
                    autoComplete="new-password"
                    required
                    value={values.password_confirmation}
                    onChange={set('password_confirmation')}
                    error={problems.password_confirmation}
                    hint={
                      values.password_confirmation &&
                      (passwordsMatch ? (
                        <span className="inline-flex items-center gap-1 font-semibold text-brand-700">
                          <CircleCheck aria-hidden="true" className="size-3.5" />
                          Passwords match
                        </span>
                      ) : (
                        'The passwords do not match yet.'
                      ))
                    }
                  />
                  <p className="flex gap-2.5 rounded-xl bg-water-50 p-3 text-xs leading-5 text-water-700 ring-1 ring-water-100">
                    <EyeOff aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
                    Your name and contact details are visible only to authorized MENRO personnel. Public maps never show who reported a concern.
                  </p>
                </>
              )}
            </div>
          </fieldset>
        ))}

        <div className="mt-5 flex gap-3">
          {step > 0 && (
            <Button variant="secondary" size="lg" icon={ArrowLeft} onClick={() => goTo(step - 1)} disabled={submitting}>
              Back
            </Button>
          )}
          <Button type="submit" size="lg" className="shine flex-1" loading={submitting} iconRight={last ? Check : ArrowRight}>
            {last ? 'Create account' : 'Continue'}
          </Button>
        </div>
      </form>
    </div>
  )
}
