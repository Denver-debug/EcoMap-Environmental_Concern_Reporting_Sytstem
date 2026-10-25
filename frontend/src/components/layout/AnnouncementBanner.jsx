import clsx from 'clsx'
import { Megaphone, TriangleAlert, X } from 'lucide-react'
import { useState } from 'react'
import { useSettings } from '../../hooks/useSettings'

const STORAGE_KEY = 'ecomap.announcementDismissed'

/** Short, stable key for a message, so editing it shows the banner again. */
function keyFor(message) {
  let hash = 0
  for (const character of message) hash = (hash * 31 + character.charCodeAt(0)) >>> 0
  return hash.toString(36)
}

function readDismissed() {
  try {
    return window.sessionStorage.getItem(STORAGE_KEY)
  } catch {
    return null
  }
}

/**
 * A platform-wide notice set by a system administrator (maintenance,
 * outages, campaigns). Dismissed for the rest of the browser session.
 */
export function AnnouncementBanner({ className }) {
  const { announcement } = useSettings()
  const [dismissed, setDismissed] = useState(readDismissed)

  if (!announcement.enabled || !announcement.message) return null

  const key = keyFor(announcement.message)
  if (dismissed === key) return null

  const attention = announcement.tone === 'attention'
  const Icon = attention ? TriangleAlert : Megaphone

  function dismiss() {
    try {
      window.sessionStorage.setItem(STORAGE_KEY, key)
    } catch {
      // Still hide it for this page view.
    }
    setDismissed(key)
  }

  return (
    <section
      aria-label="Announcement"
      className={clsx(
        'border-b',
        attention ? 'border-attention-100 bg-attention-50 text-attention-700' : 'border-water-100 bg-water-50 text-water-700',
        className,
      )}
    >
      <div className="mx-auto flex max-w-6xl items-start gap-3 px-4 py-2.5 text-sm sm:px-6">
        <Icon aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
        <p className="min-w-0 flex-1 break-words">{announcement.message}</p>
        <button type="button" onClick={dismiss} className="-my-1 inline-flex size-8 shrink-0 items-center justify-center rounded-lg hover:bg-black/5" aria-label="Dismiss announcement">
          <X aria-hidden="true" className="size-4" />
        </button>
      </div>
    </section>
  )
}
