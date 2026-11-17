import { useCallback, useEffect, useMemo, useState, useSyncExternalStore } from 'react'
import { useAuth } from '../hooks/useAuth'
import { useSettings } from '../hooks/useSettings'
import { api } from '../lib/api'
import { AppearanceContext } from './contexts'

/** The boot script in index.html reads this key before React loads. */
const STORAGE_KEY = 'ecomap.appearance'
const MODES = ['light', 'dark', 'system']
const DARK_QUERY = '(prefers-color-scheme: dark)'

function readDevice() {
  try {
    const value = window.localStorage.getItem(STORAGE_KEY)
    return MODES.includes(value) ? value : null
  } catch {
    return null
  }
}

function writeDevice(value) {
  try {
    if (value) window.localStorage.setItem(STORAGE_KEY, value)
    else window.localStorage.removeItem(STORAGE_KEY)
  } catch {
    // Storage blocked: the choice still applies to this visit.
  }
}

function subscribeSystem(callback) {
  const query = window.matchMedia(DARK_QUERY)
  query.addEventListener('change', callback)
  return () => query.removeEventListener('change', callback)
}

const systemPrefersDark = () => window.matchMedia(DARK_QUERY).matches

/**
 * Light, dark, or the device's mode. Precedence, highest first:
 *   1. the signed-in user's saved choice
 *   2. this device's choice (guests, or before signing in)
 *   3. the platform default set by a system administrator
 *   4. the operating system preference (when the result is "system")
 */
export function AppearanceProvider({ children }) {
  const { user, setUser } = useAuth()
  const { appearance: platform } = useSettings()
  const [device, setDevice] = useState(readDevice)
  const systemDark = useSyncExternalStore(subscribeSystem, systemPrefersDark, () => false)

  const preference = user?.appearance ?? device ?? platform.default_mode ?? 'system'
  const resolved = preference === 'system' ? (systemDark ? 'dark' : 'light') : preference
  const source = user?.appearance ? 'account' : device ? 'device' : 'default'

  useEffect(() => {
    const root = document.documentElement
    if (root.dataset.theme === resolved) return undefined
    // Swap colours in one frame instead of animating every transition.
    root.setAttribute('data-theme-switching', '')
    root.dataset.theme = resolved
    const frame = requestAnimationFrame(() => requestAnimationFrame(() => root.removeAttribute('data-theme-switching')))
    return () => cancelAnimationFrame(frame)
  }, [resolved])

  // Keep the boot script in step with a choice saved on another device.
  useEffect(() => {
    if (user?.appearance) writeDevice(user.appearance)
  }, [user?.appearance])

  const setPreference = useCallback(
    async (value) => {
      const mode = MODES.includes(value) ? value : null
      writeDevice(mode)
      setDevice(mode)
      if (user) {
        const response = await api.patch('/profile/appearance', { appearance: mode })
        setUser(response.data)
      }
    },
    [user, setUser],
  )

  const value = useMemo(() => ({ preference, resolved, source, setPreference }), [preference, resolved, source, setPreference])

  return <AppearanceContext.Provider value={value}>{children}</AppearanceContext.Provider>
}
