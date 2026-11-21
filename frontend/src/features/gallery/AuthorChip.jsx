import clsx from 'clsx'
import { Landmark, ShieldCheck } from 'lucide-react'
import { DynamicIcon } from '../../components/ui/DynamicIcon'

function initials(name = '') {
  return (
    name
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0])
      .join('')
      .toUpperCase() || '?'
  )
}

/**
 * Who posted: a resident by public name, a barangay, or the MENRO office,
 * with the author's eco level and most recent badges. `size="lg"` shows the
 * badge names too.
 */
export function AuthorChip({ author, size = 'sm', className }) {
  if (!author) return null
  const type = author.type?.value
  const large = size === 'lg'

  return (
    <div className={clsx('flex min-w-0 items-center gap-2.5', className)}>
      <span
        aria-hidden="true"
        className={clsx(
          'palette-light inline-flex shrink-0 items-center justify-center rounded-full font-bold ring-2 ring-surface',
          large ? 'size-11 text-sm' : 'size-8 text-[11px]',
          type === 'menro' ? 'bg-nav text-white' : type === 'barangay' ? 'bg-gradient-to-br from-water-300 to-lagoon-500 text-white' : 'bg-gradient-to-br from-brand-200 to-lagoon-300 text-brand-900',
        )}
      >
        {type === 'menro' ? <ShieldCheck className={large ? 'size-5' : 'size-4'} /> : type === 'barangay' ? <Landmark className={large ? 'size-5' : 'size-4'} /> : initials(author.name)}
      </span>
      <span className="min-w-0">
        <span className={clsx('block truncate font-semibold text-ink', large ? 'text-base' : 'text-sm')}>
          {author.name}
          {author.is_me && <span className="ml-1 text-xs font-medium text-brand-700">(you)</span>}
        </span>
        <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1 text-xs text-muted">
          {author.posted_by && <span className="truncate">by {author.posted_by}</span>}
          {type === 'menro' && <span>MENRO office</span>}
          {author.level && (
            <span className="palette-light inline-flex items-center rounded-full bg-brand-50 px-1.5 py-px font-semibold whitespace-nowrap text-brand-800 ring-1 ring-brand-200">
              Lv {author.level.level} · {author.level.name}
            </span>
          )}
          {author.badges?.length > 0 && (
            <span className="inline-flex items-center gap-1" aria-label={`Badges: ${author.badges.map((badge) => badge.name).join(', ')}`}>
              {author.badges.map((badge) => (
                <span
                  key={badge.id}
                  title={badge.name}
                  className={clsx(
                    'palette-light inline-flex items-center gap-1 rounded-full bg-gradient-to-br from-sun-100 to-sun-300 text-sun-900 ring-1 ring-sun-200',
                    large ? 'py-0.5 pr-2 pl-1' : 'size-5 justify-center',
                  )}
                >
                  <DynamicIcon name={badge.icon} className="size-3" />
                  {large && <span className="text-[11px] font-semibold">{badge.name}</span>}
                </span>
              ))}
            </span>
          )}
        </span>
      </span>
    </div>
  )
}
