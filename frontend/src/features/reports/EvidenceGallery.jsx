import { useState } from 'react'
import { Modal } from '../../components/ui/Modal'
import { formatDateTime } from '../../lib/format'

/**
 * Thumbnails that open a larger view. Files load through the authorized
 * evidence endpoint, so a viewer only ever sees what the server allows.
 */
export function EvidenceGallery({ items = [], timeZone, label = 'Photo', columns = 'grid-cols-2 sm:grid-cols-3' }) {
  const [active, setActive] = useState(null)

  if (!items.length) return null

  return (
    <>
      <ul className={`grid gap-2 ${columns}`}>
        {items.map((item, index) => (
          <li key={item.id}>
            <button
              type="button"
              onClick={() => setActive(item)}
              className="group block w-full overflow-hidden rounded-lg bg-canvas ring-1 ring-line focus-visible:ring-2 focus-visible:ring-brand-500"
            >
              <img
                src={item.thumbnail_url ?? item.url}
                alt={`${label} ${index + 1}: ${item.purpose_label}`}
                loading="lazy"
                className="aspect-[4/3] w-full object-cover transition-transform group-hover:scale-[1.02]"
              />
            </button>
          </li>
        ))}
      </ul>

      <Modal open={Boolean(active)} onClose={() => setActive(null)} title={active?.purpose_label ?? label} size="lg">
        {active && (
          <figure>
            <img src={active.url} alt={active.purpose_label} className="max-h-[65dvh] w-full rounded-lg object-contain" />
            <figcaption className="mt-2 text-xs text-muted">
              {active.purpose_label} · {formatDateTime(active.created_at, timeZone, { withYear: true })}
            </figcaption>
          </figure>
        )}
      </Modal>
    </>
  )
}
