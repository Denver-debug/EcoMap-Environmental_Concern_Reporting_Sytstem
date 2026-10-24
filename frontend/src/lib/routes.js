const HOME_PATHS = { admin: '/admin', menro: '/menro', district: '/district', community: '/app' }

/** Landing area for a signed-in user, from the server-provided `home`. */
export function homePath(user) {
  return HOME_PATHS[user?.home] ?? '/app'
}
