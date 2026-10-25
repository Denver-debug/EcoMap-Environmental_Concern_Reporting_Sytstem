import { useQuery } from '@tanstack/react-query'
import { useEffect, useMemo } from 'react'
import { api } from '../lib/api'
import { setBranding } from '../lib/branding'
import { DEFAULT_SETTINGS, mergeSettings, readSnapshot, writeSnapshot } from '../lib/settings'
import { SettingsContext } from './contexts'

const snapshot = readSnapshot()

/**
 * Loads public platform settings (branding, theme, map defaults, feature
 * switches) once for every page, seeded from the last-seen copy.
 */
export function SettingsProvider({ children }) {
  const query = useQuery({
    queryKey: ['settings'],
    queryFn: () => api.get('/settings').then((response) => response.data),
    initialData: snapshot?.settings,
    // The snapshot paints first; fetch fresh values straight away.
    initialDataUpdatedAt: 0,
    staleTime: 5 * 60_000,
  })

  const settings = useMemo(() => mergeSettings(DEFAULT_SETTINGS, query.data), [query.data])

  useEffect(() => {
    setBranding(settings.branding)
    if (query.isFetched && query.data) writeSnapshot(query.data)
  }, [settings, query.isFetched, query.data])

  const value = useMemo(() => ({ settings, isLoading: query.isLoading, error: query.error }), [settings, query.isLoading, query.error])

  return <SettingsContext.Provider value={value}>{children}</SettingsContext.Provider>
}
