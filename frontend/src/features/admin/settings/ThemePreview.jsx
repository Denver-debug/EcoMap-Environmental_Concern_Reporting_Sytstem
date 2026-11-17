import { CircleCheck, Expand, Layers, Plus, TriangleAlert } from 'lucide-react'
import { useMemo } from 'react'
import { useSettings } from '../../../hooks/useSettings'
import { themeCss } from '../../../lib/theme'

/** One mode of the preview: a complete palette scoped to this pane only. */
function Pane({ theme, mode }) {
  const { branding } = useSettings()
  const scope = `.theme-preview-${mode}`
  const css = useMemo(() => themeCss(theme, { scope, mode }), [theme, scope, mode])

  return (
    <div data-theme={mode} className={`theme-preview-${mode} overflow-hidden rounded-xl bg-canvas text-ink ring-1 ring-line`} style={{ colorScheme: mode }}>
      <style>{css}</style>
      <div className="flex items-center justify-between bg-nav px-3 py-2.5 text-sm font-semibold text-white">
        <span className="truncate">{branding.short_name}</span>
        <span className="rounded-md bg-white/15 px-2 py-0.5 text-xs">Navigation</span>
      </div>
      <div className="space-y-3 p-3">
        <div className="rounded-xl border border-line bg-surface p-3 shadow-[var(--shadow-card)]">
          <p className="text-xs font-semibold tracking-wide text-brand-700 uppercase">Card</p>
          <p className="mt-1 text-sm font-semibold text-ink">Illegal dumping near the creek</p>
          <p className="text-xs text-muted">Secondary text · 2 hours ago</p>
          <a href="#preview" onClick={(event) => event.preventDefault()} className="mt-1 inline-block text-xs font-semibold text-link underline">
            A link
          </a>
          <div className="mt-2 flex flex-wrap gap-1.5 text-[11px] font-semibold">
            <span className="rounded-full bg-attention-50 px-2 py-0.5 text-attention-700 ring-1 ring-attention-100">Under verification</span>
            <span className="rounded-full bg-success-100 px-2 py-0.5 text-success-800 ring-1 ring-success-200">Resolved</span>
            <span className="rounded-full bg-danger-50 px-2 py-0.5 text-danger-700 ring-1 ring-danger-100">Rejected</span>
          </div>
        </div>

        <label className="block text-xs font-medium text-ink">
          Form field
          <input readOnly value="Roadside drainage" className="mt-1 block h-9 w-full rounded-lg border border-line-strong bg-surface px-2.5 text-sm text-ink" />
        </label>

        <div className="flex flex-wrap gap-2">
          <button type="button" tabIndex={-1} className="inline-flex min-h-9 items-center gap-1.5 rounded-xl bg-primary px-3 text-sm font-semibold text-on-primary">
            <Plus aria-hidden="true" className="size-4" />
            Primary
          </button>
          <button type="button" tabIndex={-1} className="min-h-9 rounded-xl bg-surface px-3 text-sm font-semibold text-brand-700 ring-1 ring-line-strong ring-inset">
            Secondary
          </button>
          <button type="button" tabIndex={-1} className="min-h-9 rounded-xl bg-danger-solid px-3 text-sm font-semibold text-white">
            Danger
          </button>
        </div>

        <div className="flex items-start gap-2 rounded-lg border border-success-200 bg-success-50 px-2.5 py-2 text-xs text-success-800">
          <CircleCheck aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
          Saved successfully.
        </div>
        <div className="flex items-start gap-2 rounded-lg border border-attention-100 bg-attention-50 px-2.5 py-2 text-xs text-attention-700">
          <TriangleAlert aria-hidden="true" className="mt-0.5 size-3.5 shrink-0" />
          Needs your attention.
        </div>

        <div className="relative h-20 overflow-hidden rounded-lg bg-map-bg ring-1 ring-line">
          <div className="absolute top-2 left-2 flex flex-col overflow-hidden rounded-md border border-line-strong bg-surface text-ink-soft">
            <span className="flex size-6 items-center justify-center border-b border-line text-sm">+</span>
            <span className="flex size-6 items-center justify-center text-sm">−</span>
          </div>
          <div className="absolute top-2 right-2 flex gap-1">
            <span className="inline-flex size-7 items-center justify-center rounded-md bg-surface text-ink-soft ring-1 ring-line-strong">
              <Layers aria-hidden="true" className="size-3.5" />
            </span>
            <span className="inline-flex size-7 items-center justify-center rounded-md bg-surface text-ink-soft ring-1 ring-line-strong">
              <Expand aria-hidden="true" className="size-3.5" />
            </span>
          </div>
          <span className="absolute bottom-1.5 left-2 rounded bg-surface/90 px-1.5 py-0.5 text-[10px] text-muted">Map controls</span>
        </div>
      </div>
    </div>
  )
}

/**
 * Live preview of unsaved colours in light and dark mode. Only this
 * preview changes until the theme is saved.
 */
export function ThemePreview({ theme }) {
  return (
    <div aria-label="Theme preview" role="group" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
      <div className="min-w-0 space-y-1.5">
        <p className="text-xs font-semibold text-muted">Light mode</p>
        <Pane theme={theme} mode="light" />
      </div>
      <div className="min-w-0 space-y-1.5">
        <p className="text-xs font-semibold text-muted">Dark mode</p>
        <Pane theme={theme} mode="dark" />
      </div>
    </div>
  )
}
