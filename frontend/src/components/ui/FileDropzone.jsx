import clsx from 'clsx'
import { Camera, X } from 'lucide-react'
import { useEffect, useId, useMemo, useState } from 'react'

const ACCEPT = 'image/jpeg,image/png,image/webp'
const MAX_EDGE = 1600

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

export function FileDropzone({ files, onChange, max = 5, maxMegabytes = 5, label = 'Photos', hint, error, required }) {
  const id = useId()
  const [busy, setBusy] = useState(false)
  const previews = useMemo(() => files.map((file) => ({ file, url: URL.createObjectURL(file) })), [files])

  useEffect(() => () => previews.forEach((preview) => URL.revokeObjectURL(preview.url)), [previews])

  async function handleSelect(event) {
    const selected = Array.from(event.target.files ?? [])
    event.target.value = ''
    if (!selected.length) return

    setBusy(true)
    const prepared = await Promise.all(selected.slice(0, Math.max(0, max - files.length)).map(prepareImage))
    setBusy(false)
    onChange([...files, ...prepared].slice(0, max))
  }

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
            <img src={preview.url} alt={`Selected photo ${index + 1}`} className="size-full object-cover" />
            <button
              type="button"
              onClick={() => onChange(files.filter((_, position) => position !== index))}
              className="absolute top-1 right-1 inline-flex size-8 items-center justify-center rounded-full bg-forest-950/75 text-white hover:bg-forest-950"
              aria-label={`Remove photo ${index + 1}`}
            >
              <X aria-hidden="true" className="size-4" />
            </button>
          </figure>
        ))}

        {files.length < max && (
          <label
            htmlFor={id}
            className={clsx(
              'flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed px-2 text-center text-xs font-semibold transition-colors',
              error ? 'border-danger-600 text-danger-700' : 'border-line-strong text-brand-700 hover:border-brand-500 hover:bg-brand-50',
            )}
          >
            <Camera aria-hidden="true" className="size-6" />
            {busy ? 'Preparing…' : 'Add photo'}
          </label>
        )}
      </div>

      <input
        id={id}
        type="file"
        accept={ACCEPT}
        multiple
        onChange={handleSelect}
        className="sr-only"
        aria-describedby={error ? `${id}-error` : `${id}-hint`}
      />

      {error ? (
        <p id={`${id}-error`} className="text-xs font-medium text-danger-700">
          {error}
        </p>
      ) : (
        <p id={`${id}-hint`} className="text-xs text-muted">
          {hint ?? `JPG, PNG, or WebP. Up to ${max} ${max === 1 ? 'photo' : 'photos'}, ${maxMegabytes} MB each. Location data in photos is removed.`}
        </p>
      )}
    </div>
  )
}
