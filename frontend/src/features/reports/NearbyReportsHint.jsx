import { useQuery } from '@tanstack/react-query'
import { useMemo, useState } from 'react'
import { Notice } from '../../components/ui/feedback'
import { useDebouncedValue } from '../../hooks/useDebouncedValue'
import { api } from '../../lib/api'
import { formatDate, pluralize, toDateInput } from '../../lib/format'
import { haversineMeters, toPoint } from '../../lib/geo'

const RADIUS_M = 300
const WINDOW_DAYS = 90

function windowStart(timeZone) {
  return toDateInput(new Date(Date.now() - WINDOW_DAYS * 86_400_000), timeZone)
}

/**
 * Before submitting: verified reports of the same category near the pin,
 * plus the resident's own. Uses the public map markers, whose positions
 * are rounded, so distances are approximate. Never blocks submission.
 */
export function NearbyReportsHint({ municipalityId, category, position, timeZone }) {
  // Typed coordinates may be incomplete; wait for the pin to settle, as for the address lookup.
  const pin = toPoint(position?.lat, position?.lng)
  const point = useDebouncedValue(pin ? `${pin.lat.toFixed(5)},${pin.lng.toFixed(5)}` : null, 800)
  const [from] = useState(() => windowStart(timeZone))

  const params = useMemo(() => {
    if (!point || !municipalityId || !category) return null
    const [lat, lng] = point.split(',').map(Number)
    const latDelta = RADIUS_M / 111_320
    const lngDelta = latDelta / Math.max(0.01, Math.cos((lat * Math.PI) / 180))

    return {
      municipality_id: municipalityId,
      category_id: category.id,
      from,
      bbox: [lat - latDelta, lng - lngDelta, lat + latDelta, lng + lngDelta].map((value) => value.toFixed(5)).join(','),
    }
  }, [point, municipalityId, category, from])

  const nearby = useQuery({
    queryKey: ['map', 'nearby-hint', params],
    queryFn: ({ signal }) => api.get('/map/concerns', params, { signal }).then((response) => response.data),
    enabled: Boolean(params),
    staleTime: 60_000,
  })

  if (!params || !nearby.data) return null

  const [lat, lng] = point.split(',').map(Number)
  const matches = nearby.data.filter((marker) => haversineMeters({ lat, lng }, marker) <= RADIUS_M)

  if (!matches.length) return null

  return (
    <Notice title="Similar reports near this spot">
      <p>
        {pluralize(matches.length, `${category.name} report`)} within about {RADIUS_M} m in the last {WINDOW_DAYS} days. If yours is the same concern, MENRO already
        knows about it. Report again only if the situation has changed or got worse.
      </p>
      <ul className="mt-2 space-y-0.5">
        {matches.slice(0, 5).map((marker) => (
          <li key={marker.reference}>
            <span className="font-mono">{marker.reference}</span> · {marker.status.label} · {formatDate(marker.submitted_on, 'UTC')}
            {marker.is_mine && ' · Your report'}
          </li>
        ))}
      </ul>
    </Notice>
  )
}
