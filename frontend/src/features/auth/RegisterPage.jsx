import { useQuery } from '@tanstack/react-query'
import { ArrowRight } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { SelectField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'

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
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const municipalities = useQuery({
    queryKey: ['municipalities'],
    queryFn: () => api.get('/municipalities').then((response) => response.data),
  })

  const barangays = useQuery({
    queryKey: ['barangays', values.municipality_id],
    queryFn: () => api.get(`/municipalities/${values.municipality_id}/barangays`).then((response) => response.data),
    enabled: Boolean(values.municipality_id),
  })

  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }))

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      await register({
        ...values,
        municipality_id: values.municipality_id ? Number(values.municipality_id) : null,
        barangay_id: values.barangay_id ? Number(values.barangay_id) : null,
        phone: values.phone || null,
      })
      navigate('/app', { replace: true })
    } catch (caught) {
      setError(caught)
    } finally {
      setSubmitting(false)
    }
  }

  const fieldError = (name) => error?.field?.(name)

  return (
    <div>
      <h1 className="text-2xl font-semibold tracking-tight">Create a community account</h1>
      <p className="mt-1 text-sm text-muted">Report environmental concerns to your MENRO office and track the response.</p>

      <form onSubmit={handleSubmit} className="mt-6 space-y-4" noValidate>
        {error && Object.keys(error.errors ?? {}).length === 0 && <Notice tone="danger">{error.message}</Notice>}
        <TextField label="Full name" name="name" autoComplete="name" required value={values.name} onChange={set('name')} error={fieldError('name')} />
        <TextField
          label="Email"
          type="email"
          name="email"
          autoComplete="email"
          inputMode="email"
          required
          value={values.email}
          onChange={set('email')}
          error={fieldError('email')}
        />
        <TextField
          label="Mobile number"
          type="tel"
          name="phone"
          autoComplete="tel"
          inputMode="tel"
          hint="Optional. Only MENRO administrators can see it."
          value={values.phone}
          onChange={set('phone')}
          error={fieldError('phone')}
        />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <SelectField
            label="Municipality"
            required
            placeholder={municipalities.isLoading ? 'Loading…' : 'Select municipality'}
            options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
            value={values.municipality_id}
            onChange={(event) => setValues((current) => ({ ...current, municipality_id: event.target.value, barangay_id: '' }))}
            error={fieldError('municipality_id')}
          />
          <SelectField
            label="Barangay"
            placeholder={values.municipality_id ? 'Select barangay' : 'Choose a municipality first'}
            disabled={!values.municipality_id}
            options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
            value={values.barangay_id}
            onChange={set('barangay_id')}
            error={fieldError('barangay_id')}
          />
        </div>
        <TextField
          label="Password"
          type="password"
          name="password"
          autoComplete="new-password"
          required
          hint="At least 8 characters."
          value={values.password}
          onChange={set('password')}
          error={fieldError('password')}
        />
        <TextField
          label="Confirm password"
          type="password"
          name="password_confirmation"
          autoComplete="new-password"
          required
          value={values.password_confirmation}
          onChange={set('password_confirmation')}
        />
        <p className="text-xs leading-5 text-muted">
          Your name and contact details are visible only to authorized MENRO personnel. Public maps never show who reported a concern.
        </p>
        <Button type="submit" size="lg" className="w-full" loading={submitting} iconRight={ArrowRight}>
          Create account
        </Button>
      </form>

      <p className="mt-6 text-center text-sm text-muted">
        Already registered?{' '}
        <Link to="/login" className="font-semibold text-brand-700 hover:text-brand-800">
          Sign in
        </Link>
      </p>
    </div>
  )
}
