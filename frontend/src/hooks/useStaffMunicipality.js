import { useContext } from 'react'
import { StaffMunicipalityContext } from '../app/contexts'

/**
 * The municipality a MENRO, district, or admin screen is showing, chosen in
 * the header switcher. The server still validates every request.
 */
export function useStaffMunicipality() {
  const context = useContext(StaffMunicipalityContext)
  if (!context) throw new Error('useStaffMunicipality must be used inside <StaffMunicipalityProvider>.')
  return context
}
