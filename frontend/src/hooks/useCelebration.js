import { useContext } from 'react'
import { CelebrationContext } from '../app/contexts'

export function useCelebration() {
  const context = useContext(CelebrationContext)
  if (!context) throw new Error('useCelebration must be used inside <CelebrationProvider>.')
  return context
}
