import { ArrowRight } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { Checkbox, TextField } from '../../components/ui/inputs'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { homePath } from '../../lib/routes'

const DEMO_ACCOUNTS = [
  ['Community', 'ana.reyes@ecomap.test'],
  ['MENRO administrator', 'maria.santos@ecomap.test'],
  ['MENRO staff', 'joel.mendoza@ecomap.test'],
  ['District administrator', 'district@ecomap.test'],
  ['System administrator', 'admin@ecomap.test'],
]

export function LoginPage() {
  useDocumentTitle('Sign in')
  const { login } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const [values, setValues] = useState({ email: '', password: '', remember: true })
  const [error, setError] = useState(null)
  const [submitting, setSubmitting] = useState(false)

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setError(null)

    try {
      const user = await login(values)
      const redirect = searchParams.get('redirect')
      navigate(redirect && redirect.startsWith('/') && !redirect.startsWith('//') ? redirect : homePath(user), { replace: true })
    } catch (caught) {
      setError(caught)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div>
      <h1 className="text-2xl font-semibold tracking-tight">Sign in to EcoMap</h1>
      <p className="mt-1 text-sm text-muted">Report concerns and follow your MENRO office&apos;s response.</p>

      <form onSubmit={handleSubmit} className="mt-6 space-y-4" noValidate>
        {error && !error.field?.('email') && <Notice tone="danger">{error.message}</Notice>}
        <TextField
          label="Email"
          type="email"
          name="email"
          autoComplete="email"
          inputMode="email"
          required
          value={values.email}
          onChange={(event) => setValues({ ...values, email: event.target.value })}
          error={error?.field?.('email')}
        />
        <TextField
          label="Password"
          type="password"
          name="password"
          autoComplete="current-password"
          required
          value={values.password}
          onChange={(event) => setValues({ ...values, password: event.target.value })}
          error={error?.field?.('password')}
        />
        <Checkbox label="Keep me signed in on this device" checked={values.remember} onChange={(event) => setValues({ ...values, remember: event.target.checked })} />
        <Button type="submit" size="lg" className="w-full" loading={submitting} iconRight={ArrowRight}>
          Sign in
        </Button>
      </form>

      <p className="mt-6 text-center text-sm text-muted">
        New to EcoMap?{' '}
        <Link to="/register" className="font-semibold text-brand-700 hover:text-brand-800">
          Create a community account
        </Link>
      </p>

      {import.meta.env.DEV && (
        <details className="mt-8 rounded-xl border border-dashed border-line-strong bg-white p-4 text-sm">
          <summary className="cursor-pointer font-semibold text-ink-soft">Development demo accounts</summary>
          <p className="mt-2 text-xs text-muted">Seeded for local development only. Password: <code className="font-mono">password</code></p>
          <ul className="mt-3 space-y-2">
            {DEMO_ACCOUNTS.map(([role, email]) => (
              <li key={email} className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-muted">{role}</span>
                <button
                  type="button"
                  onClick={() => setValues({ ...values, email, password: 'password' })}
                  className="min-h-9 rounded-md px-2 font-mono text-xs text-brand-700 hover:bg-brand-50"
                >
                  {email}
                </button>
              </li>
            ))}
          </ul>
        </details>
      )}
    </div>
  )
}
