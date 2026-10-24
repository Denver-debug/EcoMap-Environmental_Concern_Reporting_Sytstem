import clsx from 'clsx'
import { initials } from '../../lib/format'

export function LogoMark({ className }) {
  return (
    <svg viewBox="0 0 32 32" aria-hidden="true" className={clsx('shrink-0', className)}>
      <path d="M16 3.5c-5.6 3.3-9 7.9-9 12.6a9 9 0 0 0 18 0c0-4.7-3.4-9.3-9-12.6Z" fill="currentColor" opacity="0.22" />
      <path d="M16 5.5c-4.9 3-7.8 7-7.8 10.8a7.8 7.8 0 0 0 15.6 0c0-3.8-2.9-7.8-7.8-10.8Z" fill="none" stroke="currentColor" strokeWidth="1.8" />
      <path d="M16 11v15.5M16 17.5l-4-3.2M16 21.5l4-3.2" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" />
    </svg>
  )
}

export function Logo({ tone = 'dark', showTagline = true, className }) {
  return (
    <span className={clsx('inline-flex min-w-0 items-center gap-2', className)}>
      <LogoMark className={clsx('size-8', tone === 'light' ? 'text-brand-200' : 'text-brand-600')} />
      <span className="min-w-0 leading-none">
        <span className={clsx('block text-xl font-bold tracking-tight', tone === 'light' ? 'text-white' : 'text-forest-900')}>EcoMap</span>
        {showTagline && (
          <span className={clsx('mt-1 block text-[11px] font-medium', tone === 'light' ? 'text-white/70' : 'text-muted')}>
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
        'inline-flex shrink-0 items-center justify-center rounded-full bg-brand-100 font-semibold text-brand-800',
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
