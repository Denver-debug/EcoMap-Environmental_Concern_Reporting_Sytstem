import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { Award, Bell, BellRing, CalendarDays, CheckCheck, ClipboardList, Flag, Gift, Images, Landmark, Trophy } from 'lucide-react'
import { useState } from 'react'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { EmptyState, ErrorState, Notice, SkeletonList } from '../../components/ui/feedback'
import { PageHeader, Pagination, Tabs } from '../../components/ui/navigation'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { api } from '../../lib/api'
import { formatRelative } from '../../lib/format'
import { enablePush, pushStateQuery } from '../../lib/push'

function iconForKind(kind = '') {
  if (kind.startsWith('badge')) return Award
  if (kind.startsWith('challenge')) return Flag
  if (kind.startsWith('concern')) return ClipboardList
  if (kind.startsWith('event')) return CalendarDays
  if (kind.startsWith('gallery')) return Images
  if (kind.startsWith('contest')) return Trophy
  if (kind.startsWith('barangay')) return Landmark
  if (kind.startsWith('reward')) return Gift
  return Bell
}

/** Offered while this device could get push notifications but has not turned them on. */
function PushPrompt() {
  const queryClient = useQueryClient()
  const state = useQuery(pushStateQuery)
  const enable = useMutation({
    mutationFn: enablePush,
    onSuccess: (next) => queryClient.setQueryData(pushStateQuery.queryKey, next),
  })

  if (state.data !== 'available') return null

  return (
    <Notice tone="info" icon={BellRing} title="Get these on this device">
      <span className="flex flex-wrap items-center justify-between gap-3">
        <span>Turn on push notifications to hear about your reports even when EcoMap is closed.</span>
        <Button size="sm" variant="secondary" loading={enable.isPending} onClick={() => enable.mutate()}>
          Turn on
        </Button>
      </span>
      {enable.error && <span className="mt-1 block">{enable.error.message}</span>}
    </Notice>
  )
}

export function NotificationsPage() {
  useDocumentTitle('Notifications')
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [filter, setFilter] = useState('all')
  const [page, setPage] = useState(1)

  const notifications = useQuery({
    queryKey: ['notifications', 'list', { filter, page }],
    queryFn: () => api.get('/notifications', { unread: filter === 'unread' || undefined, page, per_page: 15 }),
    placeholderData: keepPreviousData,
  })

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['notifications'] })
  const markRead = useMutation({ mutationFn: (id) => api.post(`/notifications/${id}/read`), onSuccess: refresh })
  const markAll = useMutation({ mutationFn: () => api.post('/notifications/read-all'), onSuccess: refresh })

  async function open(notification) {
    if (!notification.read_at) await markRead.mutateAsync(notification.id).catch(() => null)
    if (notification.link) navigate(notification.link)
  }

  const unread = notifications.data?.meta?.unread ?? 0

  return (
    <div className="space-y-5">
      <PageHeader
        title="Notifications"
        subtitle={unread ? `${unread} unread` : 'You are all caught up'}
        actions={
          <Button variant="secondary" icon={CheckCheck} onClick={() => markAll.mutate()} loading={markAll.isPending} disabled={!unread}>
            Mark all as read
          </Button>
        }
      />
      <PushPrompt />
      <Tabs
        tabs={[
          { value: 'all', label: 'All' },
          { value: 'unread', label: 'Unread', count: unread },
        ]}
        value={filter}
        onChange={(value) => {
          setFilter(value)
          setPage(1)
        }}
        label="Notification filter"
      />
      <Card bodyClassName="p-2 sm:p-3">
        {notifications.isLoading ? (
          <SkeletonList rows={5} />
        ) : notifications.isError ? (
          <ErrorState error={notifications.error} onRetry={notifications.refetch} />
        ) : notifications.data?.data?.length ? (
          <>
            <ul className="divide-y divide-line">
              {notifications.data.data.map((notification) => {
                const Icon = iconForKind(notification.kind)
                return (
                  <li key={notification.id}>
                    <button
                      type="button"
                      onClick={() => open(notification)}
                      className={clsx('flex w-full items-start gap-3 rounded-lg p-3 text-left transition-colors hover:bg-canvas', !notification.read_at && 'bg-brand-50/60')}
                    >
                      <span className="mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-surface text-brand-700 ring-1 ring-line">
                        <Icon aria-hidden="true" className="size-4" />
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="flex items-start justify-between gap-2">
                          <span className={clsx('min-w-0 text-sm break-words', notification.read_at ? 'font-medium text-ink-soft' : 'font-semibold text-ink')}>
                            {notification.title}
                          </span>
                          {!notification.read_at && <span className="mt-1.5 size-2 shrink-0 rounded-full bg-primary" aria-label="Unread" />}
                        </span>
                        <span className="mt-0.5 block text-sm break-words text-muted">{notification.body}</span>
                        <span className="mt-1 block text-xs text-faint">{formatRelative(notification.created_at)}</span>
                      </span>
                    </button>
                  </li>
                )
              })}
            </ul>
            <Pagination meta={notifications.data.meta} onPageChange={setPage} className="px-2" />
          </>
        ) : (
          <EmptyState icon={Bell} title="No notifications" description="Updates about your reports, challenges, and badges appear here." />
        )}
      </Card>
    </div>
  )
}
