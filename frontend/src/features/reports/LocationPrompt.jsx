import { LocateFixed } from 'lucide-react'
import { useState } from 'react'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'
import { Modal } from '../../components/ui/Modal'
import { useGeolocation } from '../../hooks/useGeolocation'
import { api } from '../../lib/api'

/**
 * Asks once whether to place the report at the reporter's current location.
 * On yes, takes a device fix and looks up the municipality and barangay
 * there, then hands both to onLocated({ fix, place }). `place` is null when
 * the lookup fails, so the form can still use the fix.
 */
export function LocationPrompt({ open, onClose, onLocated }) {
  const geolocation = useGeolocation({ fallback: 'You can place the pin on the map instead.' })
  const [looking, setLooking] = useState(false)

  function useMyLocation() {
    geolocation.locate(async (fix) => {
      setLooking(true)
      const place = await api
        .get('/map/locate', { lat: fix.lat, lng: fix.lng })
        .then((response) => response.data)
        .catch(() => null)
      setLooking(false)
      onLocated({ fix, place })
    })
  }

  const busy = geolocation.status === 'locating' || looking

  return (
    <Modal
      open={open}
      onClose={onClose}
      size="sm"
      title="Use your current location?"
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={busy}>
            Not now
          </Button>
          <Button icon={LocateFixed} onClick={useMyLocation} loading={busy}>
            Use my location
          </Button>
        </>
      }
    >
      <div className="space-y-3">
        <p className="text-sm leading-6 text-ink-soft">
          Stand where the concern is and we will pin it there and fill in the municipality, barangay, and nearby street for you. You can adjust everything before submitting.
        </p>
        {geolocation.error && <Notice tone="attention">{geolocation.error}</Notice>}
      </div>
    </Modal>
  )
}
