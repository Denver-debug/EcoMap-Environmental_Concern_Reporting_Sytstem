import clsx from 'clsx'
import { LoaderCircle } from 'lucide-react'
import { Link } from 'react-router'

const VARIANTS = {
  primary: 'bg-brand-600 text-white shadow-sm hover:bg-brand-700 active:bg-brand-800',
  secondary: 'bg-white text-brand-700 ring-1 ring-line-strong ring-inset hover:bg-brand-50',
  ghost: 'text-ink-soft hover:bg-canvas hover:text-ink',
  danger: 'bg-danger-600 text-white shadow-sm hover:bg-danger-700',
  'danger-outline': 'bg-white text-danger-700 ring-1 ring-danger-100 ring-inset hover:bg-danger-50',
  dark: 'bg-forest-900 text-white hover:bg-forest-800',
  light: 'bg-white/10 text-white ring-1 ring-white/25 ring-inset hover:bg-white/15',
}

const SIZES = {
  sm: 'min-h-9 px-3 text-sm gap-1.5',
  md: 'min-h-11 px-4 text-sm gap-2',
  lg: 'min-h-12 px-5 text-base gap-2',
}

export function Button({
  variant = 'primary',
  size = 'md',
  to,
  href,
  loading = false,
  icon: Icon,
  iconRight: IconRight,
  className,
  children,
  disabled,
  type = 'button',
  ...props
}) {
  const classes = clsx(
    'inline-flex items-center justify-center rounded-lg text-center font-semibold transition-colors select-none disabled:cursor-not-allowed disabled:opacity-60',
    VARIANTS[variant],
    SIZES[size],
    className,
  )

  const content = (
    <>
      {loading ? (
        <LoaderCircle aria-hidden="true" className="size-4 shrink-0 animate-spin" />
      ) : (
        Icon && <Icon aria-hidden="true" className="size-4 shrink-0" />
      )}
      {children}
      {IconRight && !loading && <IconRight aria-hidden="true" className="size-4 shrink-0" />}
    </>
  )

  if (to) {
    return (
      <Link to={to} className={classes} {...props}>
        {content}
      </Link>
    )
  }

  if (href) {
    return (
      <a href={href} className={classes} {...props}>
        {content}
      </a>
    )
  }

  return (
    <button type={type} className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
      {content}
    </button>
  )
}

export function IconButton({ icon: Icon, label, className, variant = 'ghost', ...props }) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      className={clsx(
        'inline-flex size-10 shrink-0 items-center justify-center rounded-lg transition-colors disabled:opacity-50',
        variant === 'ghost' && 'text-ink-soft hover:bg-canvas hover:text-ink',
        variant === 'light' && 'text-white/90 hover:bg-white/10 hover:text-white',
        className,
      )}
      {...props}
    >
      <Icon aria-hidden="true" className="size-5" />
    </button>
  )
}
