import { useEffect } from 'react'
import { useSearchParams } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { useToast } from '../../hooks/useToast'
import { accountReturnMessage } from '../../lib/authMessages'

const PARAMS = ['confirmed', 'linked', 'error']

/**
 * Google returns a signed-in user to the page they left with ?confirmed=1,
 * ?linked=google, or ?error=code. Shows what happened once, then tidies
 * the address bar.
 */
export function AccountReturnNotice() {
  const [searchParams, setSearchParams] = useSearchParams()
  const toast = useToast()
  const { refreshUser } = useAuth()

  useEffect(() => {
    if (!PARAMS.some((name) => searchParams.has(name))) return

    if (searchParams.get('confirmed') === '1') toast.success('Confirmed. You can continue with your change.')
    if (searchParams.get('linked') === 'google') {
      toast.success('Google sign-in is now linked to your account.')
      refreshUser()
    }
    if (searchParams.has('error')) toast.error(accountReturnMessage(searchParams.get('error')))

    const next = new URLSearchParams(searchParams)
    PARAMS.forEach((name) => next.delete(name))
    setSearchParams(next, { replace: true })
  }, [searchParams, setSearchParams, toast, refreshUser])

  return null
}
