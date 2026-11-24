import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useSettings } from '../../hooks/useSettings'
import { api } from '../../lib/api'
import { petQuery } from '../../lib/queries'

/** Pets live on EcoPoints, so they need both switches on. */
export function usePetsEnabled() {
  const { features } = useSettings()
  return Boolean(features.gamification && features.pets)
}

export function usePet() {
  return useQuery({ ...petQuery(), enabled: usePetsEnabled() })
}

/**
 * Any pet request: { method, path, body }. Every response carries the
 * whole pet state, so it replaces the cache; the EcoPoints balance shown
 * elsewhere refreshes too.
 */
export function usePetAction() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: ({ method, path, body }) => api[method](path, body).then((response) => response.data),
    onSuccess: (state) => {
      queryClient.setQueryData(petQuery().queryKey, state)
      queryClient.invalidateQueries({ queryKey: ['gamification'] })
    },
  })
}

/** The message to show for a refused pet request. */
export function petError(error) {
  const first = Object.values(error?.errors ?? {})[0]
  return (Array.isArray(first) ? first[0] : null) ?? error?.message ?? 'That did not work. Please try again.'
}
