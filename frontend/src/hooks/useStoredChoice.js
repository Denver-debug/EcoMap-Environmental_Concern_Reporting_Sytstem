import { useCallback, useState } from 'react'

function read(storageKey, options, fallback) {
  try {
    const saved = window.localStorage.getItem(storageKey)
    return options.includes(saved) ? saved : fallback
  } catch {
    return fallback
  }
}

/** One of a fixed set of options, remembered in this browser under `storageKey`. */
export function useStoredChoice(storageKey, options, fallback) {
  const [value, setValue] = useState(() => read(storageKey, options, fallback))

  const choose = useCallback(
    (next) => {
      setValue(next)
      try {
        window.localStorage.setItem(storageKey, next)
      } catch {
        // The choice still applies to this page view.
      }
    },
    [storageKey],
  )

  return [value, choose]
}
