import { Camera, RefreshCw } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Button } from './Button'
import { Notice } from './feedback'
import { Modal } from './Modal'

const MESSAGES = {
  denied: 'Camera access was blocked. Allow it in your browser settings, or choose a photo instead.',
  unsupported: 'This browser cannot open the camera here. Camera access needs HTTPS (or localhost). Choose a photo instead.',
  failed: 'The camera could not be started. Close other apps using it, or choose a photo instead.',
}

/**
 * Live camera preview for devices without a native camera picker (mostly
 * laptops and desktops). Mount it only while it should be open: the camera
 * starts on mount and stops on unmount. Each snapshot is passed to onCapture as a JPEG File.
 */
export function CameraCapture({ onClose, onCapture }) {
  const videoRef = useRef(null)
  const streamRef = useRef(null)
  const [status, setStatus] = useState('starting')
  const [facing, setFacing] = useState('environment')
  const [canFlip, setCanFlip] = useState(false)

  const stop = useCallback(() => {
    streamRef.current?.getTracks().forEach((track) => track.stop())
    streamRef.current = null
  }, [])

  useEffect(() => {
    let cancelled = false

    navigator.mediaDevices
      .getUserMedia({ video: { facingMode: { ideal: facing }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false })
      .then(async (stream) => {
        // The dialog was closed while the browser asked for permission.
        if (cancelled) {
          stream.getTracks().forEach((track) => track.stop())
          return
        }

        streamRef.current = stream
        const video = videoRef.current
        video.srcObject = stream
        await video.play()
        if (cancelled) return
        setStatus('ready')

        const devices = await navigator.mediaDevices.enumerateDevices?.()
        if (!cancelled) setCanFlip((devices ?? []).filter((device) => device.kind === 'videoinput').length > 1)
      })
      .catch((error) => {
        if (!cancelled) setStatus(error?.name === 'NotAllowedError' || error?.name === 'SecurityError' ? 'denied' : 'failed')
      })

    return () => {
      cancelled = true
      stop()
    }
  }, [facing, stop])

  function snap() {
    const video = videoRef.current
    if (!video?.videoWidth) return

    const canvas = document.createElement('canvas')
    canvas.width = video.videoWidth
    canvas.height = video.videoHeight
    canvas.getContext('2d').drawImage(video, 0, 0)
    canvas.toBlob(
      (blob) => {
        if (!blob) return
        navigator.vibrate?.(40)
        onCapture(new File([blob], `camera-${Date.now()}.jpg`, { type: 'image/jpeg', lastModified: Date.now() }))
      },
      'image/jpeg',
      0.9,
    )
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="Take a photo"
      size="lg"
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Done
          </Button>
          {canFlip && (
            <Button variant="secondary" icon={RefreshCw} onClick={() => {
                setStatus('starting')
                setFacing((current) => (current === 'environment' ? 'user' : 'environment'))
              }}>
              Switch camera
            </Button>
          )}
          <Button icon={Camera} onClick={snap} disabled={status !== 'ready'}>
            Capture
          </Button>
        </>
      }
    >
      {MESSAGES[status] ? (
        <Notice tone="attention">{MESSAGES[status]}</Notice>
      ) : (
        <div className="relative overflow-hidden rounded-xl bg-black">
          <video ref={videoRef} muted playsInline className="block aspect-video w-full object-contain" />
          {status === 'starting' && <p className="absolute inset-0 flex items-center justify-center text-sm font-semibold text-white">Starting camera…</p>}
        </div>
      )}
    </Modal>
  )
}
