import { useQuery } from '@tanstack/react-query'
import { useEffect, useMemo } from 'react'
import { api, apiUrl } from '../lib/api'
import { setBranding } from '../lib/branding'
import { DEFAULT_SETTINGS, mergeSettings, readSnapshot, writeSnapshot } from '../lib/settings'
import { themeCss, THEME_DEFAULTS } from '../lib/theme'
import { SettingsContext } from './contexts'

const snapshot = readSnapshot()
const DEFAULT_FAVICON = '/favicon.svg'

function headElement(selector, create) {
  return document.head.querySelector(selector) ?? document.head.appendChild(create())
}

/**
 * Applies branding outside the React tree: the administrator's colours as
 * CSS custom properties, the favicon, and browser chrome colour. The page
 * title is left to useDocumentTitle so each page can name itself.
 */
function applyBranding(settings, css) {
  const style = headElement('style#ecomap-theme', () => Object.assign(document.createElement('style'), { id: 'ecomap-theme' }))
  if (style.textContent !== css) style.textContent = css

  const favicon = settings.branding.assets?.favicon
  const icon = headElement('link[rel="icon"]', () => Object.assign(document.createElement('link'), { rel: 'icon' }))
  icon.href = favicon ? apiUrl(favicon) : DEFAULT_FAVICON
  icon.type = favicon ? 'image/png' : 'image/svg+xml'

  headElement('meta[name="theme-color"]', () => Object.assign(document.createElement('meta'), { name: 'theme-color' })).content =
    settings.theme.primary ?? THEME_DEFAULTS.primary
  if (settings.branding.description) {
    headElement('meta[name="description"]', () => Object.assign(document.createElement('meta'), { name: 'description' })).content = settings.branding.description
  }
}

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
  const css = useMemo(() => themeCss(settings.theme), [settings.theme])

  useEffect(() => {
    setBranding(settings.branding)
    applyBranding(settings, css)
    if (query.isFetched && query.data) {
      // What the boot script in index.html needs before React loads.
      writeSnapshot(query.data, {
        theme_css: css,
        title: settings.branding.browser_title || [settings.branding.name, settings.branding.tagline].filter(Boolean).join(' · '),
        favicon: settings.branding.assets?.favicon ? apiUrl(settings.branding.assets.favicon) : null,
        default_mode: settings.appearance.default_mode,
      })
    }
  }, [settings, css, query.isFetched, query.data])

  const value = useMemo(() => ({ settings, isLoading: query.isLoading, error: query.error }), [settings, query.isLoading, query.error])

  return <SettingsContext.Provider value={value}>{children}</SettingsContext.Provider>
}
