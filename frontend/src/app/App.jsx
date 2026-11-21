import { QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router'
import { queryClient } from '../lib/queryClient'
import { AppearanceProvider } from './AppearanceProvider'
import { AuthProvider } from './AuthProvider'
import { CelebrationProvider } from './CelebrationProvider'
import { ConfirmIdentityProvider } from './ConfirmIdentityProvider'
import { router } from './router'
import { SettingsProvider } from './SettingsProvider'
import { ToastProvider } from './ToastProvider'

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <SettingsProvider>
        <AuthProvider>
          <AppearanceProvider>
            <ToastProvider>
              <CelebrationProvider>
                <ConfirmIdentityProvider>
                  <RouterProvider router={router} />
                </ConfirmIdentityProvider>
              </CelebrationProvider>
            </ToastProvider>
          </AppearanceProvider>
        </AuthProvider>
      </SettingsProvider>
    </QueryClientProvider>
  )
}
