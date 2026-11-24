import clsx from 'clsx'
import { ArrowRight, Check, ChevronDown, FlaskConical, HardHat, Landmark, Mail, Moon, Settings, ShieldCheck, Sun, Sunrise, Users } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { Checkbox, PasswordField, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { authErrorMessage } from '../../lib/authMessages'
import { homePath, isLocalPath } from '../../lib/routes'
import { GoogleButton } from './GoogleButton'
import { TurnstileWidget } from './TurnstileWidget'

const DEMO_ACCOUNTS = [
  { role: 'Community', email: 'ana.reyes@ecomap.test', icon: Users, tone: 'bg-brand-100 text-brand-700' },
  { role: 'MENRO administrator', email: 'maria.santos@ecomap.test', icon: ShieldCheck, tone: 'bg-lagoon-100 text-lagoon-700' },
  { role: 'MENRO staff', email: 'joel.mendoza@ecomap.test', icon: HardHat, tone: 'bg-water-100 text-water-700' },
  { role: 'District administrator', email: 'district@ecomap.test', icon: Landmark, tone: 'bg-sun-100 text-sun-800' },
  { role: 'System administrator', email: 'admin@ecomap.test', icon: Settings, tone: 'bg-coral-100 text-coral-600' },
]

const DEMO_PASSWORD = 'password'

function greeting(hour) {
  if (hour >= 5 && hour < 12) return { text: 'Good morning', icon: Sunrise }
  if (hour >= 12 && hour < 18) return { text: 'Good afternoon', icon: Sun }
  return { text: 'Good evening', icon: Moon }
}

export function LoginPage() {
  useDocumentTitle('Sign in')
  const { login } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [hello] = useState(() => greeting(new Date().getHours()))
  // Off by default: a shared phone should not stay signed in for a month.
  const [values, setValues] = useState({ email: '', password: '', remember: false })
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)
  const [shaking, setShaking] = useState(false)
  // After repeated failures the server asks for the Turnstile check.
  const [captcha, setCaptcha] = useState({ needed: false, token: '', reset: 0 })
  const returnedWith = authErrorMessage(searchParams.get('error'))

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      const user = await login({ ...values, ...(captcha.token ? { captcha_token: captcha.token } : {}) })
      const redirect = searchParams.get('redirect')
      if (user.twoFactor) {
        navigate(`/two-factor-challenge${isLocalPath(redirect) ? `?redirect=${encodeURIComponent(redirect)}` : ''}`, { replace: true })
        return
      }
      navigate(isLocalPath(redirect) && user.profile_complete !== false ? redirect : homePath(user), { replace: true })
    } catch (caught) {
      setError(caught)
      setShaking(true)
      // A token works once; ask for a fresh one after every failed attempt.
      if (captcha.needed || caught.field?.('captcha_token')) {
        setCaptcha((current) => ({ needed: true, token: '', reset: current.reset + 1 }))
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div>
      <p className="eyebrow inline-flex items-center gap-1.5">
        <hello.icon aria-hidden="true" className="size-4 text-sun-600" />
        {hello.text}
      </p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">Welcome back</h1>
      <p className="mt-1 text-sm text-muted">Sign in to report concerns and follow your MENRO office&apos;s response.</p>

      <div className="mt-5 space-y-3 empty:hidden">
        {searchParams.get('reset') === '1' && <Notice tone="success">Your password has been reset. Sign in with your new password.</Notice>}
        {searchParams.get('verified') === '1' && <Notice tone="success">Your email address is verified. Sign in to continue.</Notice>}
        {returnedWith && <Notice tone="danger">{returnedWith}</Notice>}
      </div>

      <form
        onSubmit={handleSubmit}
        onAnimationEnd={(event) => event.target === event.currentTarget && setShaking(false)}
        className={clsx('mt-5 space-y-3.5', shaking && 'animate-shake')}
        noValidate
      >
        {/* A wrong email or password is shown under that field instead. */}
        {error && !error.field?.('email') && !error.field?.('password') && <Notice tone="danger">{error.message}</Notice>}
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
          onChange={(event) => setValues({ ...values, email: event.target.value })}
          error={error?.field?.('email')}
        />
        <PasswordField
          label="Password"
          name="password"
          autoComplete="current-password"
          required
          value={values.password}
          onChange={(event) => setValues({ ...values, password: event.target.value })}
          error={error?.field?.('password')}
        />
        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
          <Checkbox label="Keep me signed in on this device" checked={values.remember} onChange={(event) => setValues({ ...values, remember: event.target.checked })} />
          <Link to={{ pathname: '/forgot-password', search: values.email ? `?email=${encodeURIComponent(values.email)}` : '' }} className="text-sm font-semibold text-brand-700 underline-offset-2 hover:underline">
            Forgot password?
          </Link>
        </div>
        {captcha.needed && <TurnstileWidget resetKey={captcha.reset} onToken={(token) => setCaptcha((current) => ({ ...current, token }))} />}
        <Button type="submit" size="lg" className="shine w-full" loading={submitting} iconRight={ArrowRight}>
          Sign in
        </Button>
      </form>

      <GoogleButton className="mt-5" remember={values.remember} />

      {import.meta.env.DEV && (
        <details className="accordion group/demo mt-5 rounded-2xl border border-dashed border-line-strong bg-canvas-raised text-sm">
          <summary className="flex cursor-pointer list-none items-center gap-3 rounded-2xl p-3 [&::-webkit-details-marker]:hidden">
            <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-xl bg-surface text-lagoon-600 shadow-sm ring-1 ring-line">
              <FlaskConical aria-hidden="true" className="size-4.5" />
            </span>
            <span className="min-w-0 flex-1">
              <span className="block font-semibold text-ink">Try a demo account</span>
              <span className="block text-xs text-muted">
                Local development only · password <code className="font-mono">{DEMO_PASSWORD}</code>
              </span>
            </span>
            <ChevronDown aria-hidden="true" className="size-4 shrink-0 text-muted transition-transform duration-200 group-open/demo:rotate-180" />
          </summary>
          <ul className="grid gap-1.5 px-3 pb-3">
            {DEMO_ACCOUNTS.map((account) => {
              const selected = values.email === account.email && values.password === DEMO_PASSWORD

              return (
                <li key={account.email}>
                  <button
                    type="button"
                    onClick={() => setValues({ ...values, email: account.email, password: DEMO_PASSWORD })}
                    aria-pressed={selected}
                    className={clsx(
                      'flex w-full items-center gap-3 rounded-xl border bg-surface p-2 text-left transition-[transform,border-color,box-shadow] duration-200',
                      selected ? 'border-brand-400 ring-3 ring-brand-100' : 'border-line hover:-translate-y-px hover:border-brand-200 hover:shadow-sm',
                    )}
                  >
                    <span className={clsx('inline-flex size-8 shrink-0 items-center justify-center rounded-lg', account.tone)}>
                      <account.icon aria-hidden="true" className="size-4" />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold text-ink">{account.role}</span>
                      <span className="block truncate font-mono text-xs text-muted">{account.email}</span>
                    </span>
                    {selected && <Check aria-hidden="true" className="size-4 shrink-0 animate-pop-in text-brand-600" strokeWidth={3} />}
                  </button>
                </li>
              )
            })}
          </ul>
        </details>
      )}
    </div>
  )
}
