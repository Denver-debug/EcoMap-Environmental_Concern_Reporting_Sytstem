import { Suspense } from 'react'
import { Navigate, Outlet, useLocation } from 'react-router'
import { PageLoader } from '../components/ui/feedback'
import { useAuth } from '../hooks/useAuth'
import { homePath } from '../lib/routes'

/** Route guard for signed-in areas. UX only: the API enforces access. */
export function RequireAuth() {
  const { user, isLoading } = useAuth()
  const location = useLocation()

  if (isLoading) return <PageLoader label="Checking your session" />

  if (!user) {
    const redirect = encodeURIComponent(location.pathname + location.search)
    return <Navigate to={`/login?redirect=${redirect}`} replace />
  }

  return <Outlet />
}

export function RequireAbility({ ability }) {
  const { user, can } = useAuth()

  if (!can(ability)) return <Navigate to={homePath(user)} replace />

  return <Outlet />
}

/** Residents who signed up with Google choose their municipality before using the app. */
export function RequireCompleteProfile() {
  const { user } = useAuth()
  const location = useLocation()

  if (user?.profile_complete === false) {
    const redirect = encodeURIComponent(location.pathname + location.search)
    return <Navigate to={`/welcome?redirect=${redirect}`} replace />
  }

  return <Outlet />
}

export function GuestOnly() {
  const { user, isLoading } = useAuth()

  if (isLoading) return <PageLoader />
  if (user) return <Navigate to={homePath(user)} replace />

  return <Outlet />
}

/** Signed-in users go to their area; guests see the public landing page. */
export function HomeRoute({ landing }) {
  const { user, isLoading } = useAuth()

  if (isLoading) return <PageLoader />
  if (user) return <Navigate to={homePath(user)} replace />

  return <Suspense fallback={<PageLoader />}>{landing}</Suspense>
}
