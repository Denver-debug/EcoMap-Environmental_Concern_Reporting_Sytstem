import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BellOff, BellRing, Download, Share } from 'lucide-react'
import { useSyncExternalStore } from 'react'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Notice, Skeleton } from '../../components/ui/feedback'
import { useToast } from '../../hooks/useToast'
import { canPromptInstall, promptInstall, subscribeInstall } from '../../lib/install'
import { disablePush, enablePush, isIos, isStandalone, pushStateQuery } from '../../lib/push'

function useInstallAvailable() {
  return useSyncExternalStore(subscribeInstall, canPromptInstall, () => false)
}

/** Install button (Chrome, Edge, Android) or Add to Home Screen steps (iOS). */
export function InstallApp() {
  const installable = useInstallAvailable()

  if (isStandalone()) return <p className="text-sm text-muted">You are using the installed app.</p>

  if (installable) {
    return (
      <Button variant="secondary" icon={Download} onClick={() => promptInstall()}>
        Install the app
      </Button>
    )
  }

  if (isIos()) {
    return (
      <p className="text-sm text-muted">
        In Safari, tap <Share aria-label="Share" className="inline size-4 align-text-bottom" /> <strong className="font-semibold text-ink">Share</strong>, then{' '}
        <strong className="font-semibold text-ink">Add to Home Screen</strong>.
      </p>
    )
  }

  return <p className="text-sm text-muted">Use your browser&rsquo;s menu and choose Install or Add to Home screen.</p>
}

/** Turn push notifications on or off for this browser or installed app. */
export function PushSettings() {
  const toast = useToast()
  const queryClient = useQueryClient()
  const state = useQuery(pushStateQuery)

  const toggle = useMutation({
    mutationFn: (on) => (on ? enablePush() : disablePush()),
    onSuccess: (next) => {
      queryClient.setQueryData(pushStateQuery.queryKey, next)
      if (next === 'subscribed') toast.success('Notifications are on for this device.')
      else if (next === 'denied') toast.error('Notifications are blocked. Allow them in your browser’s site settings.')
      else toast.info('Notifications are off for this device.')
    },
  })

  if (state.isLoading) return <Skeleton className="h-10 w-48" />

  const value = state.data ?? 'unsupported'

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="flex flex-wrap items-center gap-2 text-sm">
          On this device
          {value === 'subscribed' ? <Badge tone="brand">On</Badge> : <Badge>Off</Badge>}
        </p>
        {value === 'subscribed' && (
          <Button variant="ghost" icon={BellOff} loading={toggle.isPending} onClick={() => toggle.mutate(false)}>
            Turn off
          </Button>
        )}
        {value === 'available' && (
          <Button variant="secondary" icon={BellRing} loading={toggle.isPending} onClick={() => toggle.mutate(true)}>
            Turn on
          </Button>
        )}
      </div>
      {value === 'install' && <Notice tone="info">On iPhone and iPad, add this app to your Home Screen first, then open it from there to turn on notifications.</Notice>}
      {value === 'denied' && <Notice tone="attention">Notifications are blocked for this site. Allow them in your browser&rsquo;s site settings, then reload.</Notice>}
      {value === 'off' && <p className="text-sm text-muted">Push notifications are not available on this server yet.</p>}
      {value === 'unsupported' && <p className="text-sm text-muted">This browser cannot receive push notifications. Updates still appear under Notifications.</p>}
      {(toggle.error || state.error) && <Notice tone="danger">{(toggle.error ?? state.error).message}</Notice>}
      <div className="space-y-2 border-t border-line pt-4">
        <p className="text-sm font-semibold">Use it like an app</p>
        <InstallApp />
      </div>
    </div>
  )
}
