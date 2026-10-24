import { useMutation, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { SelectField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { barangaysQuery, municipalitiesQuery } from '../../lib/queries'
import { ROLE_LABELS } from '../../lib/status'

export function ProfileForm({ showResidence = true }) {
  const { user, setUser } = useAuth()
  const toast = useToast()
  const [values, setValues] = useState({
    name: user?.name ?? '',
    email: user?.email ?? '',
    phone: user?.phone ?? '',
    municipality_id: user?.municipality?.id ?? '',
    barangay_id: user?.barangay?.id ?? '',
  })

  const municipalities = useQuery({ ...municipalitiesQuery(), enabled: showResidence })
  const barangays = useQuery({ ...barangaysQuery(values.municipality_id), enabled: showResidence && Boolean(values.municipality_id) })

  const save = useMutation({
    mutationFn: () =>
      api.patch('/profile', {
        ...values,
        phone: values.phone || null,
        municipality_id: values.municipality_id ? Number(values.municipality_id) : null,
        barangay_id: values.barangay_id ? Number(values.barangay_id) : null,
      }),
    onSuccess: (response) => {
      setUser(response.data)
      toast.success('Profile updated.')
    },
  })

  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }))

  return (
    <Card title="Profile" description="How MENRO personnel see you. Public leaderboards show only your first name and last initial.">
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <TextField label="Full name" required autoComplete="name" value={values.name} onChange={set('name')} error={fieldError('name')} />
          <TextField label="Email" type="email" required autoComplete="email" value={values.email} onChange={set('email')} error={fieldError('email')} />
          <TextField label="Mobile number" type="tel" autoComplete="tel" value={values.phone} onChange={set('phone')} error={fieldError('phone')} />
          {showResidence && (
            <>
              <SelectField
                label="Municipality"
                placeholder="Select municipality"
                options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                value={values.municipality_id}
                onChange={(event) => setValues((current) => ({ ...current, municipality_id: event.target.value, barangay_id: '' }))}
                error={fieldError('municipality_id')}
              />
              <SelectField
                label="Barangay"
                placeholder="Select barangay"
                disabled={!values.municipality_id}
                options={(barangays.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
                value={values.barangay_id}
                onChange={set('barangay_id')}
                error={fieldError('barangay_id')}
              />
            </>
          )}
        </div>
        <div className="flex justify-end">
          <Button type="submit" loading={save.isPending}>
            Save profile
          </Button>
        </div>
      </form>
    </Card>
  )
}

export function PasswordForm() {
  const toast = useToast()
  const [values, setValues] = useState({ current_password: '', password: '', password_confirmation: '' })

  const save = useMutation({
    mutationFn: () => api.put('/profile/password', values),
    onSuccess: () => {
      setValues({ current_password: '', password: '', password_confirmation: '' })
      toast.success('Password changed.')
    },
  })

  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }))

  return (
    <Card title="Password">
      <form
        className="space-y-4"
        onSubmit={(event) => {
          event.preventDefault()
          save.mutate()
        }}
      >
        <TextField label="Current password" type="password" autoComplete="current-password" required value={values.current_password} onChange={set('current_password')} error={fieldError('current_password')} />
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <TextField label="New password" type="password" autoComplete="new-password" required value={values.password} onChange={set('password')} error={fieldError('password')} />
          <TextField label="Confirm new password" type="password" autoComplete="new-password" required value={values.password_confirmation} onChange={set('password_confirmation')} />
        </div>
        <div className="flex justify-end">
          <Button type="submit" variant="secondary" loading={save.isPending}>
            Change password
          </Button>
        </div>
      </form>
    </Card>
  )
}

export function RoleSummary() {
  const { user } = useAuth()

  return (
    <Card title="Access" description="Roles are assigned by administrators. Every request is checked on the server.">
      <ul className="space-y-2">
        {(user?.roles ?? []).map((role, index) => (
          <li key={`${role.slug}-${index}`} className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-canvas-raised px-3 py-2 text-sm">
            <span className="font-semibold text-ink">{ROLE_LABELS[role.slug] ?? role.label}</span>
            <span className="text-muted">{role.office?.name ?? (role.slug === 'system_admin' ? 'All municipalities' : role.slug === 'district_admin' ? 'District scope' : 'Personal')}</span>
          </li>
        ))}
      </ul>
    </Card>
  )
}
