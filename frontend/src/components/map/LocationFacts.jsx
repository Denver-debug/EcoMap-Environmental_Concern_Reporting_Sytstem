import { Check, Copy } from 'lucide-react'
import { useState } from 'react'
import { formatAccuracy, formatCoordinates, toPoint } from '../../lib/geo'

/**
 * The stored report location as text: coordinates, the readable address
 * when one was found, and how the reporter set it.
 */
export function LocationFacts({ concern }) {
  const [copied, setCopied] = useState(false)
  const point = toPoint(concern.latitude, concern.longitude)

  if (!point) {
    return <p className="text-sm text-muted">This report has no valid map coordinates.</p>
  }

  const plain = `${point.lat.toFixed(6)}, ${point.lng.toFixed(6)}`
  const accuracy = concern.location_source === 'gps' ? formatAccuracy(concern.location_accuracy_m) : null

  async function copy() {
    try {
      await navigator.clipboard.writeText(plain)
      setCopied(true)
      setTimeout(() => setCopied(false), 2000)
    } catch {
      // Clipboard access can be blocked; the coordinates stay visible to copy by hand.
    }
  }

  return (
    <dl className="grid grid-cols-[minmax(0,6.5rem)_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm">
      <dt className="text-muted">Coordinates</dt>
      <dd className="flex min-w-0 items-start gap-1.5 text-ink">
        <span className="tabular break-words">{formatCoordinates(point, 6)}</span>
        <button
          type="button"
          onClick={copy}
          className="-mt-1 inline-flex size-8 shrink-0 items-center justify-center rounded-md text-muted hover:bg-brand-50 hover:text-brand-700"
          aria-label={copied ? 'Coordinates copied' : 'Copy coordinates'}
          title={copied ? 'Copied' : 'Copy coordinates'}
        >
          {copied ? <Check aria-hidden="true" className="size-4" /> : <Copy aria-hidden="true" className="size-4" />}
        </button>
      </dd>
      {concern.location_address && (
        <>
          <dt className="text-muted">Near</dt>
          <dd className="break-words text-ink">
            {concern.location_address}
            <span className="block text-xs text-muted">Approximate address from OpenStreetMap</span>
          </dd>
        </>
      )}
      <dt className="text-muted">Set by</dt>
      <dd className="text-ink">
        {concern.location_source_label}
        {accuracy && <span className="text-muted"> · accuracy {accuracy}</span>}
      </dd>
    </dl>
  )
}
