import { useEffect } from 'react'

export function useDocumentTitle(title) {
  useEffect(() => {
    document.title = title ? `${title} · EcoMap` : 'EcoMap · Report. Respond. Restore.'
  }, [title])
}
