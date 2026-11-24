/**
 * Eco pet helpers: what each food and outfit can do right now, how close
 * the next life stage is, and what the pet says on each page. The server
 * decides everything that costs EcoPoints; these only explain it.
 */

/** Window event the companion listens to, e.g. { kind: 'cheer' } after a celebration. */
export const PET_EVENT = 'ecomap:pet'

export function announcePetEvent(kind) {
  try {
    window.dispatchEvent(new CustomEvent(PET_EVENT, { detail: { kind } }))
  } catch {
    // No window (tests) or CustomEvent unsupported: the pet just does not react.
  }
}

export function prefersReducedMotion() {
  try {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches
  } catch {
    return false
  }
}

export const SPECIES_LABELS = { dog: 'Dog', cat: 'Cat', leafbun: 'Leafbun', sparkit: 'Sparkit', emberfox: 'Emberfox', tidalot: 'Tidalot', drakelet: 'Drakelet' }

const SOUNDS = { dog: 'Woof!', cat: 'Mew!', leafbun: 'Pip pip!', sparkit: 'Bzzt!', emberfox: 'Kyu!', tidalot: 'Splish!', drakelet: 'Rawr!' }

export const MOOD_LABELS = { happy: 'Happy', okay: 'Content', hungry: 'Hungry', sad: 'Lonely' }

export function byKey(list = [], key) {
  return list.find((item) => item.key === key) ?? null
}

export function coatColor(catalog, key) {
  return byKey(catalog?.coats, key)?.color ?? '#e0a458'
}

export function levelName(level) {
  return LEVEL_NAMES[level - 1] ?? `Level ${level}`
}

/** Mirrors App\Support\EcoLevel, for "reach Sprout" style hints. */
const LEVEL_NAMES = ['Seedling', 'Sprout', 'Sapling', 'Young Tree', 'Forest Guardian', 'Eco Legend']

/**
 * Whether a food can be bought now, and why not. `reason` is null when it can.
 */
export function foodState(food, pet, owner, rules) {
  const level = owner?.level?.level ?? 1
  const balance = owner?.balance ?? 0
  const locked = level < food.min_level
  const full = (pet?.fullness ?? 0) >= (rules?.full_at ?? 95)
  const affordable = balance >= food.cost

  let reason = null
  if (locked) reason = `Unlocks at level ${food.min_level} · ${levelName(food.min_level)}`
  else if (full) reason = `${pet.name} is full`
  else if (!affordable) reason = `Needs ${food.cost - balance} more EcoPoints`

  return { locked, full, affordable, reason }
}

/**
 * Whether a species can be chosen now, and why not. `reason` is null when it can.
 */
export function speciesState(species, owner) {
  const locked = (owner?.level?.level ?? 1) < species.min_level
  return { locked, reason: locked ? `Unlocks at level ${species.min_level} · ${levelName(species.min_level)}` : null }
}

/**
 * Where an outfit stands: equipped, owned (wear it), buyable, or locked.
 */
export function outfitState(outfit, pet, owner) {
  const level = owner?.level?.level ?? 1
  const owned = (pet?.owned_outfits ?? []).includes(outfit.key)
  const equipped = pet?.[outfit.slot] === outfit.key
  const locked = !owned && level < outfit.min_level
  const affordable = (owner?.balance ?? 0) >= outfit.cost

  let status = 'buy'
  if (equipped) status = 'equipped'
  else if (owned) status = 'owned'
  else if (locked) status = 'locked'
  else if (outfit.cost === 0) status = 'owned'

  return { owned, equipped, locked, affordable, status }
}

/**
 * Progress towards the next life stage: both requirements and an overall
 * percentage (growth only; the level is a gate, shown separately).
 */
export function evolutionProgress(pet, owner) {
  const next = pet?.next_stage
  if (!next) return null

  const level = owner?.level?.level ?? 1
  const growthMet = pet.growth >= next.min_growth
  const levelMet = level >= next.min_level
  const percent = next.min_growth === 0 ? 100 : Math.min(100, Math.floor((pet.growth * 100) / next.min_growth))

  return {
    next,
    percent,
    growthMet,
    levelMet,
    growthNeeded: Math.max(0, next.min_growth - pet.growth),
    levelNeeded: next.min_level,
    levelNeededName: levelName(next.min_level),
  }
}

/** Status of each stage on the evolution path. */
export function stageStatus(stageNumber, pet) {
  if (stageNumber < pet.stage.number) return 'done'
  if (stageNumber === pet.stage.number) return 'current'
  if (stageNumber === pet.stage.number + 1) return 'next'
  return 'later'
}

function fill(template, values) {
  return template.replace(/\{(\w+)\}/g, (match, key) => values[key] ?? match)
}

function pick(list, random) {
  return list[Math.floor(random() * list.length) % list.length]
}

/** Lines for each community page, most specific path first. */
const PAGE_LINES = [
  ['/app/report', ['You\'ve got this! A clear photo helps MENRO verify faster.', 'Thank you for looking out for our environment!', 'Pin the exact spot so the team can find it quickly.']],
  ['/app/reports', ['Every report you send makes {place} a little greener.', 'Reports earn EcoPoints once MENRO verifies them.']],
  ['/app/map', ['Spotted a concern near you? Tap Report and I\'ll cheer you on!', 'Let\'s explore our community together.']],
  ['/app/missions', ['Missions are a fun way to earn EcoPoints for my treats!', 'Let\'s take on a challenge together!']],
  ['/app/events', ['Clean-ups and tree planting! You earn EcoPoints when MENRO checks you in.', 'Bring a friend to the next eco event!']],
  ['/app/gallery', ['Cleaned a spot? Share your before and after photos!', 'Cheer on your neighbours\' clean-ups!']],
  ['/app/barangays', ['Let\'s help {barangay} climb the ranks!']],
  ['/app/profile', ['Look how far we\'ve come together!']],
  ['/app/notifications', ['Good news travels fast!']],
]

const HOME_LINES = ['Welcome back, {name}!', 'Ready to make a difference today, {name}?', 'Small actions add up. Let\'s do one today!']

function pageLines(pathname) {
  if (pathname === '/app' || pathname === '/app/') return HOME_LINES
  const match = PAGE_LINES.find(([prefix]) => pathname === prefix || pathname.startsWith(`${prefix}/`))
  return match ? match[1] : HOME_LINES
}

/**
 * What the pet says. Something it needs comes first (evolving, food,
 * play); otherwise a line for the page or a nudge towards the next goal.
 * `random` returns [0, 1) so tests can pin the choice.
 */
export function encouragement({ pathname = '/app', pet, owner, catalog, user, random = Math.random }) {
  if (!pet) return null

  const values = {
    name: user?.name?.split(/\s+/)[0] || 'friend',
    pet: pet.name,
    place: user?.municipality?.name ?? 'our community',
    barangay: user?.barangay ? `Barangay ${user.barangay.name}` : 'our barangay',
  }

  if (pet.can_evolve) return fill('I feel a change coming… I\'m ready to evolve! ✨', values)

  const foods = catalog?.foods ?? []
  const level = owner?.level?.level ?? 1
  const affordableFood = foods.some((food) => food.min_level <= level && food.cost <= (owner?.balance ?? 0))

  if (pet.mood === 'hungry') {
    return affordableFood ? 'My tummy is rumbling… could I have a snack?' : 'I\'m hungry! Verified reports earn EcoPoints for my food.'
  }
  if (pet.mood === 'sad' && pet.plays_left > 0) return 'I missed you! Can we play?'

  const lines = pageLines(pathname).map((line) => fill(line, values))
  const progress = evolutionProgress(pet, owner)
  const nextLevel = owner?.level

  if (nextLevel?.next_name && nextLevel.next_min - nextLevel.points <= 100) {
    lines.push(`Only ${nextLevel.next_min - nextLevel.points} EcoPoints until you become a ${nextLevel.next_name}!`)
  }
  if (progress && !progress.levelMet) {
    lines.push(`When you reach ${progress.levelNeededName}, I can grow into a ${progress.next.name}!`)
  } else if (progress && !progress.growthMet) {
    lines.push(`${progress.growthNeeded} more growth and I can become a ${progress.next.name}! Meals help me grow.`)
  }
  const nextSpecies = (catalog?.species ?? []).filter((species) => species.min_level > level).sort((a, b) => a.min_level - b.min_level)[0]
  if (nextSpecies) lines.push(`At ${levelName(nextSpecies.min_level)}, I can transform into a ${nextSpecies.name}!`)
  if (pet.plays_left > 0 && pet.happiness < (catalog?.rules?.happy_at ?? 70)) {
    lines.push('Play with me? I grow faster when I\'m happy!')
  }

  return pick(lines, random)
}

/** A short cheer after the user achieves something. */
export function cheer(pet, random = Math.random) {
  const sound = SOUNDS[pet?.species] ?? 'Yay!'
  return `${sound} ${pick(['Great job!', 'You\'re amazing!', 'Hooray for you!', 'That was awesome!'], random)}`
}
