import QRCode from 'qrcode'
import { useMemo } from 'react'
import { formatTicket, ticketPayload } from '../../lib/events'

/**
 * The resident's check-in ticket: a QR code for staff to scan, with the
 * code printed underneath for typing when a camera is not available.
 * Drawn as one SVG path, black on white so every scanner can read it in
 * light and dark mode.
 */
export function TicketQr({ code, className }) {
  const { size, path } = useMemo(() => {
    const { modules } = QRCode.create(ticketPayload(code), { errorCorrectionLevel: 'M' })
    let d = ''

    for (let row = 0; row < modules.size; row++) {
      for (let col = 0; col < modules.size; col++) {
        if (modules.get(row, col)) d += `M${col} ${row}h1v1h-1z`
      }
    }

    return { size: modules.size, path: d }
  }, [code])

  const quiet = 2

  return (
    <figure className={className}>
      <div className="mx-auto w-full max-w-60 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-line">
        <svg
          viewBox={`${-quiet} ${-quiet} ${size + quiet * 2} ${size + quiet * 2}`}
          role="img"
          aria-label={`Check-in QR code for ticket ${formatTicket(code)}`}
          className="block h-auto w-full"
          shapeRendering="crispEdges"
        >
          <rect x={-quiet} y={-quiet} width={size + quiet * 2} height={size + quiet * 2} fill="#ffffff" />
          <path d={path} fill="#000000" />
        </svg>
      </div>
      <figcaption className="mt-3 text-center">
        <span className="block text-xs text-muted">Ticket code</span>
        <span className="font-mono text-xl font-bold tracking-[0.2em] text-ink">{formatTicket(code)}</span>
      </figcaption>
    </figure>
  )
}
