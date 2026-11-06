import clsx from 'clsx'
import { CircleAlert, CircleCheck, Info, X } from 'lucide-react'
import { useCallback, useMemo, useRef, useState } from 'react'
import { ToastContext } from './contexts'

const ICONS = { success: CircleCheck, error: CircleAlert, info: Info }
const TONES = {
  success: { border: 'border-success-200', icon: 'bg-success-100 text-success-700', bar: 'bg-gradient-to-r from-brand-400 to-lagoon-400' },
  error: { border: 'border-danger-100', icon: 'bg-danger-50 text-danger-600', bar: 'bg-gradient-to-r from-coral-400 to-danger-solid' },
  info: { border: 'border-water-100', icon: 'bg-water-50 text-water-600', bar: 'bg-gradient-to-r from-water-300 to-water-500' },
}

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const counter = useRef(0)

  const dismiss = useCallback((id) => setToasts((current) => current.filter((toast) => toast.id !== id)), [])

  const push = useCallback(
    (tone, message) => {
      counter.current += 1
      const id = counter.current
      const duration = tone === 'error' ? 6500 : 4000
      setToasts((current) => [...current.slice(-3), { id, tone, message, duration }])
      setTimeout(() => dismiss(id), duration)
    },
    [dismiss],
  )

  const value = useMemo(
    () => ({
      success: (message) => push('success', message),
      error: (message) => push('error', message),
      info: (message) => push('info', message),
    }),
    [push],
  )

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div
        aria-live="polite"
        className="pointer-events-none fixed inset-x-0 bottom-20 z-[1200] flex flex-col items-center gap-2 px-4 lg:bottom-6 lg:items-end lg:px-6 print:hidden"
      >
        {toasts.map((toast) => {
          const Icon = ICONS[toast.tone]
          const tone = TONES[toast.tone]
          return (
            <div
              key={toast.id}
              role={toast.tone === 'error' ? 'alert' : 'status'}
              className={clsx(
                'pointer-events-auto relative flex w-full max-w-sm animate-slide-up items-start gap-3 overflow-hidden rounded-2xl border bg-surface px-4 py-3 text-ink shadow-[var(--shadow-raised)]',
                tone.border,
              )}
            >
              <span className={clsx('inline-flex size-8 shrink-0 items-center justify-center rounded-full', tone.icon)}>
                <Icon aria-hidden="true" className="size-4.5" />
              </span>
              <p className="min-w-0 flex-1 self-center text-sm leading-5 break-words">{toast.message}</p>
              <button
                type="button"
                onClick={() => dismiss(toast.id)}
                className="-m-1 rounded-md p-1 text-muted hover:bg-canvas hover:text-ink"
                aria-label="Dismiss notification"
              >
                <X aria-hidden="true" className="size-4" />
              </button>
              <span aria-hidden="true" className={clsx('toast-timer absolute inset-x-0 bottom-0 h-1', tone.bar)} style={{ animationDuration: `${toast.duration}ms` }} />
            </div>
          )
        })}
      </div>
    </ToastContext.Provider>
  )
}
