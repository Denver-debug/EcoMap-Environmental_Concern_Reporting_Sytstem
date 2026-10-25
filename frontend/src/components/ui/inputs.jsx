import clsx from 'clsx'
import { ArrowBigUp, ChevronDown, Eye, EyeOff, LockKeyhole } from 'lucide-react'
import { useId, useState } from 'react'

const CONTROL =
  'block w-full min-w-0 rounded-lg border bg-surface text-sm text-ink placeholder:text-faint transition-colors focus:border-brand-500 focus:ring-3 focus:ring-brand-100 focus:outline-none disabled:cursor-not-allowed disabled:bg-canvas disabled:text-muted'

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

/** Leading icon; placed after its control so it can follow the control's focus and error state. */
function ControlIcon({ icon: Icon }) {
  return (
    <Icon
      aria-hidden="true"
      className="pointer-events-none absolute top-1/2 left-3 size-4.5 -translate-y-1/2 text-faint transition-colors peer-focus:text-brand-600 peer-aria-invalid:text-danger-600"
    />
  )
}

export function TextField({ label, error, hint, required, className, inputClassName, icon, trailing, id: providedId, ...props }) {
  const generated = useId()
  const id = providedId ?? generated

  const input = (
    <input
      id={id}
      required={required}
      aria-invalid={error ? true : undefined}
      aria-describedby={describedBy(id, error, hint)}
      className={clsx(CONTROL, borderFor(error), 'peer h-11 px-3', icon && 'pl-10', trailing && 'pr-12', inputClassName)}
      {...props}
    />
  )

  return (
    <Field id={id} label={label} error={error} hint={hint} required={required} className={className}>
      {icon || trailing ? (
        <div className="relative">
          {input}
          {icon && <ControlIcon icon={icon} />}
          {trailing && <div className="absolute inset-y-0 right-1 flex items-center">{trailing}</div>}
        </div>
      ) : (
        input
      )}
    </Field>
  )
}

/**
 * Password input with a show/hide toggle. A Caps Lock warning takes the
 * place of the hint while it applies.
 */
export function PasswordField({ hint, icon = LockKeyhole, onKeyDown, onKeyUp, onBlur, ...props }) {
  const [visible, setVisible] = useState(false)
  const [capsLock, setCapsLock] = useState(false)
  const checkCapsLock = (event) => setCapsLock(event.getModifierState?.('CapsLock') ?? false)

  return (
    <TextField
      {...props}
      type={visible ? 'text' : 'password'}
      icon={icon}
      hint={
        capsLock ? (
          <span className="inline-flex items-center gap-1 font-semibold text-attention-700">
            <ArrowBigUp aria-hidden="true" className="size-3.5" />
            Caps Lock is on
          </span>
        ) : (
          hint
        )
      }
      onKeyDown={(event) => {
        checkCapsLock(event)
        onKeyDown?.(event)
      }}
      onKeyUp={(event) => {
        checkCapsLock(event)
        onKeyUp?.(event)
      }}
      onBlur={(event) => {
        setCapsLock(false)
        onBlur?.(event)
      }}
      trailing={
        <button
          type="button"
          onClick={() => setVisible((current) => !current)}
          aria-label="Show password"
          aria-pressed={visible}
          title={visible ? 'Hide password' : 'Show password'}
          className="inline-flex size-9 items-center justify-center rounded-lg text-muted transition-colors hover:bg-brand-50 hover:text-brand-700"
        >
          {visible ? <EyeOff aria-hidden="true" className="size-4.5" /> : <Eye aria-hidden="true" className="size-4.5" />}
        </button>
      }
    />
  )
}

export function SelectField({ label, error, hint, required, className, options = [], placeholder, icon, id: providedId, children, ...props }) {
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
          className={clsx(CONTROL, borderFor(error), 'peer h-11 appearance-none pr-9', icon ? 'pl-10' : 'pl-3')}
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
        {icon && <ControlIcon icon={icon} />}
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
          className="mt-0.5 size-5 shrink-0 rounded border-line-strong accent-primary"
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

const HEX_COLOR = /^#[0-9a-f]{6}$/i

/**
 * A colour: native picker plus a typed #RRGGBB value. With allowEmpty,
 * clearing it means "use the default" (shown as defaultColor).
 */
export function ColorField({ label, value, onChange, error, hint, defaultColor = '#05825a', allowEmpty = true, className, children }) {
  const id = useId()
  const [draft, setDraft] = useState(value ?? '')
  const [shown, setShown] = useState(value)

  // Follow outside changes (reset, cancel) without clobbering typing.
  if (value !== shown) {
    setShown(value)
    setDraft(value ?? '')
  }

  function type(text) {
    setDraft(text)
    const trimmed = text.trim()
    if (trimmed === '' && allowEmpty) onChange(null)
    else if (HEX_COLOR.test(trimmed)) onChange(trimmed.toLowerCase())
    else if (/^[0-9a-f]{6}$/i.test(trimmed)) onChange(`#${trimmed.toLowerCase()}`)
  }

  return (
    <Field id={id} label={label} error={error} hint={hint} className={className}>
      <div className="flex items-center gap-2">
        <input
          type="color"
          aria-label={`${label} picker`}
          value={value ?? defaultColor}
          onChange={(event) => onChange(event.target.value.toLowerCase())}
          className="h-11 w-12 shrink-0 cursor-pointer rounded-lg border border-line-strong bg-surface p-1"
        />
        <input
          id={id}
          type="text"
          spellCheck={false}
          autoComplete="off"
          maxLength={7}
          placeholder={allowEmpty ? `Default (${defaultColor})` : '#RRGGBB'}
          value={draft}
          onChange={(event) => type(event.target.value)}
          onBlur={() => setDraft(value ?? '')}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, error, hint)}
          className={clsx(CONTROL, borderFor(error), 'h-11 px-3 font-mono uppercase placeholder:normal-case')}
        />
        {allowEmpty && value && (
          <button type="button" onClick={() => onChange(null)} className="min-h-11 shrink-0 rounded-lg px-2 text-xs font-semibold text-muted hover:bg-canvas hover:text-ink">
            Default
          </button>
        )}
        {children}
      </div>
    </Field>
  )
}
