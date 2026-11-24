import clsx from 'clsx'
import { Camera, ImagePlus, Play, X } from 'lucide-react'
import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { canUseLiveCamera, isVideoFile, prefersNativeCamera } from '../../lib/media'
import { CameraCapture } from './CameraCapture'

const ACCEPT = 'image/jpeg,image/png,image/webp'
const VIDEO_ACCEPT = 'video/mp4,video/quicktime'
const MAX_EDGE = 1600
const TILE =
  'flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed px-2 text-center text-xs font-semibold transition-colors disabled:cursor-wait disabled:opacity-60'
const TILE_IDLE = 'border-line-strong text-brand-700 hover:border-brand-500 hover:bg-brand-50'
const TILE_ERROR = 'border-danger-600 text-danger-700'

/**
 * Downscale and re-encode a photo in the browser before upload. This keeps
 * uploads small on mobile data and drops embedded metadata such as GPS
 * tags. The server re-encodes again, so this is a convenience, not a
 * security boundary.
 */
async function prepareImage(file) {
  if (!file.type.startsWith('image/')) return file

  try {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
    const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * scale)
    canvas.height = Math.round(bitmap.height * scale)
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    bitmap.close?.()

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82))
    if (!blob) return file

    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() })
  } catch {
    return file
  }
}

/**
 * How to open the camera without a tap on it: a file input only opens right
 * after a tap (the button that led to the page counts), while the live
 * preview needs no tap, only camera permission.
 */
function autoCameraMode() {
  if (prefersNativeCamera() && navigator.userActivation?.isActive !== false) return 'native'
  return canUseLiveCamera() ? 'live' : 'none'
}

/**
 * Photo picker with previews. "Take photo" opens the device camera: the
 * native camera app on touch devices, or a live preview elsewhere. `allowVideo` also takes one MP4 or MOV video
 * of up to `maxVideoMegabytes`; videos are uploaded as they are (the
 * server removes their location metadata).
 *
 * `autoOpenCamera` opens the camera once on mount; `onAutoCameraDone` runs
 * when that first camera session ends (photo taken, cancelled, or the camera
 * could not be opened).
 */
export function FileDropzone({ files, onChange, max = 5, maxMegabytes = 5, label = 'Photos', hint, error, required, allowVideo = false, maxVideoMegabytes = 30, autoOpenCamera = false, onAutoCameraDone }) {
  const id = useId()
  const [busy, setBusy] = useState(false)
  const [notice, setNotice] = useState(null)
  const [autoMode] = useState(() => (autoOpenCamera ? autoCameraMode() : null))
  const [cameraOpen, setCameraOpen] = useState(autoMode === 'live')
  const captureRef = useRef(null)
  const filesRef = useRef(files)
  filesRef.current = files
  const autoSession = useRef(autoMode)
  const onAutoCameraDoneRef = useRef(onAutoCameraDone)
  onAutoCameraDoneRef.current = onAutoCameraDone
  const previews = useMemo(() => files.map((file) => ({ file, url: URL.createObjectURL(file), video: isVideoFile(file) })), [files])

  useEffect(() => () => previews.forEach((preview) => URL.revokeObjectURL(preview.url)), [previews])

  function finishAutoCamera(kind) {
    if (autoSession.current !== kind) return
    autoSession.current = 'done'
    onAutoCameraDoneRef.current?.()
  }

  const autoStarted = useRef(false)
  useEffect(() => {
    if (autoStarted.current) return
    autoStarted.current = true
    if (autoMode === 'native') captureRef.current?.click()
    else if (autoMode === 'none') finishAutoCamera('none')
  }, [autoMode])

  // Closing the native camera without a photo fires "cancel" on the input.
  useEffect(() => {
    const input = captureRef.current
    const handleCancel = () => finishAutoCamera('native')
    input?.addEventListener('cancel', handleCancel)
    return () => input?.removeEventListener('cancel', handleCancel)
  }, [])

  const wasCameraOpen = useRef(false)
  useEffect(() => {
    if (wasCameraOpen.current && !cameraOpen) finishAutoCamera('live')
    wasCameraOpen.current = cameraOpen
  }, [cameraOpen])

  async function handleSelect(event) {
    const selected = Array.from(event.target.files ?? [])
    event.target.value = ''
    await addFiles(selected)
  }

  async function addFiles(selected) {
    if (!selected.length) return

    // Read the latest list so quick successive camera snapshots all land.
    const files = filesRef.current
    setNotice(null)
    let hasVideo = files.some(isVideoFile)
    const accepted = []

    for (const file of selected.slice(0, Math.max(0, max - files.length))) {
      if (!isVideoFile(file)) {
        accepted.push(file)
      } else if (!allowVideo) {
        setNotice('Add photos only here.')
      } else if (hasVideo) {
        setNotice('Add one video at most.')
      } else if (file.size > maxVideoMegabytes * 1024 * 1024) {
        setNotice(`Videos must be ${maxVideoMegabytes} MB or smaller. Trim it on your phone and try again.`)
      } else {
        hasVideo = true
        accepted.push(file)
      }
    }

    setBusy(true)
    const prepared = await Promise.all(accepted.map((file) => (isVideoFile(file) ? file : prepareImage(file))))
    setBusy(false)
    const next = [...filesRef.current, ...prepared].slice(0, max)
    filesRef.current = next
    onChange(next)
    if (next.length >= max) setCameraOpen(false)
  }

  function takePhoto() {
    if (!prefersNativeCamera() && canUseLiveCamera()) setCameraOpen(true)
    else captureRef.current?.click()
  }

  const message = error ?? notice
  const what = allowVideo ? 'photo or video' : 'photo'

  return (
    <div className="min-w-0 space-y-2">
      <div className="flex items-baseline justify-between gap-3">
        <label htmlFor={id} className="text-sm font-medium text-ink">
          {label}
          {required && (
            <span className="text-danger-600" aria-hidden="true">
              {' '}
              *
            </span>
          )}
        </label>
        <span className="tabular text-xs text-muted">
          {files.length}/{max}
        </span>
      </div>

      <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
        {previews.map((preview, index) => (
          <figure key={preview.url} className="relative aspect-square overflow-hidden rounded-lg bg-canvas ring-1 ring-line">
            {preview.video ? (
              <>
                <video src={preview.url} muted playsInline preload="metadata" aria-label={`Selected video ${index + 1}`} className="size-full object-cover" />
                <span aria-hidden="true" className="absolute bottom-1 left-1 inline-flex size-7 items-center justify-center rounded-full bg-nav-deep/75 text-white">
                  <Play className="size-3.5 fill-current" />
                </span>
              </>
            ) : (
              <img src={preview.url} alt={`Selected photo ${index + 1}`} className="size-full object-cover" />
            )}
            <button
              type="button"
              onClick={() => onChange(files.filter((_, position) => position !== index))}
              className="absolute top-1 right-1 inline-flex size-8 items-center justify-center rounded-full bg-nav-deep/75 text-white hover:bg-nav-deep"
              aria-label={`Remove ${preview.video ? 'video' : 'photo'} ${index + 1}`}
            >
              <X aria-hidden="true" className="size-4" />
            </button>
          </figure>
        ))}

        {files.length < max && (
          <>
            <button type="button" onClick={takePhoto} disabled={busy} className={clsx(TILE, message ? TILE_ERROR : TILE_IDLE)}>
              <Camera aria-hidden="true" className="size-6" />
              Take photo
            </button>
            <label htmlFor={id} className={clsx(TILE, 'cursor-pointer', message ? TILE_ERROR : TILE_IDLE)}>
              <ImagePlus aria-hidden="true" className="size-6" />
              {busy ? 'Preparing…' : `Choose ${what}`}
            </label>
          </>
        )}
      </div>

      <input
        id={id}
        type="file"
        accept={allowVideo ? `${ACCEPT},${VIDEO_ACCEPT}` : ACCEPT}
        multiple={max > 1}
        onChange={handleSelect}
        className="sr-only"
        aria-describedby={message ? `${id}-error` : `${id}-hint`}
      />
      <input
        ref={captureRef}
        type="file"
        accept="image/*"
        capture="environment"
        onChange={async (event) => {
          await handleSelect(event)
          finishAutoCamera('native')
        }}
        tabIndex={-1}
        aria-hidden="true"
        className="sr-only"
      />

      {cameraOpen && <CameraCapture onClose={() => setCameraOpen(false)} onCapture={(file) => addFiles([file])} />}

      {message ? (
        <p id={`${id}-error`} className="text-xs font-medium text-danger-700">
          {message}
        </p>
      ) : (
        <p id={`${id}-hint`} className="text-xs text-muted">
          {hint ??
            (allowVideo
              ? `JPG, PNG, or WebP photos (${maxMegabytes} MB each) and one MP4 or MOV video (${maxVideoMegabytes} MB). Location data is removed.`
              : `JPG, PNG, or WebP. Up to ${max} ${max === 1 ? 'photo' : 'photos'}, ${maxMegabytes} MB each. Location data in photos is removed.`)}
        </p>
      )}
    </div>
  )
}
