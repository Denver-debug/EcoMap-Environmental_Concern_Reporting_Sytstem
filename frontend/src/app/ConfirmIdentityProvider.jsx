import { useCallback, useEffect, useRef, useState } from 'react'
import { ConfirmIdentityModal } from '../features/auth/ConfirmIdentityModal'
import { ApiError, setIdentityConfirmer } from '../lib/api'

/**
 * When the API answers 423 (a sensitive action a while after signing in),
 * asks the user to confirm it is them, then lets the request go again.
 * Requests that arrive while the prompt is open wait for the same answer.
 */
export function ConfirmIdentityProvider({ children }) {
  const [open, setOpen] = useState(false)
  const pending = useRef(null)

  useEffect(
    () =>
      setIdentityConfirmer(() => {
        if (!pending.current) {
          const settle = {}
          settle.promise = new Promise((resolve, reject) => {
            settle.resolve = resolve
            settle.reject = reject
          })
          pending.current = settle
          setOpen(true)
        }
        return pending.current.promise
      }),
    [],
  )

  const finish = useCallback((confirmed) => {
    const current = pending.current
    pending.current = null
    setOpen(false)
    if (confirmed) current?.resolve()
    else current?.reject(new ApiError(423, 'Confirm it is you to continue.'))
  }, [])

  return (
    <>
      {children}
      {open && <ConfirmIdentityModal onConfirmed={() => finish(true)} onCancel={() => finish(false)} />}
    </>
  )
}
