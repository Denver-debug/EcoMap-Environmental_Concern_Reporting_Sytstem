import { useCallback, useMemo, useRef, useState } from 'react'
import { CelebrationDialog, ConfettiCanvas } from '../components/ui/Celebration'
import { announcePetEvent } from '../lib/pets'
import { CelebrationContext } from './contexts'

/**
 * Success moments across the app. `celebrate()` opens a celebration
 * dialog (queued when one is already showing); `burst()` only throws
 * confetti, for smaller wins that a toast already describes. It sits
 * outside the router, so a celebration survives the navigation that
 * often follows it.
 */
export function CelebrationProvider({ children }) {
  const [queue, setQueue] = useState([])
  const [burstKey, setBurstKey] = useState(0)
  const counter = useRef(0)

  const celebrate = useCallback((celebration) => {
    counter.current += 1
    const id = counter.current
    setQueue((current) => [...current, { ...celebration, id }])
    // The eco pet companion cheers along.
    announcePetEvent('cheer')
  }, [])

  const burst = useCallback(() => {
    setBurstKey((key) => key + 1)
    announcePetEvent('cheer')
  }, [])

  const close = useCallback((celebration) => {
    setQueue((current) => current.filter((item) => item.id !== celebration.id))
    celebration.onClose?.()
  }, [])

  const value = useMemo(() => ({ celebrate, burst }), [celebrate, burst])
  const active = queue[0]

  return (
    <CelebrationContext.Provider value={value}>
      {children}
      <ConfettiCanvas burst={burstKey} className="z-[1250]" />
      {active && <CelebrationDialog key={active.id} celebration={active} onClose={() => close(active)} />}
    </CelebrationContext.Provider>
  )
}
