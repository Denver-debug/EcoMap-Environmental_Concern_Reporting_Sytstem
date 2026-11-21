/**
 * Helpers for success celebrations: confetti physics (drawn on a canvas by
 * components/ui/Celebration.jsx) and the "celebrate once" bookkeeping that
 * keeps a verified report or a new badge from being celebrated twice on
 * the same device.
 */

const GRAVITY = 900 // px/s²
const DRAG = 0.985

/**
 * Pieces launched upward from the bottom centre, fanning out. `random`
 * returns [0, 1) so tests can pass a seeded generator.
 */
export function confettiPieces(count, width, height, colors, random = Math.random) {
  return Array.from({ length: count }, () => {
    const angle = (-90 + (random() - 0.5) * 110) * (Math.PI / 180)
    const speed = 650 + random() * 650
    return {
      x: width / 2 + (random() - 0.5) * width * 0.25,
      y: height + 10,
      vx: Math.cos(angle) * speed,
      vy: Math.sin(angle) * speed,
      size: 6 + random() * 7,
      rotation: random() * Math.PI * 2,
      spin: (random() - 0.5) * 12,
      color: colors[Math.floor(random() * colors.length)] ?? '#05825a',
      shape: random() < 0.35 ? 'circle' : 'rect',
    }
  })
}

/** Advance one piece by `dt` seconds. */
export function stepPiece(piece, dt) {
  const vx = piece.vx * DRAG
  const vy = piece.vy * DRAG + GRAVITY * dt
  return { ...piece, vx, vy, x: piece.x + vx * dt, y: piece.y + vy * dt, rotation: piece.rotation + piece.spin * dt }
}

/** Whether every piece has fallen below the bottom edge (after rising). */
export function settled(pieces, height, elapsed) {
  return elapsed > 0.6 && pieces.every((piece) => piece.y > height + 20 && piece.vy > 0)
}

/** Badges earned that are not in `seenIds`, newest first. */
export function newlyEarned(seenIds, badges = []) {
  const seen = new Set(seenIds)
  return badges
    .filter((badge) => badge.earned_at && !seen.has(badge.id))
    .sort((a, b) => String(b.earned_at).localeCompare(String(a.earned_at)))
}

/** Whether `iso` falls within the last `days` days of `now`. */
export function happenedWithin(iso, days, now = Date.now()) {
  if (!iso) return false
  const time = new Date(iso).getTime()
  return Number.isFinite(time) && now - time <= days * 86_400_000 && time <= now + 60_000
}

const PREFIX = 'ecomap.celebrated.'

/** localStorage can be unavailable (private windows, blocked storage). */
function storage() {
  try {
    return window.localStorage
  } catch {
    return null
  }
}

export function readSeen(key) {
  try {
    const value = storage()?.getItem(PREFIX + key)
    return value === null || value === undefined ? null : JSON.parse(value)
  } catch {
    return null
  }
}

export function writeSeen(key, value) {
  try {
    storage()?.setItem(PREFIX + key, JSON.stringify(value))
  } catch {
    // Not remembered: the worst case is celebrating again on this device.
  }
}

/**
 * True the first time it is called for `key` on this device, false after.
 * When storage is unavailable it returns false, so nothing repeats.
 */
export function firstTime(key) {
  const store = storage()
  if (!store) return false
  if (readSeen(key)) return false
  writeSeen(key, true)
  return readSeen(key) === true
}
