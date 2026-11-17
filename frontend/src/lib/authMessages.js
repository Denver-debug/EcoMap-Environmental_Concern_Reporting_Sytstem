/**
 * Why the server sent the browser back to sign-in (?error=code), in words.
 * Codes come from Google sign-in (the API's answer, or the popup itself);
 * unknown codes get a generic message so nothing from the URL is shown as-is.
 */
const MESSAGES = {
  google_cancelled: 'Google sign-in was cancelled. Choose an account to continue, or sign in with your email.',
  google_failed: 'Google sign-in did not finish. Please try again.',
  google_unavailable: 'Google sign-in is not available right now. Sign in with your email and password.',
  google_popup_blocked: 'Your browser blocked the Google sign-in window. Allow pop-ups for this site, then try again.',
  google_email_unverified: 'Google has not confirmed that email address yet. Confirm it with Google, or sign in with your password.',
  account_suspended: 'This account is suspended. Contact your MENRO office.',
}

export function authErrorMessage(code) {
  if (!code) return null
  return MESSAGES[code] ?? 'Sign-in did not finish. Please try again.'
}

/**
 * Why Google sent a signed-in user back (?error=code after confirming it
 * is them or linking Google in account settings).
 */
const ACCOUNT_MESSAGES = {
  google_cancelled: 'Google did not finish. Nothing was changed.',
  google_failed: 'Google did not finish. Please try again.',
  google_popup_blocked: 'Your browser blocked the Google window. Allow pop-ups for this site, then try again.',
  google_unavailable: 'Google sign-in is not available right now.',
  google_mismatch: 'That Google account is not the one linked to your account. Choose the linked account, or confirm with your password.',
  google_in_use: 'That Google account already signs in to another account. Choose a different Google account.',
  confirm_first: 'Confirm it is you, then try linking Google again.',
}

export function accountReturnMessage(code) {
  if (!code) return null
  return ACCOUNT_MESSAGES[code] ?? 'Google did not finish. Please try again.'
}
