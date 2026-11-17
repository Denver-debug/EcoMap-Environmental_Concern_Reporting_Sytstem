import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { KeyRound, Link2, LogOut, Mail, MonitorSmartphone, RefreshCw, Send, ShieldCheck, ShieldOff, Smartphone, Unlink } from 'lucide-react'
import { useState } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Notice, SkeletonList } from '../../components/ui/feedback'
import { ConfirmDialog } from '../../components/ui/Modal'
import { TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { api, ensureConfirmed } from '../../lib/api'
import { accountReturnMessage } from '../../lib/authMessages'
import { continueWithGoogle, GoogleSignInError } from '../../lib/googleSignIn'
import { deviceLabel, isMobileAgent } from '../../lib/devices'
import { formatRelative } from '../../lib/format'
import { GoogleMark } from './GoogleButton'
import { RecoveryCodes, TwoFactorSetup } from './TwoFactorSetup'

/**
 * Move the account to another address. The new address gets a link; until
 * it is opened, the account keeps signing in with the current one.
 */
export function EmailChangeForm() {
  const { user, setUser } = useAuth()
  const toast = useToast()
  const [email, setEmail] = useState('')

  const request = useMutation({
    mutationFn: () => api.post('/profile/email', { email: email.trim().toLowerCase() }),
    onSuccess: (response) => {
      setUser(response.data)
      setEmail('')
      toast.success(response.message)
    },
  })

  const cancel = useMutation({
    mutationFn: () => api.delete('/profile/email'),
    onSuccess: () => {
      setUser({ ...user, pending_email: null })
      toast.info('Email change cancelled. The link we sent no longer works.')
    },
  })

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault()
        request.mutate()
      }}
    >
      <p className="text-sm">
        You sign in with <strong className="font-semibold break-all">{user?.email}</strong>.
      </p>
      {user?.pending_email && (
        <Notice tone="info" title="Waiting for confirmation">
          We sent a link to <strong className="font-semibold break-all">{user.pending_email}</strong>. Your address changes once you open it.{' '}
          <button type="button" className="font-semibold text-brand-700 underline underline-offset-2" onClick={() => cancel.mutate()} disabled={cancel.isPending}>
            Cancel the change
          </button>
        </Notice>
      )}
      <TextField
        label="New email address"
        type="email"
        name="new_email"
        icon={Mail}
        autoComplete="email"
        inputMode="email"
        required
        value={email}
        onChange={(event) => setEmail(event.target.value)}
        error={request.error?.field?.('email')}
      />
      {request.error && !request.error.field?.('email') && <Notice tone="danger">{request.error.message}</Notice>}
      <div className="flex justify-end border-t border-line pt-4">
        <Button type="submit" variant="secondary" icon={Send} loading={request.isPending} disabled={!email.trim()}>
          Send confirmation link
        </Button>
      </div>
    </form>
  )
}

/** Authenticator app codes at sign-in, with recovery codes. */
export function TwoFactorSettings() {
  const { user, refreshUser } = useAuth()
  const toast = useToast()
  const queryClient = useQueryClient()
  const [settingUp, setSettingUp] = useState(false)
  const [newCodes, setNewCodes] = useState(null)
  const [confirmOff, setConfirmOff] = useState(false)
  const enabled = Boolean(user?.two_factor_enabled)

  const status = useQuery({
    queryKey: ['two-factor'],
    queryFn: () => api.get('/profile/two-factor').then((response) => response.data),
    enabled,
  })

  const regenerate = useMutation({
    mutationFn: () => api.post('/profile/two-factor/recovery-codes'),
    onSuccess: (response) => {
      setNewCodes(response.data.recovery_codes)
      queryClient.invalidateQueries({ queryKey: ['two-factor'] })
    },
  })

  const turnOff = useMutation({
    mutationFn: () => api.delete('/profile/two-factor'),
    onSuccess: () => {
      setConfirmOff(false)
      refreshUser()
      toast.success('Two-factor authentication is off.')
    },
  })

  if (settingUp) {
    return (
      <TwoFactorSetup
        onCancel={() => setSettingUp(false)}
        onDone={() => {
          setSettingUp(false)
          queryClient.invalidateQueries({ queryKey: ['two-factor'] })
          toast.success('Two-factor authentication is on.')
        }}
      />
    )
  }

  if (newCodes) {
    return <RecoveryCodes codes={newCodes} onDone={() => setNewCodes(null)} doneLabel="Done" />
  }

  if (!enabled) {
    return (
      <div className="space-y-4">
        {user?.two_factor_required && <Notice tone="attention">Staff accounts must use two-factor authentication.</Notice>}
        <p className="text-sm text-muted">After your password (or Google), signing in also asks for a 6-digit code from an app on your phone, so a stolen password alone cannot open your account.</p>
        <div className="flex justify-end border-t border-line pt-4">
          <Button icon={ShieldCheck} onClick={() => setSettingUp(true)}>
            Set up two-factor
          </Button>
        </div>
      </div>
    )
  }

  const remaining = status.data?.recovery_codes_remaining

  return (
    <div className="space-y-4">
      <p className="flex flex-wrap items-center gap-2 text-sm">
        <Badge tone="success" dot>
          On
        </Badge>
        Signing in asks for a code from your authenticator app.
      </p>
      {remaining !== undefined && (
        <p className={remaining <= 2 ? 'text-sm font-semibold text-attention-700' : 'text-sm text-muted'}>
          {remaining === 1 ? '1 recovery code left.' : `${remaining} recovery codes left.`} {remaining <= 2 && 'Create new ones so you do not get locked out.'}
        </p>
      )}
      {(regenerate.error || turnOff.error) && <Notice tone="danger">{(regenerate.error ?? turnOff.error).message}</Notice>}
      <div className="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
        {!user?.two_factor_required && (
          <Button variant="danger-outline" icon={ShieldOff} onClick={() => setConfirmOff(true)}>
            Turn off
          </Button>
        )}
        <Button variant="secondary" icon={RefreshCw} loading={regenerate.isPending} onClick={() => regenerate.mutate()}>
          New recovery codes
        </Button>
      </div>
      <ConfirmDialog
        open={confirmOff}
        onClose={() => setConfirmOff(false)}
        onConfirm={() => turnOff.mutate()}
        loading={turnOff.isPending}
        tone="danger"
        title="Turn off two-factor?"
        message="Signing in will need only your password (or Google) again. Your recovery codes stop working."
        confirmLabel="Turn off"
      />
    </div>
  )
}

/** Google sign-in for this account: link it, or remove it. */
export function LinkedAccounts() {
  const { user, setUser } = useAuth()
  const { auth } = useSettings()
  const toast = useToast()
  const [confirmRemove, setConfirmRemove] = useState(false)
  const [linking, setLinking] = useState(false)

  const remove = useMutation({
    mutationFn: () => api.delete('/profile/google'),
    onSuccess: (response) => {
      setUser(response.data)
      setConfirmRemove(false)
      toast.success('Google sign-in removed.')
    },
  })

  // Confirm first (linking adds a way in), then Google's popup.
  async function link() {
    setLinking(true)
    try {
      await ensureConfirmed()
      const left = await continueWithGoogle(auth?.firebase, { intent: 'link', redirect: window.location.pathname })
      if (!left) setLinking(false)
    } catch (caught) {
      setLinking(false)
      if (caught instanceof GoogleSignInError) toast.error(accountReturnMessage(caught.code))
      else if (caught?.status !== 423) toast.error(caught.message)
    }
  }

  if (!auth?.google && !user?.google_linked) {
    return <p className="text-sm text-muted">Google sign-in is not available on this server.</p>
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="flex items-center gap-3 text-sm">
          <GoogleMark className="size-6 shrink-0" />
          <span>
            <span className="block font-semibold">Google</span>
            <span className="text-muted">{user?.google_linked ? 'Linked: you can sign in with Google.' : 'Not linked.'}</span>
          </span>
        </p>
        {user?.google_linked ? (
          <Button variant="secondary" icon={Unlink} onClick={() => setConfirmRemove(true)} disabled={!user?.has_password}>
            Remove
          </Button>
        ) : (
          <Button variant="secondary" icon={Link2} loading={linking} onClick={link}>
            Link Google
          </Button>
        )}
      </div>
      {user?.google_linked && !user?.has_password && <p className="text-xs text-muted">Set a password first, so you can still sign in without Google.</p>}
      {remove.error && <Notice tone="danger">{remove.error.field?.('google') ?? remove.error.message}</Notice>}
      <ConfirmDialog
        open={confirmRemove}
        onClose={() => setConfirmRemove(false)}
        onConfirm={() => remove.mutate()}
        loading={remove.isPending}
        title="Remove Google sign-in?"
        message="You will sign in with your email address and password only. You can link Google again later."
        confirmLabel="Remove"
      />
    </div>
  )
}

/** Devices signed in to the account, with sign-out for each. */
export function SignedInDevices() {
  const toast = useToast()
  const queryClient = useQueryClient()
  const sessions = useQuery({ queryKey: ['sessions'], queryFn: () => api.get('/profile/sessions') })

  const signOut = useMutation({
    mutationFn: (id) => (id ? api.delete(`/profile/sessions/${id}`) : api.delete('/profile/sessions')),
    onSuccess: (_, id) => {
      queryClient.invalidateQueries({ queryKey: ['sessions'] })
      toast.success(id ? 'That device is signed out.' : 'Every other device is signed out.')
    },
  })

  if (sessions.isLoading) return <SkeletonList rows={2} />
  if (sessions.error) return <Notice tone="danger">{sessions.error.message}</Notice>
  if (sessions.data?.meta?.manageable === false) {
    return <p className="text-sm text-muted">This server does not keep a list of signed-in devices. Changing your password signs out every other device.</p>
  }

  const devices = sessions.data?.data ?? []
  const others = devices.filter((device) => !device.current)

  return (
    <div className="space-y-4">
      <ul className="divide-y divide-line">
        {devices.map((device) => {
          const Icon = isMobileAgent(device.user_agent) ? Smartphone : MonitorSmartphone
          return (
            <li key={device.id} className="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
              <div className="flex min-w-0 items-center gap-3">
                <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-canvas-raised text-ink-soft ring-1 ring-line">
                  <Icon aria-hidden="true" className="size-4" />
                </span>
                <div className="min-w-0 text-sm">
                  <p className="flex flex-wrap items-center gap-2 font-semibold">
                    {deviceLabel(device.user_agent)}
                    {device.current && <Badge tone="brand">This device</Badge>}
                  </p>
                  <p className="text-muted">
                    {device.ip_address ?? 'Unknown address'} · {device.current ? 'Active now' : `Active ${formatRelative(device.last_active_at)}`}
                  </p>
                </div>
              </div>
              {!device.current && (
                <Button variant="ghost" size="sm" icon={LogOut} loading={signOut.isPending && signOut.variables === device.id} onClick={() => signOut.mutate(device.id)}>
                  Sign out
                </Button>
              )}
            </li>
          )
        })}
      </ul>
      {signOut.error && <Notice tone="danger">{signOut.error.message}</Notice>}
      {others.length > 0 && (
        <div className="flex justify-end border-t border-line pt-4">
          <Button variant="secondary" icon={KeyRound} loading={signOut.isPending && !signOut.variables} onClick={() => signOut.mutate(null)}>
            Sign out all other devices
          </Button>
        </div>
      )}
      <p className="text-xs text-muted">Devices that chose &ldquo;Keep me signed in&rdquo; need to sign in again after you sign out any device.</p>
    </div>
  )
}
