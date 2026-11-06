import clsx from 'clsx'
import { HEAT_GRADIENT } from '../../lib/heat'
import { RISK_COLORS } from '../../lib/mapColors'
import { RISK_LEVELS } from '../../lib/riskGrid'

/** "below 2", "2+", from the level minimums the API sends. */
function thresholdText(levels, index) {
  const next = levels[index + 1]
  if (index === 0) return next ? `below ${next.min}` : ''
  return `${levels[index].min}+`
}

/**
 * The risk colour scale: a continuous bar for the heat view, four steps
 * for the grid, with each level named under it (colour is never the only
 * cue).
 */
export function RiskScale({ levels, variant = 'heat', className }) {
  const items = levels?.length ? levels : RISK_LEVELS.map((key) => ({ key, label: key[0].toUpperCase() + key.slice(1), min: null }))

  return (
    <div className={clsx('space-y-1', className)}>
      <div
        aria-hidden="true"
        className="h-2.5 rounded-full ring-1 ring-black/10"
        style={{
          background:
            variant === 'heat'
              ? HEAT_GRADIENT
              : `linear-gradient(to right, ${items.map((level, index) => `${RISK_COLORS[level.key]} ${(index / items.length) * 100}% ${((index + 1) / items.length) * 100}%`).join(', ')})`,
        }}
      />
      <ul aria-label="Risk levels" className="grid grid-cols-4 gap-1 text-[11px] leading-4 font-semibold text-ink-soft">
        {items.map((level, index) => (
          <li key={level.key} className={clsx(index === items.length - 1 && 'text-right', index > 0 && index < items.length - 1 && 'text-center')}>
            {level.label} {level.min !== null && <span className="font-medium text-faint">{thresholdText(items, index)}</span>}
          </li>
        ))}
      </ul>
    </div>
  )
}

const STYLES = [
  ['heat', 'Heat'],
  ['grid', 'Grid'],
]

/** Smooth heat glow or square cells. */
export function RiskStyleToggle({ value, onChange }) {
  return (
    <div role="radiogroup" aria-label="Risk map style" className="inline-flex rounded-lg bg-canvas p-0.5 text-xs font-semibold ring-1 ring-line">
      {STYLES.map(([style, label]) => (
        <button
          key={style}
          type="button"
          role="radio"
          aria-checked={value === style}
          onClick={() => onChange(style)}
          className={clsx('min-h-8 rounded-md px-3', value === style ? 'bg-surface text-brand-700 shadow-sm' : 'text-muted hover:text-ink')}
        >
          {label}
        </button>
      ))}
    </div>
  )
}
