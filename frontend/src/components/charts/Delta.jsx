import clsx from 'clsx'
import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react'
import { formatNumber, formatPercent } from '../../lib/format'

const TONES = {
  good: 'text-success-700',
  bad: 'text-attention-700',
  neutral: 'text-muted',
}

/**
 * Change from `previous` to `current`, as an arrow, the signed difference,
 * and the relative change when there is a base to compare with. `better`
 * says which direction is good ('up', 'down', or null for neither); the
 * direction is always spelled out, so the tone is never the only signal.
 */
export function Delta({ current, previous, better = null, suffix = '', className }) {
  const change = current - previous
  const direction = change > 0 ? 'up' : change < 0 ? 'down' : 'flat'
  const tone = direction === 'flat' || !better ? 'neutral' : direction === better ? 'good' : 'bad'
  const Icon = direction === 'up' ? ArrowUpRight : direction === 'down' ? ArrowDownRight : Minus
  const relative = previous > 0 && change !== 0 ? ` (${change > 0 ? '+' : '−'}${formatPercent(Math.abs(change / previous) * 100)})` : ''

  return (
    <span className={clsx('inline-flex items-center gap-1 text-xs font-semibold', TONES[tone], className)}>
      <Icon aria-hidden="true" className="size-3.5 shrink-0" />
      <span className="tabular">
        {direction === 'flat' ? 'No change' : `${change > 0 ? '+' : '−'}${formatNumber(Math.abs(change))}${relative}`}
        {suffix}
      </span>
    </span>
  )
}
