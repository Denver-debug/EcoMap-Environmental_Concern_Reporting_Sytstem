import clsx from 'clsx'
import { ChevronDown, Compass, LogOut } from 'lucide-react'
import { useEffect, useId, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { useToast } from '../../hooks/useToast'
import { ROLE_LABELS } from '../../lib/status'
import { Avatar } from '../ui/brand'

/**
 * Account menu with links to the areas the user may open, and the area's
 * walkthrough when `onStartTour` is given. Closes on outside click and Escape.
 */
export function UserMenu({ links = [], showDetails = true, onStartTour }) {
  const { user, logout } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const menuId = useId()
  const container = useRef(null)

  useEffect(() => {
    if (!open) return undefined

    const onPointer = (event) => {
      if (!container.current?.contains(event.target)) setOpen(false)
    }
    const onKey = (event) => event.key === 'Escape' && setOpen(false)

    document.addEventListener('pointerdown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('pointerdown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  if (!user) return null

  const primaryRole = ROLE_LABELS[user.roles?.[0]?.slug] ?? 'Community User'

  async function handleLogout() {
    setOpen(false)
    try {
      await logout()
    } catch {
      toast.error('Signing out failed. Please try again.')
      return
    }
    navigate('/login', { replace: true })
  }

  return (
    <div ref={container} data-tour="account" className="relative">
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        aria-controls={menuId}
        className="flex min-h-10 items-center gap-2 rounded-xl px-1 py-1 text-left transition-colors hover:bg-brand-50 sm:px-2"
      >
        <Avatar name={user.name} size="sm" />
        {showDetails && (
          <span className="hidden min-w-0 leading-tight lg:block">
            <span className="block max-w-[11rem] truncate text-sm font-semibold text-ink">{user.name}</span>
            <span className="block max-w-[11rem] truncate text-xs text-muted">{primaryRole}</span>
          </span>
        )}
        <ChevronDown aria-hidden="true" className={clsx('hidden size-4 text-muted transition-transform duration-200 sm:block', open && 'rotate-180')} />
        <span className="sr-only">Account menu</span>
      </button>

      {open && (
        <div
          id={menuId}
          className="absolute right-0 z-[1100] mt-2 w-64 max-w-[calc(100vw-2rem)] origin-top-right animate-pop-in rounded-2xl border border-line bg-surface p-1.5 shadow-[var(--shadow-raised)]"
        >
          <div className="flex items-center gap-3 rounded-xl bg-gradient-to-br from-brand-50 to-lagoon-50 px-3 py-2.5">
            <Avatar name={user.name} size="md" />
            <div className="min-w-0">
              <p className="truncate text-sm font-semibold">{user.name}</p>
              <p className="truncate text-xs text-muted">{user.email}</p>
            </div>
          </div>
          <ul className="py-1">
            {links.map((link) => (
              <li key={link.to}>
                <Link
                  to={link.to}
                  onClick={() => setOpen(false)}
                  className="group flex min-h-10 items-center gap-2 rounded-lg px-3 text-sm text-ink-soft transition-colors hover:bg-brand-50 hover:text-ink"
                >
                  {link.icon && <link.icon aria-hidden="true" className="size-4 text-muted transition-colors group-hover:text-brand-600" />}
                  {link.label}
                </Link>
              </li>
            ))}
            {onStartTour && (
              <li>
                <button
                  type="button"
                  onClick={() => {
                    setOpen(false)
                    onStartTour()
                  }}
                  className="group flex min-h-10 w-full items-center gap-2 rounded-lg px-3 text-sm text-ink-soft transition-colors hover:bg-brand-50 hover:text-ink"
                >
                  <Compass aria-hidden="true" className="size-4 text-muted transition-colors group-hover:text-brand-600" />
                  Take the tour
                </button>
              </li>
            )}
            <li>
              <button
                type="button"
                onClick={handleLogout}
                className="flex min-h-10 w-full items-center gap-2 rounded-lg px-3 text-sm text-danger-700 hover:bg-danger-50"
              >
                <LogOut aria-hidden="true" className="size-4" />
                Sign out
              </button>
            </li>
          </ul>
        </div>
      )}
    </div>
  )
}
