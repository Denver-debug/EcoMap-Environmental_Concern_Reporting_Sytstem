import { useMutation, useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { HardHat, Landmark, Mail, MapPin, Phone, Settings, ShieldCheck, UserRound, Users } from 'lucide-react'
import { useState } from 'react'
import { Button } from '../../components/ui/Button'
import { PasswordField, SelectField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { barangaysQuery, municipalitiesQuery } from '../../lib/queries'
import { ROLE_LABELS, roleScope } from '../../lib/status'
import { PasswordStrength } from './PasswordStrength'

const ROLE_DETAILS = {
  system_admin: { icon: Settings, tone: 'bg-coral-100 text-coral-600', summary: 'Manages municipalities, offices, accounts, and platform rules.' },
  district_admin: { icon: Landmark, tone: 'bg-sun-100 text-sun-800', summary: 'Views the district overview and analytics for its municipalities.' },
  menro_admin: { icon: ShieldCheck, tone: 'bg-lagoon-100 text-lagoon-700', summary: 'Verifies and assigns reports, and manages the office, staff, and challenges.' },
  menro_staff: { icon: HardHat, tone: 'bg-water-100 text-water-700', summary: 'Responds to assigned reports and documents their resolution.' },
  community: { icon: Users, tone: 'bg-brand-100 text-brand-700', summary: 'Reports concerns, joins missions, and earns EcoPoints.' },
}

/** Profile fields as a bare form; the page decides how to frame it. */
export function ProfileForm({ showResidence = true }) {
  const { user, setUser } = useAuth()
  const toast = useToast()
  // The email address changes through EmailChangeForm, which confirms the new one first.
  const [values, setValues] = useState({
    name: user?.name ?? '',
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
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault()
        save.mutate()
      }}
    >
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <TextField label="Full name" icon={UserRound} required autoComplete="name" value={values.name} onChange={set('name')} error={fieldError('name')} className="sm:col-span-2" />
        <TextField
          label="Email"
          type="email"
          icon={Mail}
          value={user?.email ?? ''}
          readOnly
          hint="Change it under Email address below; the new address confirms it first."
          inputClassName="text-muted"
        />
        <TextField label="Mobile number" type="tel" icon={Phone} autoComplete="tel" placeholder="0917 123 4567" value={values.phone} onChange={set('phone')} error={fieldError('phone')} />
        {showResidence && (
          <>
            <SelectField
              label="Municipality"
              icon={Landmark}
              placeholder="Select municipality"
              options={(municipalities.data ?? []).map((item) => ({ value: item.id, label: item.name }))}
              value={values.municipality_id}
              onChange={(event) => setValues((current) => ({ ...current, municipality_id: event.target.value, barangay_id: '' }))}
              error={fieldError('municipality_id')}
            />
            <SelectField
              label="Barangay"
              icon={MapPin}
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
      <div className="flex justify-end border-t border-line pt-4">
        <Button type="submit" loading={save.isPending}>
          Save profile
        </Button>
      </div>
    </form>
  )
}

/**
 * Password change as a bare form; the page decides how to frame it. An
 * account that so far signs in only with Google sets a first password,
 * with no current one to confirm.
 */
export function PasswordForm() {
  const toast = useToast()
  const { user, refreshUser } = useAuth()
  const firstPassword = user?.has_password === false
  const [values, setValues] = useState({ current_password: '', password: '', password_confirmation: '' })

  const save = useMutation({
    mutationFn: () => api.put('/profile/password', firstPassword ? { ...values, current_password: undefined } : values),
    onSuccess: () => {
      setValues({ current_password: '', password: '', password_confirmation: '' })
      toast.success(firstPassword ? 'Password set. You can now also sign in with your email.' : 'Password changed.')
      if (firstPassword) refreshUser()
    },
  })

  const fieldError = (name) => save.error?.field?.(name)
  const set = (field) => (event) => setValues((current) => ({ ...current, [field]: event.target.value }))

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault()
        save.mutate()
      }}
    >
      {firstPassword && <p className="text-sm text-muted">You sign in with Google. Set a password to also sign in with your email address.</p>}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        {!firstPassword && (
          <PasswordField
            label="Current password"
            autoComplete="current-password"
            required
            value={values.current_password}
            onChange={set('current_password')}
            error={fieldError('current_password')}
            className="sm:col-span-2"
          />
        )}
        <PasswordField label="New password" autoComplete="new-password" required value={values.password} onChange={set('password')} error={fieldError('password')} />
        <PasswordField label="Confirm new password" autoComplete="new-password" required value={values.password_confirmation} onChange={set('password_confirmation')} />
        {values.password && (
          <div className="sm:col-span-2">
            <PasswordStrength value={values.password} />
          </div>
        )}
      </div>
      <div className="flex justify-end border-t border-line pt-4">
        <Button type="submit" variant="secondary" loading={save.isPending}>
          {firstPassword ? 'Set password' : 'Change password'}
        </Button>
      </div>
    </form>
  )
}

/** The signed-in user's role assignments, one row each. */
export function RoleSummary() {
  const { user } = useAuth()

  return (
    <ul className="divide-y divide-line">
      {(user?.roles ?? []).map((role, index) => {
        const details = ROLE_DETAILS[role.slug] ?? ROLE_DETAILS.community

        return (
          <li key={`${role.slug}-${index}`} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
            <span className={clsx('inline-flex size-10 shrink-0 items-center justify-center rounded-xl', details.tone)}>
              <details.icon aria-hidden="true" className="size-5" />
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <p className="font-semibold text-ink">{ROLE_LABELS[role.slug] ?? role.label}</p>
                <span className="rounded-full bg-canvas px-2.5 py-0.5 text-xs font-semibold text-ink-soft ring-1 ring-line ring-inset">{roleScope(role)}</span>
              </div>
              <p className="mt-0.5 text-sm text-muted">{details.summary}</p>
            </div>
          </li>
        )
      })}
    </ul>
  )
}
