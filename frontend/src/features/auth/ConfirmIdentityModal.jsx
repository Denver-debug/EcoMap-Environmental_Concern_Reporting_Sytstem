import { KeyRound, ShieldCheck } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { Modal } from '../../components/ui/Modal'
import { PasswordField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { accountReturnMessage } from '../../lib/authMessages'
import { continueWithGoogle, GoogleSignInError } from '../../lib/googleSignIn'
import { GoogleMark } from './GoogleButton'

/**
 * "Confirm your identity" before a sensitive action: the password, an
 * authenticator code when two-factor is on, or Google for accounts that
 * have no password. Confirming lasts 15 minutes.
 */
export function ConfirmIdentityModal({ onConfirmed, onCancel }) {
  const { user } = useAuth()
  const { auth } = useSettings()
  const formId = useId()
  const inputRef = useRef(null)
  const hasPassword = user?.has_password !== false
  const [mode, setMode] = useState(hasPassword ? 'password' : 'google')
  const [value, setValue] = useState('')
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  // The dialog opens after this mounts and would focus its close button.
  useEffect(() => {
    const frame = requestAnimationFrame(() => inputRef.current?.focus())
    return () => cancelAnimationFrame(frame)
  }, [mode])

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      await api.post('/auth/confirmation', mode === 'code' ? { code: value } : { password: value })
      onConfirmed()
    } catch (caught) {
      setError(caught)
      setSubmitting(false)
    }
  }

  function switchTo(next) {
    setMode(next)
    setValue('')
    setError(null)
  }

  // Google's popup, then the browser reloads this page with ?confirmed=1.
  async function confirmWithGoogle() {
    setSubmitting(true)
    setError(null)
    try {
      const left = await continueWithGoogle(auth?.firebase, { intent: 'confirm', redirect: window.location.pathname + window.location.search })
      if (!left) setSubmitting(false)
    } catch (caught) {
      setError(caught instanceof GoogleSignInError ? { message: accountReturnMessage(caught.code) } : caught)
      setSubmitting(false)
    }
  }

  const fieldError = error?.field?.(mode === 'code' ? 'code' : 'password')

  return (
    <Modal
      open
      onClose={onCancel}
      size="sm"
      title="Confirm your identity"
      description={
        mode === 'google'
          ? 'Sign in with Google again to continue. You will not be asked again for 15 minutes.'
          : 'This change protects your account. You will not be asked again for 15 minutes.'
      }
      footer={
        <>
          <Button variant="ghost" onClick={onCancel} disabled={submitting}>
            Cancel
          </Button>
          {mode === 'google' ? (
            <Button onClick={confirmWithGoogle} loading={submitting}>
              <GoogleMark className="size-5" />
              Continue with Google
            </Button>
          ) : (
            <Button type="submit" form={formId} loading={submitting} icon={ShieldCheck}>
              Confirm
            </Button>
          )}
        </>
      }
    >
      {mode === 'google' && error && <Notice tone="danger">{error.message}</Notice>}
      {mode !== 'google' && (
        <form id={formId} onSubmit={handleSubmit} className="space-y-3.5" noValidate>
          {error && !fieldError && <Notice tone="danger">{error.message}</Notice>}
          {mode === 'password' ? (
            <PasswordField
              ref={inputRef}
              label="Password"
              name="password"
              autoComplete="current-password"
              required
              value={value}
              onChange={(event) => setValue(event.target.value)}
              error={fieldError}
            />
          ) : (
            <TextField
              ref={inputRef}
              label="Authenticator code"
              name="code"
              icon={KeyRound}
              placeholder="123456"
              autoComplete="one-time-code"
              inputMode="numeric"
              required
              inputClassName="font-mono tracking-[0.3em]"
              value={value}
              onChange={(event) => setValue(event.target.value.replace(/\D/g, '').slice(0, 6))}
              error={fieldError}
            />
          )}
        </form>
      )}
      <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        {mode !== 'password' && hasPassword && (
          <button type="button" className="font-semibold text-brand-700 underline-offset-2 hover:underline" onClick={() => switchTo('password')}>
            Use your password
          </button>
        )}
        {mode !== 'code' && user?.two_factor_enabled && (
          <button type="button" className="font-semibold text-brand-700 underline-offset-2 hover:underline" onClick={() => switchTo('code')}>
            Use an authenticator code
          </button>
        )}
        {mode !== 'google' && user?.google_linked && (
          <button type="button" className="font-semibold text-brand-700 underline-offset-2 hover:underline" onClick={() => switchTo('google')}>
            Use Google instead
          </button>
        )}
      </div>
    </Modal>
  )
}
