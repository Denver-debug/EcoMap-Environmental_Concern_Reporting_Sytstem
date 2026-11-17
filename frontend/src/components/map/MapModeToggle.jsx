import clsx from 'clsx'
import { Flame, MapPin } from 'lucide-react'

const MODES = [
  { value: 'markers', label: 'Markers', icon: MapPin },
  { value: 'risk', label: 'Risk heatmap', icon: Flame },
]

/** Report markers or the environmental risk grid. */
export function MapModeToggle({ value, onChange, className }) {
  return (
    <div role="radiogroup" aria-label="Map view" className={clsx('inline-flex rounded-lg bg-canvas p-0.5 text-xs font-semibold ring-1 ring-line', className)}>
      {MODES.map((mode) => (
        <button
          key={mode.value}
          type="button"
          role="radio"
          aria-checked={value === mode.value}
          onClick={() => onChange(mode.value)}
          className={clsx('inline-flex min-h-8 items-center gap-1.5 rounded-md px-3', value === mode.value ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink')}
        >
          <mode.icon aria-hidden="true" className="size-3.5" />
          {mode.label}
        </button>
      ))}
    </div>
  )
}
