import { LogOut, ShieldCheck } from 'lucide-react'
import { useState } from 'react'
import { Navigate, useNavigate, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { homePath, isLocalPath } from '../../lib/routes'
import { TwoFactorSetup } from './TwoFactorSetup'

/**
 * Required setup for staff accounts: staff tools stay closed until
 * two-factor authentication is on.
 */
export function TwoFactorSetupPage() {
  useDocumentTitle('Set up two-factor authentication')
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const redirect = searchParams.get('redirect')
  const destination = isLocalPath(redirect) ? redirect : homePath(user)
  // Only when it was already on: after setup, the recovery codes must stay on screen until saved.
  const [alreadyEnabled] = useState(() => Boolean(user?.two_factor_enabled))

  if (alreadyEnabled) return <Navigate to={destination} replace />

  return (
    <div>
      <p className="eyebrow inline-flex items-center gap-1.5">
        <ShieldCheck aria-hidden="true" className="size-4 text-brand-600" />
        One more step
      </p>
      <h1 className="mt-1 text-2xl font-extrabold tracking-tight sm:text-[1.75rem]">Protect your staff account</h1>
      <p className="mt-1 mb-5 text-sm text-muted">
        Staff accounts handle residents&apos; reports and personal details, so signing in also needs a code from an app on your phone. This takes about a minute.
      </p>
      <TwoFactorSetup onDone={() => navigate(destination, { replace: true })} />
      <div className="mt-6 border-t border-line pt-4">
        <Button variant="ghost" icon={LogOut} onClick={() => logout().then(() => navigate('/login', { replace: true }))}>
          Sign out
        </Button>
      </div>
    </div>
  )
}
