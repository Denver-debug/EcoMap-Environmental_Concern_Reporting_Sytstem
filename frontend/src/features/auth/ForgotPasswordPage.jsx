import { ArrowLeft, Mail, Send } from 'lucide-react'
import { useState } from 'react'
import { useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { TextField } from '../../components/ui/inputs'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { ResetPasswordModal } from './ResetPasswordModal'
import { TurnstileWidget } from './TurnstileWidget'

/**
 * Request a password reset code, then enter it with a new password in a
 * dialog. The answer is the same whether or not an account uses the
 * address, so this page never reveals who has an account.
 */
export function ForgotPasswordPage() {
  useDocumentTitle('Reset your password')
  const [searchParams] = useSearchParams()
  const [email, setEmail] = useState(() => searchParams.get('email') ?? '')
  const [reset, setReset] = useState(null)
  const [missingEmail, setMissingEmail] = useState(false)
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const [captcha, setCaptcha] = useState({ token: '', reset: 0 })

  function changeEmail(event) {
    setEmail(event.target.value)
    setMissingEmail(false)
  }

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      await api.post('/auth/forgot-password', { email: email.trim(), ...(captcha.token ? { captcha_token: captcha.token } : {}) })
      setReset({ email: email.trim(), sent: true })
    } catch (caught) {
      setError(caught)
    } finally {
      setSubmitting(false)
      // A Turnstile token works once.
      setCaptcha((current) => ({ token: '', reset: current.reset + 1 }))
    }
  }

  function enterCode() {
    if (!email.trim()) {
      setMissingEmail(true)
      return
    }
    setError(null)
    setReset({ email: email.trim(), sent: false })
  }

  return (
    <div>
      <p className="eyebrow">Account recovery</p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">Forgot your password?</h1>
      <p className="mt-1 text-sm text-muted">Enter the email you use for your account and we will send you a 6-digit code to choose a new password.</p>

      <form onSubmit={handleSubmit} className="mt-5 space-y-3.5" noValidate>
        {error && !error.field?.('email') && <Notice tone="danger">{error.field?.('captcha_token') ?? error.message}</Notice>}
        <TextField
          label="Email"
          type="email"
          name="email"
          icon={Mail}
          placeholder="you@example.com"
          autoComplete="email"
          inputMode="email"
          required
          value={email}
          onChange={changeEmail}
          error={missingEmail ? 'Enter the email the code was sent to.' : error?.field?.('email')}
        />
        <TurnstileWidget resetKey={captcha.reset} onToken={(token) => setCaptcha((current) => ({ ...current, token }))} />
        <Button type="submit" size="lg" className="shine w-full" loading={submitting} iconRight={Send}>
          Send reset code
        </Button>
      </form>

      <div className="mt-4 flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <Button to="/login" variant="ghost" icon={ArrowLeft}>
          Back to sign in
        </Button>
        <button type="button" onClick={enterCode} className="text-sm font-semibold text-brand-700 underline-offset-2 hover:underline">
          Already have a code?
        </button>
      </div>

      {reset && <ResetPasswordModal key={reset.email} email={reset.email} sent={reset.sent} onClose={() => setReset(null)} />}
    </div>
  )
}
