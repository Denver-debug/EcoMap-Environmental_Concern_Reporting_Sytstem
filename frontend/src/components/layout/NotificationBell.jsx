import { useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { Bell } from 'lucide-react'
import { useEffect } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { api } from '../../lib/api'

/**
 * Push notifications (public/sw.js): refresh when one arrives, follow a
 * tapped one, and mark it read when the app opens with ?notification=id.
 */
function usePushMessages() {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const location = useLocation()
  const opened = new URLSearchParams(location.search).get('notification')

  useEffect(() => {
    if (!('serviceWorker' in navigator)) return undefined
    const onMessage = (event) => {
      if (event.data?.type === 'ecomap:push') queryClient.invalidateQueries({ queryKey: ['notifications'] })
      if (event.data?.type === 'ecomap:navigate' && typeof event.data.link === 'string' && event.data.link.startsWith('/')) navigate(event.data.link)
    }
    navigator.serviceWorker.addEventListener('message', onMessage)
    return () => navigator.serviceWorker.removeEventListener('message', onMessage)
  }, [queryClient, navigate])

  useEffect(() => {
    if (!opened) return
    const search = new URLSearchParams(location.search)
    search.delete('notification')
    navigate({ pathname: location.pathname, search: search.size ? `?${search}` : '', hash: location.hash }, { replace: true, state: location.state })
    api
      .post(`/notifications/${encodeURIComponent(opened)}/read`)
      .then(() => queryClient.invalidateQueries({ queryKey: ['notifications'] }))
      .catch(() => null)
  }, [opened, location.pathname, location.search, location.hash, location.state, navigate, queryClient])
}

export function NotificationBell({ to, tone = 'dark' }) {
  usePushMessages()
  const { data } = useQuery({
    queryKey: ['notifications', 'unread'],
    queryFn: () => api.get('/notifications/unread-count').then((response) => response.data.unread),
    refetchInterval: 60_000,
  })
  const unread = data ?? 0

  return (
    <Link
      to={to}
      data-tour="notifications"
      className={clsx(
        'group relative inline-flex size-10 shrink-0 items-center justify-center rounded-xl transition-colors',
        tone === 'light' ? 'text-white/90 hover:bg-white/10' : 'text-brand-700 hover:bg-brand-50',
      )}
      aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
    >
      <Bell aria-hidden="true" className="size-5 origin-top group-hover:animate-wiggle" />
      {unread > 0 && (
        <span className="absolute top-1 right-1 inline-flex">
          <span aria-hidden="true" className="absolute inset-0 animate-ping-soft rounded-full bg-coral-400" />
          <span className="tabular relative inline-flex min-w-4.5 items-center justify-center rounded-full bg-coral-500 px-1 text-[10px] leading-4.5 font-bold text-white ring-2 ring-surface">
            {unread > 99 ? '99+' : unread}
          </span>
        </span>
      )}
    </Link>
  )
}
