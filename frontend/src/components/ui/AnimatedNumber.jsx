import { useEffect, useRef, useState } from 'react'
import { formatNumber } from '../../lib/format'

const WHOLE_NUMBER = /^(\d{1,3}(,\d{3})*|\d+)$/

const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

/**
 * Counts up to a whole number ("1,250") when it first appears or changes.
 * Anything else (ranges, dashes, "+50") renders exactly as given.
 */
export function AnimatedNumber({ value, duration = 800 }) {
  const text = String(value ?? '')
  const target = WHOLE_NUMBER.test(text) ? Number(text.replaceAll(',', '')) : null
  const [shown, setShown] = useState(0)
  const current = useRef(0)

  useEffect(() => {
    if (target === null) return undefined

    const origin = current.current
    const length = reducedMotion() ? 0 : duration
    const start = performance.now()

    let frame = requestAnimationFrame(function tick(now) {
      const progress = length ? Math.min(1, (now - start) / length) : 1
      const next = Math.round(origin + (target - origin) * (1 - (1 - progress) ** 3))
      current.current = next
      setShown(next)
      if (progress < 1) frame = requestAnimationFrame(tick)
    })

    return () => cancelAnimationFrame(frame)
  }, [target, duration])

  return target === null ? text : formatNumber(shown)
}
