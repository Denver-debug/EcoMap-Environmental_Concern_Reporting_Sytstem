import { QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router'
import { queryClient } from '../lib/queryClient'
import { AuthProvider } from './AuthProvider'
import { router } from './router'
import { SettingsProvider } from './SettingsProvider'
import { ToastProvider } from './ToastProvider'

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <SettingsProvider>
        <AuthProvider>
          <ToastProvider>
            <RouterProvider router={router} />
          </ToastProvider>
        </AuthProvider>
      </SettingsProvider>
    </QueryClientProvider>
  )
}
