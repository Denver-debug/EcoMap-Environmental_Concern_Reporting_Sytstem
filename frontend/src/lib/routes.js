const HOME_PATHS = { admin: '/admin', menro: '/menro', district: '/district', community: '/app' }

/**
 * Landing area for a signed-in user, from the server-provided `home`.
 * Residents who signed up with Google choose their municipality first.
 */
export function homePath(user) {
  if (user?.profile_complete === false) return '/welcome'
  return HOME_PATHS[user?.home] ?? '/app'
}

/** A path inside this application, never another site (for ?redirect=). */
export function isLocalPath(path) {
  return typeof path === 'string' && path.startsWith('/') && !path.startsWith('//') && !path.includes('\\')
}
