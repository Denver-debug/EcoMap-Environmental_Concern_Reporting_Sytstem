import clsx from 'clsx'
import { ChevronDown } from 'lucide-react'
import { useId } from 'react'

const CONTROL =
  'block w-full min-w-0 rounded-lg border bg-white text-sm text-ink placeholder:text-faint transition-colors focus:border-brand-500 focus:ring-3 focus:ring-brand-100 focus:outline-none disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted'

function borderFor(error) {
  return error ? 'border-danger-600' : 'border-line-strong'
}

export function Field({ id, label, required, hint, error, children, className }) {
  return (
    <div className={clsx('min-w-0 space-y-1.5', className)}>
      {label && (
        <label htmlFor={id} className="block text-sm font-medium text-ink">
          {label}
          {required && (
            <span className="text-danger-600" aria-hidden="true">
              {' '}
              *
            </span>
          )}
        </label>
      )}
      {children}
      {error ? (
        <p id={`${id}-error`} className="text-xs leading-5 font-medium text-danger-700">
          {error}
        </p>
      ) : (
        hint && (
          <p id={`${id}-hint`} className="text-xs leading-5 text-muted">
            {hint}
          </p>
        )
      )}
    </div>
  )
}

function describedBy(id, error, hint) {
  if (error) return `${id}-error`
  if (hint) return `${id}-hint`
  return undefined
}

export function TextField({ label, error, hint, required, className, inputClassName, id: providedId, ...props }) {
  const generated = useId()
  const id = providedId ?? generated

  return (
    <Field id={id} label={label} error={error} hint={hint} required={required} className={className}>
      <input
        id={id}
        required={required}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy(id, error, hint)}
        className={clsx(CONTROL, borderFor(error), 'h-11 px-3', inputClassName)}
        {...props}
      />
    </Field>
  )
}

export function SelectField({ label, error, hint, required, className, options = [], placeholder, id: providedId, children, ...props }) {
  const generated = useId()
  const id = providedId ?? generated

  return (
    <Field id={id} label={label} error={error} hint={hint} required={required} className={className}>
      <div className="relative">
        <select
          id={id}
          required={required}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, error, hint)}
          className={clsx(CONTROL, borderFor(error), 'h-11 appearance-none pr-9 pl-3')}
          {...props}
        >
          {placeholder !== undefined && <option value="">{placeholder}</option>}
          {options.map((option) => (
            <option key={option.value} value={option.value} disabled={option.disabled}>
              {option.label}
            </option>
          ))}
          {children}
        </select>
        <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted" />
      </div>
    </Field>
  )
}

export function TextareaField({ label, error, hint, required, className, rows = 4, id: providedId, ...props }) {
  const generated = useId()
  const id = providedId ?? generated

  return (
    <Field id={id} label={label} error={error} hint={hint} required={required} className={className}>
      <textarea
        id={id}
        rows={rows}
        required={required}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy(id, error, hint)}
        className={clsx(CONTROL, borderFor(error), 'resize-y px-3 py-2.5 leading-6')}
        {...props}
      />
    </Field>
  )
}

export function Checkbox({ label, description, error, className, id: providedId, ...props }) {
  const generated = useId()
  const id = providedId ?? generated

  return (
    <div className={clsx('min-w-0', className)}>
      <label htmlFor={id} className="flex cursor-pointer items-start gap-3 py-1">
        <input
          id={id}
          type="checkbox"
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? `${id}-error` : undefined}
          className="mt-0.5 size-5 shrink-0 rounded border-line-strong accent-brand-600"
          {...props}
        />
        <span className="min-w-0 text-sm leading-5 text-ink">
          {label}
          {description && <span className="mt-0.5 block text-xs text-muted">{description}</span>}
        </span>
      </label>
      {error && (
        <p id={`${id}-error`} className="mt-1 text-xs font-medium text-danger-700">
          {error}
        </p>
      )}
    </div>
  )
}

/** Compact select for filter bars. */
export function FilterSelect({ label, options, className, ...props }) {
  const id = useId()

  return (
    <div className={clsx('min-w-0', className)}>
      <label htmlFor={id} className="mb-1 block text-xs font-medium text-muted">
        {label}
      </label>
      <div className="relative">
        <select id={id} className={clsx(CONTROL, 'h-10 appearance-none border-line-strong pr-8 pl-3')} {...props}>
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
        <ChevronDown aria-hidden="true" className="pointer-events-none absolute top-1/2 right-2.5 size-4 -translate-y-1/2 text-muted" />
      </div>
    </div>
  )
}
