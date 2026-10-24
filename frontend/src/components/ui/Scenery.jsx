import clsx from 'clsx'
import { useId } from 'react'

/**
 * Decorative landscape for bright surfaces: a turning sun, rolling hills,
 * a few trees, and the sea. Purely ornamental; sized by its container.
 * Pass sun={false} where the sun would sit behind content.
 */
export function Scenery({ className, sun = true }) {
  const shine = `shine${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`

  return (
    <svg viewBox="0 0 320 200" preserveAspectRatio="xMaxYMax slice" aria-hidden="true" className={clsx('pointer-events-none', className)}>
      {sun && (
        <>
          <g className="origin-[240px_62px] animate-spin-slow">
            {Array.from({ length: 12 }, (_, index) => (
              <rect key={index} x="238" y="10" width="4" height="14" rx="2" fill="#ffe58a" opacity="0.7" transform={`rotate(${index * 30} 240 62)`} />
            ))}
          </g>
          <circle cx="240" cy="62" r="30" fill="#ffd44d" />
          <circle cx="240" cy="62" r="30" fill={`url(#${shine})`} />
          <defs>
            <radialGradient id={shine} cx="0.35" cy="0.35" r="0.7">
              <stop offset="0" stopColor="#fffbea" stopOpacity="0.9" />
              <stop offset="1" stopColor="#fffbea" stopOpacity="0" />
            </radialGradient>
          </defs>
        </>
      )}
      <path d="M0 150 C60 112 120 120 170 138 S270 112 320 124 V200 H0Z" fill="#ffffff" opacity="0.14" />
      <path d="M40 200 C90 150 150 146 210 160 S300 150 320 156 V200Z" fill="#ffffff" opacity="0.2" />
      <g fill="#ffffff" opacity="0.38">
        <path d="M118 140 l9 -22 l9 22 Z" />
        <path d="M134 142 l7 -17 l7 17 Z" />
        <path d="M284 128 l8 -19 l8 19 Z" />
      </g>
      <g fill="none" stroke="#ffffff" strokeLinecap="round" strokeWidth="3" opacity="0.4">
        <path d="M150 186 q10 -6 20 0 t20 0 t20 0" />
        <path d="M230 176 q10 -6 20 0 t20 0 t20 0" />
      </g>
    </svg>
  )
}
