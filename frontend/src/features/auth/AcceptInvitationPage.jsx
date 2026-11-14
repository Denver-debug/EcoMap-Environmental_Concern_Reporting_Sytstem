import { ArrowRight, CircleAlert, MailCheck } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice, Spinner } from '../../components/ui/feedback'
import { PasswordField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { api, ensureCsrfCookie } from '../../lib/api'
import { firstName } from '../../lib/format'
import { passwordProblem } from '../../lib/passwordPolicy'
import { homePath } from '../../lib/routes'
import { PasswordStrength } from './PasswordStrength'

/**
 * Opened from the invitation email an administrator's new account sends.
 * The person chooses their own password, which confirms the address and
 * signs them in.
 */
export function AcceptInvitationPage() {
  useDocumentTitle('Set up your account')
  const { id, hash } = useParams()
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const { setUser } = useAuth()
  const settings = useSettings()
  const signature = { expires: searchParams.get('expires'), signature: searchParams.get('signature') }
  const [invitation, setInvitation] = useState({ status: 'loading' })
  const [values, setValues] = useState({ password: '', password_confirmation: '' })
  const [problem, setProblem] = useState(null)
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  useEffect(() => {
    let active = true
    api
      .get(`/auth/invitation/${id}/${hash}`, signature)
      .then((response) => active && setInvitation({ status: 'ready', ...response.data }))
      .catch((caught) => active && setInvitation({ status: 'failed', message: caught.status === 403 ? null : caught.message }))
    return () => {
      active = false
    }
    // The signature comes from the link and does not change.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id, hash])

  async function handleSubmit(event) {
    event.preventDefault()
    const issue = passwordProblem(values.password, settings.auth?.password)
    if (issue || values.password !== values.password_confirmation) {
      setProblem(issue ?? 'The passwords do not match.')
      return
    }

    setProblem(null)
    setError(null)
    setSubmitting(true)

    try {
      await ensureCsrfCookie(true)
      const response = await api.post(`/auth/invitation/${id}/${hash}`, values, { params: signature })
      setUser(response.data)
      navigate(homePath(response.data), { replace: true })
    } catch (caught) {
      setError(caught)
      setSubmitting(false)
    }
  }

  if (invitation.status === 'loading') {
    return (
      <div className="flex flex-col items-center py-10 text-center">
        <Spinner label="Opening your invitation" />
      </div>
    )
  }

  if (invitation.status === 'failed' || invitation.accepted) {
    return (
      <div className="animate-swap-in">
        <span className="inline-flex size-12 items-center justify-center rounded-2xl bg-danger-50 text-danger-700">
          <CircleAlert aria-hidden="true" className="size-6" />
        </span>
        <h1 className="mt-4 text-2xl font-extrabold tracking-tight">{invitation.accepted ? 'Your account is already set up' : 'This link did not work'}</h1>
        <p role="alert" className="mt-2 text-sm leading-6 text-muted">
          {invitation.accepted
            ? 'Sign in with the password you chose. If you forgot it, reset it from the sign-in page.'
            : (invitation.message ?? 'The invitation link is invalid or has expired. Ask your administrator to send a new one.')}
        </p>
        <Button to="/login" className="mt-6">
          Sign in
        </Button>
      </div>
    )
  }

  return (
    <div>
      <span className="inline-flex size-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-700">
        <MailCheck aria-hidden="true" className="size-6" />
      </span>
      <h1 className="mt-4 text-2xl font-extrabold tracking-tight">Welcome, {firstName(invitation.name)}</h1>
      <p className="mt-1 text-sm text-muted">
        Choose a password for <strong className="font-semibold break-all text-ink">{invitation.email}</strong>. Nobody else, including administrators, will know it.
      </p>

      <form onSubmit={handleSubmit} className="mt-5 space-y-3.5" noValidate>
        {error && !error.field?.('password') && <Notice tone="danger">{error.message}</Notice>}
        <div className="space-y-2">
          <PasswordField
            label="Password"
            name="password"
            autoComplete="new-password"
            required
            value={values.password}
            onChange={(event) => setValues({ ...values, password: event.target.value })}
            error={error?.field?.('password') ?? problem}
          />
          <PasswordStrength value={values.password} />
        </div>
        <PasswordField
          label="Confirm password"
          name="password_confirmation"
          autoComplete="new-password"
          required
          value={values.password_confirmation}
          onChange={(event) => setValues({ ...values, password_confirmation: event.target.value })}
        />
        <Button type="submit" size="lg" className="shine w-full" loading={submitting} iconRight={ArrowRight}>
          Set password and continue
        </Button>
      </form>
    </div>
  )
}
