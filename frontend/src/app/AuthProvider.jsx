import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback, useMemo } from 'react'
import { clearAllDrafts } from '../hooks/useDraft'
import { api, ensureCsrfCookie } from '../lib/api'
import { disablePush } from '../lib/push'
import { AuthContext } from './contexts'

async function fetchCurrentUser() {
  try {
    const response = await api.get('/auth/me')
    return response.data
  } catch (error) {
    if (error.status === 401) return null
    throw error
  }
}

export function AuthProvider({ children }) {
  const queryClient = useQueryClient()
  const me = useQuery({ queryKey: ['me'], queryFn: fetchCurrentUser, staleTime: 5 * 60_000 })

  const login = useCallback(
    async (credentials) => {
      await ensureCsrfCookie(true)
      const response = await api.post('/auth/login', credentials)
      // Two-factor accounts are not signed in yet: the code comes next.
      if (response.data?.two_factor) return { twoFactor: true }
      queryClient.setQueryData(['me'], response.data)
      return response.data
    },
    [queryClient],
  )

  const register = useCallback(
    async (values) => {
      await ensureCsrfCookie(true)
      const response = await api.post('/auth/register', values)
      queryClient.setQueryData(['me'], response.data)
      return response.data
    },
    [queryClient],
  )

  const logout = useCallback(async () => {
    try {
      // While still signed in: the next person on this device must not get these.
      await disablePush({ quiet: true })
      await api.post('/auth/logout')
    } finally {
      // Keep the ['me'] query: clear() would detach the observer above and leave the old user showing.
      queryClient.setQueryData(['me'], null)
      queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== 'me' })
      // Unsent reports stay private on a shared phone.
      clearAllDrafts()
      await ensureCsrfCookie(true)
    }
  }, [queryClient])

  const setUser = useCallback((user) => queryClient.setQueryData(['me'], user), [queryClient])

  /** Fetch the account again, e.g. after the email was verified in another tab. */
  const refreshUser = useCallback(() => queryClient.invalidateQueries({ queryKey: ['me'] }), [queryClient])

  const value = useMemo(
    () => ({
      user: me.data ?? null,
      isLoading: me.isLoading,
      error: me.error,
      login,
      register,
      logout,
      setUser,
      refreshUser,
      can: (ability) => Boolean(me.data?.abilities?.[ability]),
    }),
    [me.data, me.isLoading, me.error, login, register, logout, setUser, refreshUser],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
