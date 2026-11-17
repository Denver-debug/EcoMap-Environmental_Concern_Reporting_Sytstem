import clsx from 'clsx'
import { Check, Monitor, Moon, Sun } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { useAppearance } from '../../hooks/useAppearance'
import { useToast } from '../../hooks/useToast'

const APPEARANCE_OPTIONS = [
  { value: 'light', label: 'Light', icon: Sun, description: 'Always light' },
  { value: 'dark', label: 'Dark', icon: Moon, description: 'Always dark' },
  { value: 'system', label: 'Match device', icon: Monitor, description: 'Follow your device setting' },
]

/**
 * Header control for light, dark, or device appearance. A menu of radio
 * items: arrow keys move, Enter or Space chooses, Escape closes.
 */
export function AppearanceMenu({ tone = 'dark', className }) {
  const { preference, resolved, setPreference } = useAppearance()
  const toast = useToast()
  const [open, setOpen] = useState(false)
  const menuId = useId()
  const rootRef = useRef(null)
  const itemRefs = useRef([])
  const current = APPEARANCE_OPTIONS.find((option) => option.value === preference) ?? APPEARANCE_OPTIONS[2]
  const Icon = preference === 'system' ? (resolved === 'dark' ? Moon : Sun) : current.icon

  useEffect(() => {
    if (!open) return undefined
    const index = APPEARANCE_OPTIONS.findIndex((option) => option.value === preference)
    itemRefs.current[Math.max(0, index)]?.focus()
    const close = (event) => {
      if (!rootRef.current?.contains(event.target)) setOpen(false)
    }
    document.addEventListener('pointerdown', close)
    return () => document.removeEventListener('pointerdown', close)
  }, [open, preference])

  async function choose(value) {
    setOpen(false)
    try {
      await setPreference(value)
    } catch (error) {
      toast.error(error.message ?? 'Your appearance choice could not be saved to your account.')
    }
  }

  function onKeyDown(event) {
    const index = itemRefs.current.indexOf(document.activeElement)
    if (event.key === 'Escape') {
      setOpen(false)
      rootRef.current?.querySelector('button')?.focus()
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      const step = event.key === 'ArrowDown' ? 1 : -1
      itemRefs.current[(index + step + APPEARANCE_OPTIONS.length) % APPEARANCE_OPTIONS.length]?.focus()
    }
  }

  return (
    <div ref={rootRef} className={clsx('relative', className)} onKeyDown={onKeyDown}>
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-controls={menuId}
        aria-label={`Appearance: ${current.label}`}
        title={`Appearance: ${current.label}`}
        className={clsx(
          'inline-flex size-10 items-center justify-center rounded-xl transition-colors',
          tone === 'light' ? 'text-white/90 hover:bg-white/15 hover:text-white' : 'text-ink-soft hover:bg-brand-50 hover:text-ink',
        )}
      >
        <Icon aria-hidden="true" className="size-5" />
      </button>
      {open && (
        <div
          id={menuId}
          role="menu"
          aria-label="Appearance"
          className="absolute right-0 z-[1100] mt-2 w-56 animate-pop-in rounded-xl bg-surface p-1.5 text-ink shadow-[var(--shadow-raised)] ring-1 ring-line"
        >
          {APPEARANCE_OPTIONS.map((option, index) => (
            <button
              key={option.value}
              ref={(node) => {
                itemRefs.current[index] = node
              }}
              type="button"
              role="menuitemradio"
              aria-checked={preference === option.value}
              onClick={() => choose(option.value)}
              className="flex w-full min-h-11 items-center gap-3 rounded-lg px-2.5 text-left text-sm hover:bg-canvas-raised focus-visible:bg-canvas-raised"
            >
              <option.icon aria-hidden="true" className="size-4 shrink-0 text-muted" />
              <span className="min-w-0 flex-1">
                <span className="block font-semibold">{option.label}</span>
                <span className="block text-xs text-muted">{option.description}</span>
              </span>
              {preference === option.value && <Check aria-hidden="true" className="size-4 shrink-0 text-brand-700" />}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

/** The same choice as a set of cards, for profile and account pages. */
export function AppearanceOptions() {
  const { preference, source, setPreference } = useAppearance()
  const toast = useToast()
  const name = useId()

  async function choose(value) {
    try {
      await setPreference(value)
      toast.success('Appearance saved.')
    } catch (error) {
      toast.error(error.message ?? 'Your appearance choice could not be saved.')
    }
  }

  return (
    <fieldset className="space-y-3">
      <legend className="sr-only">Appearance</legend>
      <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
        {APPEARANCE_OPTIONS.map((option) => (
          <label
            key={option.value}
            className="flex cursor-pointer items-center gap-3 rounded-xl p-3 ring-1 ring-line transition-colors has-[:checked]:bg-brand-50 has-[:checked]:ring-brand-200 has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-brand-100"
          >
            <input type="radio" name={name} value={option.value} checked={preference === option.value} onChange={() => choose(option.value)} className="sr-only" />
            <option.icon aria-hidden="true" className="size-5 shrink-0 text-brand-700" />
            <span>
              <span className="block text-sm font-semibold text-ink">{option.label}</span>
              <span className="block text-xs text-muted">{option.description}</span>
            </span>
          </label>
        ))}
      </div>
      <p className="text-xs text-muted">
        {source === 'account'
          ? 'Saved to your account, so it follows you to other devices.'
          : source === 'device'
            ? 'Using the choice made on this device. Pick one to save it to your account.'
            : 'Not chosen yet: using the platform default.'}
      </p>
    </fieldset>
  )
}
