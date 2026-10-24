import { useQuery } from '@tanstack/react-query'
import clsx from 'clsx'
import { Bell } from 'lucide-react'
import { Link } from 'react-router'
import { api } from '../../lib/api'

export function NotificationBell({ to, tone = 'dark' }) {
  const { data } = useQuery({
    queryKey: ['notifications', 'unread'],
    queryFn: () => api.get('/notifications/unread-count').then((response) => response.data.unread),
    refetchInterval: 60_000,
  })
  const unread = data ?? 0

  return (
    <Link
      to={to}
      className={clsx(
        'relative inline-flex size-10 shrink-0 items-center justify-center rounded-lg transition-colors',
        tone === 'light' ? 'text-white/90 hover:bg-white/10' : 'text-brand-700 hover:bg-brand-50',
      )}
      aria-label={unread ? `Notifications, ${unread} unread` : 'Notifications'}
    >
      <Bell aria-hidden="true" className="size-5" />
      {unread > 0 && (
        <span className="tabular absolute top-1 right-1 inline-flex min-w-4.5 items-center justify-center rounded-full bg-attention-500 px-1 text-[10px] leading-4.5 font-bold text-white">
          {unread > 99 ? '99+' : unread}
        </span>
      )}
    </Link>
  )
}
