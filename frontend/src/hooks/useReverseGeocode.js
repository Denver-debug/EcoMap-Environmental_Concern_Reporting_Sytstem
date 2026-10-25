import { useQuery } from '@tanstack/react-query'
import { api } from '../lib/api'
import { isValidCoordinate, roundCoordinate } from '../lib/geo'
import { useDebouncedValue } from './useDebouncedValue'
import { useSettings } from './useSettings'

/**
 * Readable place name for a pin. Waits until the pin settles, then asks the
 * API (which caches and rate-limits Nominatim). `label` is null until known.
 */
export function useReverseGeocode(position, { enabled = true } = {}) {
  const { map } = useSettings()
  const settled = useDebouncedValue(position, 800)
  const lat = settled ? roundCoordinate(settled.lat) : null
  const lng = settled ? roundCoordinate(settled.lng) : null
  const valid = isValidCoordinate(lat, lng)
  const available = enabled && map.geocoding_available

  const query = useQuery({
    queryKey: ['geocode', lat, lng],
    queryFn: ({ signal }) => api.get('/geocode/reverse', { lat, lng }, { signal }).then((response) => response.data),
    enabled: available && valid,
    staleTime: Infinity,
    // A 503 is usually "busy" (one request per second); try once more.
    retry: (count, error) => error?.status === 503 && count < 1,
    retryDelay: 1500,
  })

  const current = position && isValidCoordinate(position.lat, position.lng)
    ? { lat: roundCoordinate(position.lat), lng: roundCoordinate(position.lng) }
    : null
  const matches = current !== null && current.lat === lat && current.lng === lng

  let status = 'idle'
  if (!available || !current) status = available ? 'idle' : 'off'
  else if (!matches || query.isFetching) status = 'loading'
  else if (query.isError) status = 'error'
  else if (query.data) status = query.data.label ? 'found' : 'none'

  return {
    status,
    label: matches && query.data ? query.data.label : null,
    attribution: query.data?.attribution ?? null,
  }
}
