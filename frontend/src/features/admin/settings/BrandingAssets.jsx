import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ImageUp, Trash2 } from 'lucide-react'
import { useId, useRef, useState } from 'react'
import { LogoMark } from '../../../components/ui/brand'
import { Button } from '../../../components/ui/Button'
import { ConfirmDialog } from '../../../components/ui/Modal'
import { useToast } from '../../../hooks/useToast'
import { api, apiUrl, toFormData } from '../../../lib/api'

const SLOTS = [
  { slot: 'primary_logo', label: 'Primary logo', hint: 'Headers, page footers, and anywhere no specific logo is set.' },
  { slot: 'sidebar_logo', label: 'Sidebar logo', hint: 'Staff navigation, on a dark background. Falls back to the primary logo.' },
  { slot: 'login_logo', label: 'Sign-in page logo', hint: 'Sign-in and registration, on a coloured background. Falls back to the primary logo.' },
  { slot: 'secondary_logo', label: 'Partner or office logo', hint: 'Shown beside the organization name in footers.' },
  { slot: 'favicon', label: 'Favicon', hint: 'Browser tab icon. Square PNG or WebP, at least 32 × 32 pixels.' },
]

function AssetCard({ slot, label, hint, url }) {
  const id = useId()
  const input = useRef(null)
  const toast = useToast()
  const queryClient = useQueryClient()
  const [confirming, setConfirming] = useState(false)
  const favicon = slot === 'favicon'

  const refresh = () => {
    queryClient.invalidateQueries({ queryKey: ['admin', 'settings'] })
    queryClient.invalidateQueries({ queryKey: ['settings'] })
  }

  const upload = useMutation({
    mutationFn: (file) => api.post(`/admin/settings/assets/${slot}`, toFormData({ file })),
    onSuccess: () => {
      refresh()
      toast.success(`${label} updated.`)
    },
  })

  const remove = useMutation({
    mutationFn: () => api.delete(`/admin/settings/assets/${slot}`),
    onSuccess: () => {
      refresh()
      setConfirming(false)
      toast.success(`${label} removed. The default is used again.`)
    },
  })

  const preview = url ? (
    <img src={apiUrl(url)} alt="" className={favicon ? 'size-10 object-contain' : 'h-10 w-auto max-w-full object-contain'} />
  ) : (
    <LogoMark className="size-9 opacity-60" />
  )

  return (
    <li aria-label={label} className="space-y-3 rounded-xl p-4 ring-1 ring-line">
      <div>
        <p className="text-sm font-semibold text-ink">{label}</p>
        <p className="mt-0.5 text-xs text-muted">{hint}</p>
      </div>
      <div className="grid grid-cols-2 gap-2" aria-label={`${label} preview`} role="group">
        <div className="flex h-16 items-center justify-center rounded-lg bg-white p-2 ring-1 ring-line">{preview}</div>
        <div className="flex h-16 items-center justify-center rounded-lg bg-[#06221c] p-2">{preview}</div>
      </div>
      <p className="text-xs text-muted">{url ? 'Custom image (shown on light and dark).' : 'Using the built-in mark.'}</p>
      <input
        ref={input}
        id={id}
        type="file"
        accept={favicon ? 'image/png,image/webp' : 'image/png,image/jpeg,image/webp'}
        className="sr-only"
        onChange={(event) => {
          const file = event.target.files?.[0]
          event.target.value = ''
          if (file) upload.mutate(file)
        }}
      />
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" size="sm" icon={ImageUp} loading={upload.isPending} onClick={() => input.current?.click()}>
          {url ? 'Replace' : 'Upload'}
        </Button>
        {url && (
          <Button variant="danger-outline" size="sm" icon={Trash2} onClick={() => setConfirming(true)}>
            Remove
          </Button>
        )}
      </div>
      {upload.error && (
        <p role="alert" className="text-xs font-medium text-danger-700">
          {upload.error.field?.('file') ?? upload.error.message}
        </p>
      )}
      <ConfirmDialog
        open={confirming}
        onClose={() => setConfirming(false)}
        onConfirm={() => remove.mutate()}
        loading={remove.isPending}
        tone="danger"
        title={`Remove the ${label.toLowerCase()}?`}
        message="The default image is shown again everywhere this one appears."
        confirmLabel="Remove"
      />
    </li>
  )
}

/** Logo and favicon uploads. Changes apply immediately (no separate save). */
export function BrandingAssets({ assets }) {
  return (
    <div className="space-y-3">
      <div>
        <h3 className="text-base font-bold">Logos and favicon</h3>
        <p className="mt-0.5 text-sm text-muted">PNG, JPG, or WebP up to 2 MB; SVG is not accepted. Images are re-encoded and resized on the server. Uploads apply immediately.</p>
      </div>
      <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {SLOTS.map((item) => (
          <AssetCard key={item.slot} {...item} url={assets?.[item.slot]} />
        ))}
      </ul>
    </div>
  )
}
