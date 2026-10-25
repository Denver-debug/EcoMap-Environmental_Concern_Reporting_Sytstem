import { useContext } from 'react'
import { SettingsContext } from '../app/contexts'

/** Public platform settings: branding, theme, map defaults, feature switches. */
export function useSettings() {
  const context = useContext(SettingsContext)
  if (!context) throw new Error('useSettings must be used inside <SettingsProvider>.')
  return context.settings
}
