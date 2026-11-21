import { Camera, CameraOff } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Button } from '../../components/ui/Button'
import { Notice } from '../../components/ui/feedback'

/** The same code is ignored for this long, so one ticket is not sent twice. */
const REPEAT_MS = 3000
/** Frames are scaled to this width before decoding. */
const DECODE_WIDTH = 640

const messages = (code) => ({
  denied: `Camera access was blocked. Allow it in your browser settings, or type the ${code} below.`,
  unsupported: `This browser cannot open the camera here. Camera access needs HTTPS (or localhost). Type the ${code} below instead.`,
  failed: `The camera could not be started. Close other apps using it, or type the ${code} below.`,
})

/**
 * Camera QR scanner for check-in. The camera starts only when staff press
 * the button, and stops when the page closes. Each decoded text is passed
 * to onScan; while busy is true, scans are ignored. `noun` names what is
 * scanned (a ticket, a claim code) in the prompts.
 */
export function QrScanner({ onScan, busy = false, noun = 'ticket' }) {
  const videoRef = useRef(null)
  const streamRef = useRef(null)
  const timerRef = useRef(null)
  const lastRef = useRef({ text: '', at: 0 })
  const mountedRef = useRef(true)
  const busyRef = useRef(busy)
  const onScanRef = useRef(onScan)
  const [status, setStatus] = useState('idle')

  useEffect(() => {
    busyRef.current = busy
    onScanRef.current = onScan
  }, [busy, onScan])

  const stop = useCallback(() => {
    window.clearInterval(timerRef.current)
    timerRef.current = null
    streamRef.current?.getTracks().forEach((track) => track.stop())
    streamRef.current = null
    setStatus((current) => (current === 'scanning' || current === 'starting' ? 'idle' : current))
  }, [])

  useEffect(() => {
    mountedRef.current = true
    return () => {
      mountedRef.current = false
      stop()
    }
  }, [stop])

  async function start() {
    if (!navigator.mediaDevices?.getUserMedia) {
      setStatus('unsupported')
      return
    }

    setStatus('starting')

    try {
      const [{ default: jsQR }, stream] = await Promise.all([
        import('jsqr'),
        navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }),
      ])

      // The page was closed while the browser asked for permission.
      if (!mountedRef.current) {
        stream.getTracks().forEach((track) => track.stop())
        return
      }

      streamRef.current = stream
      const video = videoRef.current
      video.srcObject = stream
      await video.play()
      setStatus('scanning')

      const canvas = document.createElement('canvas')
      const context = canvas.getContext('2d', { willReadFrequently: true })

      timerRef.current = window.setInterval(() => {
        if (busyRef.current || video.readyState < video.HAVE_ENOUGH_DATA) return

        const scale = Math.min(1, DECODE_WIDTH / video.videoWidth)
        canvas.width = Math.round(video.videoWidth * scale)
        canvas.height = Math.round(video.videoHeight * scale)
        context.drawImage(video, 0, 0, canvas.width, canvas.height)
        const result = jsQR(context.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height, { inversionAttempts: 'dontInvert' })

        if (!result?.data) return

        const now = Date.now()
        if (result.data === lastRef.current.text && now - lastRef.current.at < REPEAT_MS) return

        lastRef.current = { text: result.data, at: now }
        navigator.vibrate?.(60)
        onScanRef.current(result.data)
      }, 200)
    } catch (error) {
      stop()
      setStatus(error?.name === 'NotAllowedError' || error?.name === 'SecurityError' ? 'denied' : 'failed')
    }
  }

  const active = status === 'scanning' || status === 'starting'

  const message = messages(noun === 'ticket' ? 'ticket code' : noun)[status]

  return (
    <div className="space-y-3">
      <div className={active ? 'relative overflow-hidden rounded-2xl bg-black' : 'hidden'}>
        <video ref={videoRef} muted playsInline className="block aspect-square w-full object-cover sm:aspect-video" />
        <div aria-hidden="true" className="pointer-events-none absolute inset-0 flex items-center justify-center">
          <div className="size-52 rounded-3xl border-4 border-white/85 shadow-[0_0_0_9999px_rgb(0_0_0/0.35)]" />
        </div>
        <p className="absolute inset-x-0 bottom-3 text-center text-xs font-semibold text-white drop-shadow">
          {status === 'starting' ? 'Starting camera…' : busy ? `Checking ${noun}…` : `Point the camera at the resident’s ${noun}`}
        </p>
      </div>

      {message && <Notice tone="attention">{message}</Notice>}

      {active ? (
        <Button variant="secondary" icon={CameraOff} onClick={stop} className="w-full sm:w-auto">
          Stop camera
        </Button>
      ) : (
        <Button icon={Camera} onClick={start} className="w-full sm:w-auto">
          Scan {noun}s with camera
        </Button>
      )}
    </div>
  )
}
