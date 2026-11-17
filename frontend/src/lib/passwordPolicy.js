/**
 * The password rules the API applies (config/auth.php), for live hints and
 * quick checks before submitting. The API stays the final word: it also
 * refuses passwords found in known data breaches.
 */

export const DEFAULT_PASSWORD_POLICY = { min_length: 12, max_length: 64 }

// The same character classes as Laravel's Password rule.
const LOWER = /\p{Ll}/u
const UPPER = /\p{Lu}/u
const NUMBER = /\p{N}/u
const SYMBOL = /[\p{Z}\p{S}\p{P}]/u

/** Each rule with whether the value meets it. */
export function passwordChecks(value, policy = DEFAULT_PASSWORD_POLICY) {
  const min = policy?.min_length ?? DEFAULT_PASSWORD_POLICY.min_length
  return [
    { id: 'length', label: `${min}+ characters`, passed: value.length >= min },
    { id: 'case', label: 'Upper and lowercase', passed: LOWER.test(value) && UPPER.test(value) },
    { id: 'number', label: 'A number', passed: NUMBER.test(value) },
    { id: 'symbol', label: 'A symbol', passed: SYMBOL.test(value) },
  ]
}

/**
 * 0 too short, 1 weak, 2 fair, 3 good (meets every rule), 4 strong (meets
 * every rule with room to spare). Never above 2 while a rule is missed.
 */
export function passwordLevel(value, policy = DEFAULT_PASSWORD_POLICY) {
  const min = policy?.min_length ?? DEFAULT_PASSWORD_POLICY.min_length
  if (value.length < min) return 0
  const missed = passwordChecks(value, policy).filter((check) => !check.passed).length
  if (missed >= 2) return 1
  if (missed === 1) return 2
  return value.length >= min + 4 ? 4 : 3
}

/** The first rule the value breaks, as a sentence, or null when it meets them all. */
export function passwordProblem(value, policy = DEFAULT_PASSWORD_POLICY) {
  const min = policy?.min_length ?? DEFAULT_PASSWORD_POLICY.min_length
  const max = policy?.max_length ?? DEFAULT_PASSWORD_POLICY.max_length
  if (value.length < min) return `Use at least ${min} characters.`
  if (value.length > max) return `Use at most ${max} characters.`
  if (passwordChecks(value, policy).some((check) => !check.passed)) return 'Use upper and lowercase letters, a number, and a symbol.'
  return null
}
