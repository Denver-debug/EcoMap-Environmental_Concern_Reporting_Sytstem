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
 * Opened from the verification email. Works whether or not this browser is
 * signed in, so the link can be opened on another device.
 */
export function VerifyEmailPage() {
  useDocumentTitle('Verify your email')
  const { id, hash } = useParams()
  const [searchParams] = useSearchParams()
  const { user } = useAuth()
  const queryClient = useQueryClient()
  const [state, setState] = useState({ status: 'pending', message: null })
  const sent = useRef(false)

  useEffect(() => {
    // Once only: React's development double render must not post twice.
    if (sent.current) return
    sent.current = true

    api
      .post(`/auth/email/verify/${id}/${hash}`, undefined, {
        params: { expires: searchParams.get('expires'), signature: searchParams.get('signature') },
      })
      .then(() => {
        setState({ status: 'verified', message: null })
        queryClient.invalidateQueries({ queryKey: ['me'] })
      })
      .catch((error) => setState({ status: 'failed', message: error.status === 403 ? null : error.message }))
  }, [id, hash, searchParams, queryClient])

  if (state.status === 'pending') {
    return (
      <div className="flex flex-col items-center py-10 text-center">
        <Spinner label="Verifying your email" />
        <p className="mt-3 text-sm text-muted">Verifying your email address…</p>
      </div>
    )
  }

  if (state.status === 'verified') {
    return (
      <div className="animate-swap-in">
        <span className="inline-flex size-12 items-center justify-center rounded-2xl bg-brand-100 text-brand-700">
          <MailCheck aria-hidden="true" className="size-6" />
        </span>
        <h1 className="mt-4 text-2xl font-extrabold tracking-tight">Email verified</h1>
        <p role="status" className="mt-2 text-sm leading-6 text-muted">
          Thank you. You can now report environmental concerns and join missions.
        </p>
        <Button to={user ? homePath(user) : '/login?verified=1'} iconRight={ArrowRight} className="mt-6">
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
        {state.message ?? 'The verification link is invalid or has expired. Links work for 24 hours.'}{' '}
        {user ? 'Send yourself a new one from the banner at the top of the page.' : 'Sign in to send yourself a new one.'}
      </p>
      <Button to={user ? homePath(user) : '/login'} className="mt-6">
        {user ? 'Back to the app' : 'Sign in'}
      </Button>
    </div>
  )
}
