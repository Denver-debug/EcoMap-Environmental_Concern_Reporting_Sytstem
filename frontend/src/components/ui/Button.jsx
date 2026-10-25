import clsx from 'clsx'
import { LoaderCircle } from 'lucide-react'
import { Link } from 'react-router'

const VARIANTS = {
  primary:
    'bg-primary text-on-primary shadow-[inset_0_1px_0_rgb(255_255_255/0.18),var(--shadow-glow)] hover:bg-primary-hover active:bg-primary-active',
  secondary: 'bg-surface text-brand-700 shadow-sm ring-1 ring-line-strong ring-inset hover:bg-brand-50 hover:ring-brand-200',
  ghost: 'text-ink-soft hover:bg-brand-50 hover:text-ink',
  danger: 'bg-danger-solid text-white shadow-sm hover:bg-danger-solid-hover',
  'danger-outline': 'bg-surface text-danger-700 ring-1 ring-danger-100 ring-inset hover:bg-danger-50',
  dark: 'bg-nav text-white shadow-sm hover:bg-nav-raised',
  light: 'bg-white/10 text-white ring-1 ring-white/30 ring-inset hover:bg-white/20',
  white: 'bg-surface text-brand-700 shadow-[0_8px_20px_-10px_rgb(3_43_36/0.45)] hover:bg-brand-50',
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
    'group/button inline-flex items-center justify-center rounded-xl text-center font-semibold select-none',
    'transition-[background-color,box-shadow,color,transform] duration-150 ease-out not-disabled:hover:-translate-y-px not-disabled:active:translate-y-0 not-disabled:active:scale-[0.98]',
    'disabled:cursor-not-allowed disabled:opacity-60',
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
      {IconRight && !loading && (
        <IconRight aria-hidden="true" className="size-4 shrink-0 transition-transform duration-200 group-hover/button:translate-x-0.5" />
      )}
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
        'inline-flex size-10 shrink-0 items-center justify-center rounded-xl transition-colors disabled:opacity-50',
        variant === 'ghost' && 'text-ink-soft hover:bg-brand-50 hover:text-ink',
        variant === 'light' && 'text-white/90 hover:bg-white/10 hover:text-white',
        className,
      )}
      {...props}
    >
      <Icon aria-hidden="true" className="size-5" />
    </button>
  )
}
