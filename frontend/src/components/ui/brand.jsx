import clsx from 'clsx'
import { Mail, Phone } from 'lucide-react'
import { useId } from 'react'
import { useSettings } from '../../hooks/useSettings'
import { apiUrl } from '../../lib/api'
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

/** "EcoMap" keeps its two-tone wordmark; any other name is set in one colour. */
function Wordmark({ name, light }) {
  if (name === 'EcoMap') {
    return (
      <>
        <span className={light ? 'text-white' : 'text-forest-900'}>Eco</span>
        <span className={light ? 'text-brand-300' : 'text-brand-600'}>Map</span>
      </>
    )
  }
  return <span className={light ? 'text-white' : 'text-forest-900'}>{name}</span>
}

/**
 * The system logo and name. An uploaded logo for the slot (sidebar, sign-in
 * page) is used when present, then the primary logo, then the built-in mark.
 */
export function Logo({ tone = 'dark', showTagline = true, slot = 'primary_logo', className }) {
  const { branding } = useSettings()
  const light = tone === 'light'
  const asset = branding.assets?.[slot] ?? branding.assets?.primary_logo

  return (
    <span className={clsx('inline-flex min-w-0 items-center gap-2', className)}>
      {asset ? (
        <img src={apiUrl(asset)} alt="" className="h-9 w-auto max-w-[8rem] shrink-0 object-contain" />
      ) : (
        <LogoMark tone={tone} className="size-8 transition-transform duration-300 group-hover:-rotate-8 group-hover:scale-110" />
      )}
      <span className="min-w-0 leading-none">
        <span className="block truncate font-display text-xl font-extrabold tracking-tight">
          <Wordmark name={branding.name} light={light} />
        </span>
        {showTagline && branding.tagline && (
          <span className={clsx('mt-1 truncate text-[11px] font-medium', showTagline === 'sm' ? 'hidden sm:block' : 'block', light ? 'text-white/75' : 'text-muted')}>
            {branding.tagline}
          </span>
        )}
      </span>
    </span>
  )
}

/**
 * Who runs this deployment: organization, partner logo, footer note, and
 * public contact details. Renders nothing until an administrator sets them.
 */
export function BrandDetails({ tone = 'dark', className }) {
  const { branding } = useSettings()
  const light = tone === 'light'
  const secondary = branding.assets?.secondary_logo
  const hasContact = branding.contact_email || branding.contact_phone

  if (!secondary && !branding.organization && !branding.footer_text && !hasContact) return null

  const link = light ? 'text-white/85 hover:text-white' : 'text-ink-soft hover:text-brand-700'

  return (
    <div className={clsx('space-y-2 text-xs leading-5', light ? 'text-white/75' : 'text-muted', className)}>
      {(secondary || branding.organization) && (
        <div className="flex items-center gap-2.5">
          {secondary && <img src={apiUrl(secondary)} alt={branding.organization ?? ''} className="h-9 w-auto max-w-[7rem] shrink-0 object-contain" />}
          {branding.organization && <p className={clsx('font-semibold', light ? 'text-white' : 'text-ink-soft')}>{branding.organization}</p>}
        </div>
      )}
      {branding.footer_text && <p>{branding.footer_text}</p>}
      {hasContact && (
        <p className="flex flex-wrap gap-x-4 gap-y-1">
          {branding.contact_email && (
            <a href={`mailto:${branding.contact_email}`} className={clsx('inline-flex items-center gap-1.5 break-all', link)}>
              <Mail aria-hidden="true" className="size-3.5 shrink-0" />
              {branding.contact_email}
            </a>
          )}
          {branding.contact_phone && (
            <a href={`tel:${branding.contact_phone.replace(/[^0-9+]/g, '')}`} className={clsx('inline-flex items-center gap-1.5', link)}>
              <Phone aria-hidden="true" className="size-3.5 shrink-0" />
              {branding.contact_phone}
            </a>
          )}
        </p>
      )}
    </div>
  )
}

export function Avatar({ name, size = 'md', className }) {
  return (
    <span
      aria-hidden="true"
      className={clsx(
        'inline-flex shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-100 to-lagoon-100 font-semibold text-brand-800 ring-2 ring-surface',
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
