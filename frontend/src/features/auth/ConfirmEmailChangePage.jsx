import { useQueryClient } from '@tanstack/react-query'
import { ArrowRight, CircleAlert, MailCheck } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { useParams, useSearchParams } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Spinner } from '../../components/ui/feedback'
import { useAuth } from '../../hooks/useAuth'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { homePath } from '../../lib/routes'

/**
 * Opened from the link sent to a new email address. Works whether or not
 * this browser is signed in; other devices are signed out once it works.
 */
export function ConfirmEmailChangePage() {
  useDocumentTitle('Confirm your new email')
  const { id, hash } = useParams()
  const [searchParams] = useSearchParams()
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const [state, setState] = useState({ status: 'pending', message: null, email: null })
  const sent = useRef(false)

  useEffect(() => {
    // Once only: React's development double render must not post twice.
    if (sent.current) return
    sent.current = true

    api
      .post(`/auth/email/change/${id}/${hash}`, undefined, {
        params: { expires: searchParams.get('expires'), signature: searchParams.get('signature') },
      })
      .then((response) => {
        setState({ status: 'changed', message: null, email: response.data?.email })
        queryClient.invalidateQueries({ queryKey: ['me'] })
      })
      .catch((error) => setState({ status: 'failed', message: error.status === 403 ? null : error.message, email: null }))
  }, [id, hash, searchParams, queryClient])

  if (state.status === 'pending') {
    return (
      <div className="flex flex-col items-center py-10 text-center">
        <Spinner label="Confirming your new email" />
        <p className="mt-3 text-sm text-muted">Confirming your new email address…</p>
      </div>
    )
  }

  if (state.status === 'changed') {
    return (
      <div className="animate-swap-in">
        <span className="inline-flex size-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-700">
          <MailCheck aria-hidden="true" className="size-6" />
        </span>
        <h1 className="mt-4 text-2xl font-extrabold tracking-tight">Email address changed</h1>
        <p role="status" className="mt-2 text-sm leading-6 text-muted">
          Sign in with <strong className="font-semibold break-all text-ink">{state.email}</strong> from now on. Your other devices were signed out, and we told your previous address.
        </p>
        <Button to={user ? homePath(user) : '/login'} iconRight={ArrowRight} className="mt-6">
          {user ? 'Continue' : 'Sign in'}
        </Button>
      </div>
    )
  }

  return (
    <div className="animate-swap-in">
      <span className="inline-flex size-12 items-center justify-center rounded-2xl bg-danger-50 text-danger-700">
        <CircleAlert aria-hidden="true" className="size-6" />
      </span>
      <h1 className="mt-4 text-2xl font-extrabold tracking-tight">This link did not work</h1>
      <p role="alert" className="mt-2 text-sm leading-6 text-muted">
        {state.message ?? 'The link is invalid, has expired, or was replaced by a newer one. Ask for a new link from your account settings.'}
      </p>
      <Button to={user ? homePath(user) : '/login'} className="mt-6">
        {user ? 'Back to the app' : 'Sign in'}
      </Button>
    </div>
  )
}
