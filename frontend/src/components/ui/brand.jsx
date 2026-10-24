import clsx from 'clsx'
import { useId } from 'react'
import { initials } from '../../lib/format'

/** Leaf-shaped pin under a morning sun. Gradient ids are unique per instance. */
export function LogoMark({ className, tone = 'dark' }) {
  const id = `logo${useId().replace(/[^a-zA-Z0-9_-]/g, '')}`
  const light = tone === 'light'

  return (
    <svg viewBox="0 0 32 32" aria-hidden="true" className={clsx('shrink-0', className)}>
      <defs>
        <linearGradient id={id} x1="6" y1="4" x2="26" y2="30" gradientUnits="userSpaceOnUse">
          <stop offset="0" stopColor={light ? '#a7f0cd' : '#10a56f'} />
          <stop offset="1" stopColor={light ? '#5fe3cf' : '#0b7f78'} />
        </linearGradient>
      </defs>
      <circle cx="24.5" cy="7.5" r="3.6" fill="#ffc021" />
      <path d="M16 3.5c-5.6 3.3-9 7.9-9 12.6a9 9 0 0 0 18 0c0-4.7-3.4-9.3-9-12.6Z" fill={`url(#${id})`} />
      <path
        d="M16 11v15.5M16 17.5l-4-3.2M16 21.5l4-3.2"
        fill="none"
        stroke={light ? '#063d33' : '#ffffff'}
        strokeWidth="1.8"
        strokeLinecap="round"
      />
    </svg>
  )
}

export function Logo({ tone = 'dark', showTagline = true, className }) {
  const light = tone === 'light'

  return (
    <span className={clsx('inline-flex min-w-0 items-center gap-2', className)}>
      <LogoMark tone={tone} className="size-8 transition-transform duration-300 group-hover:-rotate-8 group-hover:scale-110" />
      <span className="min-w-0 leading-none">
        <span className="block font-display text-xl font-extrabold tracking-tight">
          <span className={light ? 'text-white' : 'text-forest-900'}>Eco</span>
          <span className={light ? 'text-brand-300' : 'text-brand-600'}>Map</span>
        </span>
        {showTagline && (
          <span className={clsx('mt-1 text-[11px] font-medium', showTagline === 'sm' ? 'hidden sm:block' : 'block', light ? 'text-white/75' : 'text-muted')}>
            Report. Respond. Restore.
          </span>
        )}
      </span>
    </span>
  )
}

export function Avatar({ name, size = 'md', className }) {
  return (
    <span
      aria-hidden="true"
      className={clsx(
        'inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-100 to-lagoon-100 font-semibold text-brand-800 ring-2 ring-white',
        size === 'sm' && 'size-8 text-xs',
        size === 'md' && 'size-10 text-sm',
        size === 'lg' && 'size-14 text-lg',
        className,
      )}
    >
      {initials(name)}
    </span>
  )
}
