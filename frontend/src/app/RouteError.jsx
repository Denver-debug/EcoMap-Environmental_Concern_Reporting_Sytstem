import { Compass, TriangleAlert } from 'lucide-react'
import { isRouteErrorResponse, useRouteError } from 'react-router'
import { Button } from '../components/ui/Button'
import { Logo } from '../components/ui/brand'
import { useSettings } from '../hooks/useSettings'

export function RouteError({ notFound = false }) {
  const error = useRouteError()
  const { branding } = useSettings()
  const missing = notFound || (isRouteErrorResponse(error) && error.status === 404)
  const failedChunk = error instanceof Error && /dynamically imported module|Loading chunk/i.test(error.message)

  return (
    <div className="flex min-h-dvh flex-col items-center justify-center gap-6 px-4 text-center">
      <Logo />
      <div className="card max-w-md p-6">
        <span className="mx-auto mb-3 inline-flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-700">
          {missing ? <Compass aria-hidden="true" className="size-6" /> : <TriangleAlert aria-hidden="true" className="size-6" />}
        </span>
        <h1 className="text-xl font-semibold">{missing ? 'Page not found' : 'Something went wrong'}</h1>
        <p className="mt-2 text-sm text-muted">
          {missing
            ? 'The page you are looking for does not exist or you do not have access to it.'
            : failedChunk
              ? `A new version of ${branding.name} may be available. Reload the page to continue.`
              : 'An unexpected error occurred. Please try again.'}
        </p>
        <div className="mt-5 flex flex-col justify-center gap-2 sm:flex-row">
          {!missing && (
            <Button variant="secondary" onClick={() => window.location.reload()}>
              Reload
            </Button>
          )}
          <Button href="/">Go to {branding.short_name}</Button>
        </div>
      </div>
    </div>
  )
}
