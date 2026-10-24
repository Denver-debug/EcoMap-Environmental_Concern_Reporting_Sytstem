import { useCallback, useMemo, useState } from 'react'
import { useAuth } from '../hooks/useAuth'
import { StaffMunicipalityContext } from './contexts'

const STORAGE_KEY = 'ecomap.staffMunicipality'

function readStored() {
  try {
    const value = window.localStorage.getItem(STORAGE_KEY)
    return value ? Number(value) : null
  } catch {
    return null
  }
}

function writeStored(id) {
  try {
    window.localStorage.setItem(STORAGE_KEY, String(id))
  } catch {
    // Storage may be unavailable (private mode); the choice simply resets.
  }
}

/**
 * Keeps the municipality selected in the staff header switcher. `source`
 * picks the list the user may choose from: office municipalities for MENRO
 * screens, analytics municipalities for district screens.
 */
export function StaffMunicipalityProvider({ source = 'staff', children }) {
  const { user } = useAuth()
  const [selectedId, setSelectedId] = useState(readStored)

  const municipalities = useMemo(
    () => (source === 'analytics' ? user?.analytics_municipalities : user?.staff_municipalities) ?? [],
    [source, user],
  )

  const municipality = useMemo(
    () =>
      municipalities.find((item) => item.id === selectedId) ??
      municipalities.find((item) => item.id === user?.municipality?.id) ??
      municipalities.find((item) => item.id === user?.default_municipality_id) ??
      municipalities.find((item) => item.is_active) ??
      municipalities[0] ??
      null,
    [municipalities, selectedId, user],
  )

  const select = useCallback((id) => {
    setSelectedId(Number(id))
    writeStored(id)
  }, [])

  const value = useMemo(() => ({ municipality, municipalities, select }), [municipality, municipalities, select])

  return <StaffMunicipalityContext.Provider value={value}>{children}</StaffMunicipalityContext.Provider>
}
