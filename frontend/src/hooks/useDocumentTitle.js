import { useEffect } from 'react'
import { useSettings } from './useSettings'

export function useDocumentTitle(title) {
  const { branding } = useSettings()
  const name = branding.short_name || branding.name
  const fallback = branding.browser_title || [branding.name, branding.tagline].filter(Boolean).join(' · ')

  useEffect(() => {
    document.title = title ? `${title} · ${name}` : fallback
  }, [title, name, fallback])
}
