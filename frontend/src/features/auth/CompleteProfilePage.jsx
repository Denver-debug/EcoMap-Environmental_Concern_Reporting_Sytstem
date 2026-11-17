import { useQuery } from '@tanstack/react-query'
import { ArrowRight, Phone, Sprout } from 'lucide-react'
import { useState } from 'react'
import { Navigate, useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { barangaysQuery, municipalitiesQuery } from '../../lib/queries'
import { homePath, isLocalPath } from '../../lib/routes'
import { BarangaySelect, MunicipalityPicker } from './CommunityFields'

/**
 * After signing up with Google: choose the municipality whose MENRO office
 * receives the resident's reports. Required once before using the app.
 */
export function CompleteProfilePage() {
  useDocumentTitle('Finish setting up')
  const { user, setUser } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [values, setValues] = useState({ municipality_id: '', barangay_id: '', phone: '' })
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  const municipalities = useQuery(municipalitiesQuery())
  const barangays = useQuery(barangaysQuery(values.municipality_id))

  if (user?.profile_complete !== false) return <Navigate to={homePath(user)} replace />

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      const response = await api.put('/profile/community', {
        municipality_id: values.municipality_id ? Number(values.municipality_id) : null,
        barangay_id: values.barangay_id ? Number(values.barangay_id) : null,
        phone: values.phone || null,
      })
      setUser(response.data)
      const redirect = searchParams.get('redirect')
      navigate(isLocalPath(redirect) ? redirect : homePath(response.data), { replace: true })
    } catch (caught) {
      setError(caught)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div>
      <p className="eyebrow inline-flex items-center gap-1.5">
        <Sprout aria-hidden="true" className="size-4 text-brand-600" />
        Welcome, {user.name.split(' ')[0]}
      </p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">Choose your community</h1>
      <p className="mt-1 text-sm text-muted">Your reports go to the MENRO office of the municipality you choose. You can change it later in your profile.</p>

      <form onSubmit={handleSubmit} className="mt-5 space-y-3.5" noValidate>
        {error && !error.field?.('municipality_id') && !error.field?.('barangay_id') && !error.field?.('phone') && <Notice tone="danger">{error.message}</Notice>}
        <MunicipalityPicker
          query={municipalities}
          value={values.municipality_id}
          onChange={(event) => setValues({ ...values, municipality_id: event.target.value, barangay_id: '' })}
          error={error?.field?.('municipality_id')}
        />
        <BarangaySelect
          query={barangays}
          municipalityId={values.municipality_id}
          value={values.barangay_id}
          onChange={(event) => setValues({ ...values, barangay_id: event.target.value })}
          error={error?.field?.('barangay_id')}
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
          onChange={(event) => setValues({ ...values, phone: event.target.value })}
          error={error?.field?.('phone')}
        />
        <Button type="submit" size="lg" className="shine w-full" loading={submitting} iconRight={ArrowRight} disabled={!values.municipality_id}>
          Continue
        </Button>
      </form>
    </div>
  )
}
