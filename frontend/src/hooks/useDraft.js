import { useCallback, useState } from 'react'

/** Drafts older than this are discarded instead of restored. */
const MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000

/** Prefix of every saved draft, so signing out can remove them all. */
export const DRAFT_PREFIX = 'ecomap.draft.'

function read(storageKey) {
  try {
    const saved = JSON.parse(window.localStorage.getItem(storageKey) ?? 'null')
    if (saved && typeof saved === 'object' && Date.now() - saved.savedAt < MAX_AGE_MS) return saved
    window.localStorage.removeItem(storageKey)
  } catch {
    // Storage blocked or the saved value is unreadable: start empty.
  }
  return null
}

/**
 * Unsent form input remembered in this browser under `name`, so a reload
 * or a failed upload does not lose it. Returns the draft found when the
 * page opened ({ data, savedAt } or null), a save function, and clear.
 */
export function useDraft(name) {
  const storageKey = `${DRAFT_PREFIX}${name}`
  const [restored] = useState(() => read(storageKey))

  const save = useCallback(
    (data) => {
      try {
        window.localStorage.setItem(storageKey, JSON.stringify({ data, savedAt: Date.now() }))
      } catch {
        // Storage full or blocked: the form still works without a draft.
      }
    },
    [storageKey],
  )

  const clear = useCallback(() => {
    try {
      window.localStorage.removeItem(storageKey)
    } catch {
      // Nothing to remove.
    }
  }, [storageKey])

  return [restored, save, clear]
}

/** Remove every saved draft, e.g. when someone signs out on a shared device. */
export function clearAllDrafts() {
  try {
    Object.keys(window.localStorage)
      .filter((key) => key.startsWith(DRAFT_PREFIX))
      .forEach((key) => window.localStorage.removeItem(key))
  } catch {
    // Storage blocked: there are no drafts to remove.
  }
}
