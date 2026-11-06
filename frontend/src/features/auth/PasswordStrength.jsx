import clsx from 'clsx'
import { Check } from 'lucide-react'

const PASSWORD_RULES = [
  { label: '8+ characters', test: (value) => value.length >= 8 },
  { label: 'Mixed case', test: (value) => /[a-z]/.test(value) && /[A-Z]/.test(value) },
  { label: 'A number', test: (value) => /\d/.test(value) },
  { label: 'A symbol', test: (value) => /[^A-Za-z0-9]/.test(value) },
]

const STRENGTH = [
  { label: 'Too short', bar: 'bg-danger-solid', text: 'text-danger-700' },
  { label: 'Weak', bar: 'bg-coral-500', text: 'text-danger-600' },
  { label: 'Fair', bar: 'bg-sun-500', text: 'text-sun-800' },
  { label: 'Good', bar: 'bg-lagoon-500', text: 'text-lagoon-700' },
  { label: 'Strong', bar: 'bg-brand-500', text: 'text-brand-700' },
]

/** Live hints while choosing a password; the API applies the real rules. */
export function PasswordStrength({ value }) {
  const passed = PASSWORD_RULES.map((rule) => rule.test(value))
  const level = value.length < 8 ? 0 : Math.min(4, passed.filter(Boolean).length + (value.length >= 12 ? 1 : 0))
  const strength = STRENGTH[level]

  return (
    <div className="space-y-2.5 rounded-xl bg-canvas-raised p-3 ring-1 ring-line">
      <div className="flex items-center gap-3">
        <div aria-hidden="true" className="grid flex-1 grid-cols-4 gap-1.5">
          {[1, 2, 3, 4].map((bar) => (
            <span key={bar} className={clsx('h-1.5 rounded-full transition-colors duration-300', value && bar <= Math.max(level, 1) ? strength.bar : 'bg-line')} />
          ))}
        </div>
        <p aria-live="polite" className={clsx('w-16 text-right text-xs font-semibold', value ? strength.text : 'text-faint')}>
          <span className="sr-only">Password strength: </span>
          {value ? strength.label : 'Strength'}
        </p>
      </div>
      <ul className="grid grid-cols-2 gap-x-3 gap-y-1">
        {PASSWORD_RULES.map((rule, index) => (
          <li key={rule.label} className={clsx('flex items-center gap-1.5 text-xs transition-colors', passed[index] ? 'text-brand-700' : 'text-muted')}>
            <span
              aria-hidden="true"
              className={clsx(
                'inline-flex size-4 shrink-0 items-center justify-center rounded-full transition-[background-color,color,transform] duration-300',
                passed[index] ? 'scale-100 bg-brand-500 text-white' : 'scale-90 bg-line text-transparent',
              )}
            >
              <Check className="size-3" strokeWidth={3} />
            </span>
            <span className="sr-only">{passed[index] ? 'Done: ' : 'Not yet: '}</span>
            {rule.label}
          </li>
        ))}
      </ul>
    </div>
  )
}
