import { useMutation, useQueryClient } from '@tanstack/react-query'
import clsx from 'clsx'
import { Heart } from 'lucide-react'
import { useState } from 'react'
import { useToast } from '../../hooks/useToast'
import { api } from '../../lib/api'
import { formatNumber } from '../../lib/format'

/**
 * Cheer a post (once per person, not your own). Updates at once and
 * settles on the server's count; people who cannot cheer see the count.
 */
export function CheerButton({ post, size = 'sm', className }) {
  const toast = useToast()
  const queryClient = useQueryClient()
  const [state, setState] = useState({ cheered: post.cheered, count: post.cheers_count })
  const [popKey, setPopKey] = useState(0)
  const large = size === 'lg'

  const cheer = useMutation({
    mutationFn: (next) => (next ? api.post(`/gallery/${post.id}/cheer`) : api.delete(`/gallery/${post.id}/cheer`)),
    onMutate: (next) => {
      const previous = state
      setState({ cheered: next, count: Math.max(0, state.count + (next ? 1 : -1)) })
      if (next) setPopKey((key) => key + 1)
      return previous
    },
    onSuccess: (response) => {
      setState({ cheered: response.data.cheered, count: response.data.cheers_count })
      queryClient.invalidateQueries({ queryKey: ['gallery'], refetchType: 'none' })
    },
    onError: (error, _next, previous) => {
      setState(previous)
      toast.error(error.message)
    },
  })

  const label = `${formatNumber(state.count)} ${state.count === 1 ? 'cheer' : 'cheers'}`

  if (!post.permissions?.can_cheer) {
    return (
      <span className={clsx('inline-flex items-center gap-1.5 text-sm font-semibold text-muted', className)} aria-label={label}>
        <Heart aria-hidden="true" className={clsx(large ? 'size-5' : 'size-4', 'text-coral-400')} />
        <span className="tabular">{formatNumber(state.count)}</span>
      </span>
    )
  }

  return (
    <button
      type="button"
      onClick={() => cheer.mutate(!state.cheered)}
      disabled={cheer.isPending}
      aria-pressed={state.cheered}
      aria-label={state.cheered ? `Take back your cheer (${label})` : `Cheer this post (${label})`}
      className={clsx(
        'inline-flex items-center gap-1.5 rounded-full font-semibold ring-1 transition-colors ring-inset',
        large ? 'min-h-11 px-4 text-base' : 'min-h-9 px-3 text-sm',
        state.cheered ? 'bg-coral-50 text-coral-600 ring-coral-300' : 'bg-surface text-ink-soft ring-line-strong hover:bg-coral-50 hover:text-coral-600',
        className,
      )}
    >
      <Heart key={popKey} aria-hidden="true" className={clsx(large ? 'size-5' : 'size-4', state.cheered && 'animate-heart-pop fill-current')} />
      <span className="tabular">{formatNumber(state.count)}</span>
      {large && <span>{state.cheered ? 'Cheered' : 'Cheer'}</span>}
    </button>
  )
}
