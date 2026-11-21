/**
 * Reward helpers shared by the resident and staff screens. A claim code's
 * QR code carries "ecomap:reward:<CODE>"; staff can also type the code,
 * with or without the dash.
 */

const CLAIM_PREFIX = 'ecomap:reward:'

/** Kinds MENRO can offer. Rewards are never cash. */
export const REWARD_KINDS = [
  { value: 'eco_goods', label: 'Eco goods' },
  { value: 'plants', label: 'Seedlings and plants' },
  { value: 'certificate', label: 'Certificate or recognition' },
  { value: 'experience', label: 'Experience' },
  { value: 'other', label: 'Other reward' },
]

/** Eco levels by points earned. Keep in step with backend/app/Support/EcoLevel.php. */
export const ECO_LEVELS = [
  { level: 1, name: 'Seedling', min: 0 },
  { level: 2, name: 'Sprout', min: 100 },
  { level: 3, name: 'Sapling', min: 300 },
  { level: 4, name: 'Young Tree', min: 700 },
  { level: 5, name: 'Forest Guardian', min: 1500 },
  { level: 6, name: 'Eco Legend', min: 3000 },
]

function normalizeCode(value) {
  return String(value ?? '')
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, '')
}

/** Text encoded in the resident's claim QR code. */
export function claimPayload(code) {
  return `${CLAIM_PREFIX}${normalizeCode(code)}`
}

/**
 * The claim code inside scanned or typed text, or null when the text is
 * not an EcoMap claim code (an event ticket, another app's QR code, a URL).
 */
export function parseClaimCode(text) {
  const raw = String(text ?? '').trim()
  let value = raw

  if (raw.toLowerCase().startsWith(CLAIM_PREFIX)) value = raw.slice(CLAIM_PREFIX.length)
  else if (raw.includes(':')) return null

  const code = normalizeCode(value)
  return /^[A-Z0-9]{6,16}$/.test(code) ? code : null
}

/** "120 of 200 left", "Out of stock", or null when stock is unlimited. */
export function stockLabel(reward) {
  if (reward.remaining === null || reward.remaining === undefined) return null
  if (reward.remaining === 0) return 'Out of stock'
  return reward.stock ? `${reward.remaining} of ${reward.stock} left` : `${reward.remaining} left`
}
