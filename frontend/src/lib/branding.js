import { DEFAULT_SETTINGS } from './settings'

/**
 * Branding for code outside React (API error messages). SettingsProvider
 * keeps it current; components should use useSettings() instead.
 */
let branding = DEFAULT_SETTINGS.branding

export function setBranding(next) {
  branding = next ?? DEFAULT_SETTINGS.branding
}

export function systemName() {
  return branding.name || DEFAULT_SETTINGS.branding.name
}
