import { useCallback, useEffect, useState } from 'react'
import { api } from '../lib/api'
import { useAuth } from './useAuth'

/**
 * The first-visit walkthrough of an area. It opens by itself once per
 * account (remembered on the server, so not again on another device) and
 * can be replayed from the account menu.
 */
export function useWalkthrough(area) {
  const { user, setUser } = useAuth()
  const [open, setOpen] = useState(false)
  // Closed in this page view, even if saving that failed.
  const [dismissed, setDismissed] = useState(false)
  const seen = !user || dismissed || (user.completed_tours ?? []).includes(area)

  useEffect(() => {
    if (seen) return undefined
    // Give the page a moment to render what the walkthrough points at.
    const timer = window.setTimeout(() => setOpen(true), 700)
    return () => window.clearTimeout(timer)
  }, [seen])

  const start = useCallback(() => setOpen(true), [])

  const close = useCallback(async () => {
    setOpen(false)
    if (seen) return
    setDismissed(true)
    try {
      const response = await api.post('/profile/tours', { tour: area })
      setUser(response.data)
    } catch {
      // Offered again on the next visit.
    }
  }, [seen, area, setUser])

  return { open, start, close }
}
