import { ArrowLeft, ArrowRight, KeyRound, LifeBuoy, ShieldCheck } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { homePath, isLocalPath } from '../../lib/routes'

/**
 * The second sign-in step for accounts with two-factor: a code from the
 * authenticator app, or a recovery code. Reached after the password (or
 * Google); the server waits 5 minutes for it.
 */
export function TwoFactorChallengePage() {
  useDocumentTitle('Enter your code')
  const { setUser } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const inputRef = useRef(null)
  const [recovery, setRecovery] = useState(false)
  const [value, setValue] = useState('')
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    inputRef.current?.focus()
  }, [recovery])

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      const response = await api.post('/auth/two-factor-challenge', recovery ? { recovery_code: value.trim() } : { code: value })
      const user = response.data
      setUser(user)
      const redirect = searchParams.get('redirect')
      navigate(isLocalPath(redirect) && user.profile_complete !== false ? redirect : homePath(user), { replace: true })
    } catch (caught) {
      setError(caught)
      setSubmitting(false)
    }
  }

  const fieldError = error?.field?.(recovery ? 'recovery_code' : 'code')
  const expired = /Sign in again/.test(fieldError ?? '')

  return (
    <div>
      <p className="eyebrow inline-flex items-center gap-1.5">
        <ShieldCheck aria-hidden="true" className="size-4 text-brand-600" />
        Two-factor authentication
      </p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">{recovery ? 'Use a recovery code' : 'Enter your code'}</h1>
      <p className="mt-1 text-sm text-muted">
        {recovery ? 'Enter one of the recovery codes you saved. Each code works once.' : 'Open your authenticator app and enter the 6-digit code it shows for this account.'}
      </p>

      <form onSubmit={handleSubmit} className="mt-5 space-y-3.5" noValidate>
        {error && !fieldError && <Notice tone="danger">{error.message}</Notice>}
        {recovery ? (
          <TextField
            ref={inputRef}
            label="Recovery code"
            name="recovery_code"
            icon={LifeBuoy}
            placeholder="abcde-fghij"
            autoComplete="off"
            autoCapitalize="none"
            spellCheck={false}
            required
            inputClassName="font-mono tracking-wider"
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
        <Button type="submit" size="lg" className="shine w-full" loading={submitting} iconRight={ArrowRight} disabled={expired}>
          Verify and sign in
        </Button>
      </form>

      <div className="mt-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <Button to="/login" variant="ghost" icon={ArrowLeft}>
          Back to sign in
        </Button>
        <button
          type="button"
          onClick={() => {
            setRecovery(!recovery)
            setValue('')
            setError(null)
          }}
          className="text-sm font-semibold text-brand-700 underline-offset-2 hover:underline"
        >
          {recovery ? 'Use an authenticator code' : 'Lost your phone? Use a recovery code'}
        </button>
      </div>
      <p className="mt-6 text-xs leading-5 text-muted">No phone and no recovery codes? Ask your MENRO administrator to reset two-factor authentication for your account.</p>
    </div>
  )
}
