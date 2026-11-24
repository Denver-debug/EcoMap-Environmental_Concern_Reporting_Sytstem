import assert from 'node:assert/strict'
import { test } from 'node:test'
import { cheer, encouragement, evolutionProgress, foodState, outfitState, speciesState, stageStatus } from './pets.js'

const catalog = {
  foods: [
    { key: 'berries', name: 'Wild berries', cost: 5, min_level: 1 },
    { key: 'eco_feast', name: 'Eco feast', cost: 40, min_level: 4 },
  ],
  rules: { full_at: 95, happy_at: 70 },
}

const basePet = {
  name: 'Bantay',
  species: 'dog',
  stage: { number: 1, key: 'baby', name: 'Baby' },
  next_stage: { number: 2, key: 'junior', name: 'Junior', min_level: 2, min_growth: 80 },
  can_evolve: false,
  growth: 20,
  fullness: 60,
  happiness: 80,
  mood: 'happy',
  hat: null,
  neck: 'green_bandana',
  owned_outfits: ['leaf_sprig', 'green_bandana'],
  plays_left: 5,
}

const owner = (level, balance, points = 0, next = { next_name: 'Sprout', next_min: 100 }) => ({
  balance,
  level: { level, points, ...next },
})

const first = () => 0

test('explains why a food cannot be bought: level first, then fullness, then points', () => {
  assert.equal(foodState(catalog.foods[1], basePet, owner(1, 100), catalog.rules).reason, 'Unlocks at level 4 · Young Tree')
  assert.equal(foodState(catalog.foods[0], { ...basePet, fullness: 95 }, owner(1, 100), catalog.rules).reason, 'Bantay is full')
  assert.equal(foodState(catalog.foods[0], basePet, owner(1, 3), catalog.rules).reason, 'Needs 2 more EcoPoints')
  assert.equal(foodState(catalog.foods[0], basePet, owner(1, 5), catalog.rules).reason, null)
})

test('sorts outfits into equipped, owned, buyable, and locked', () => {
  const outfit = (key, slot, cost, minLevel) => ({ key, slot, cost, min_level: minLevel })
  assert.equal(outfitState(outfit('green_bandana', 'neck', 0, 1), basePet, owner(1, 0)).status, 'equipped')
  assert.equal(outfitState(outfit('leaf_sprig', 'hat', 0, 1), basePet, owner(1, 0)).status, 'owned')
  assert.equal(outfitState(outfit('straw_hat', 'hat', 60, 3), basePet, owner(3, 10)).status, 'buy')
  assert.equal(outfitState(outfit('straw_hat', 'hat', 60, 3), basePet, owner(3, 10)).affordable, false)
  assert.equal(outfitState(outfit('hero_cape', 'neck', 150, 5), basePet, owner(2, 999)).status, 'locked')
})

test('measures growth towards the next stage and whether the level allows it', () => {
  const progress = evolutionProgress(basePet, owner(1, 0))
  assert.equal(progress.percent, 25)
  assert.equal(progress.growthNeeded, 60)
  assert.equal(progress.levelMet, false)
  assert.equal(progress.levelNeededName, 'Sprout')
  assert.equal(evolutionProgress({ ...basePet, next_stage: null }, owner(6, 0)), null)
})

test('marks each stage on the path relative to the current one', () => {
  assert.deepEqual([1, 2, 3, 4].map((stage) => stageStatus(stage, { ...basePet, stage: { number: 2 } })), ['done', 'current', 'next', 'later'])
})

test('puts what the pet needs before page lines', () => {
  assert.match(encouragement({ pet: { ...basePet, can_evolve: true }, owner: owner(2, 0), catalog }), /ready to evolve/)
  assert.equal(encouragement({ pet: { ...basePet, mood: 'hungry' }, owner: owner(1, 50), catalog }), 'My tummy is rumbling… could I have a snack?')
  assert.equal(encouragement({ pet: { ...basePet, mood: 'hungry' }, owner: owner(1, 0), catalog }), 'I\'m hungry! Verified reports earn EcoPoints for my food.')
  assert.equal(encouragement({ pet: { ...basePet, mood: 'sad' }, owner: owner(1, 0), catalog }), 'I missed you! Can we play?')
})

test('says a line for the current page, filled in with the user\'s details', () => {
  const user = { name: 'Ana Reyes', municipality: { name: 'Gloria' }, barangay: { name: 'Malamig' } }
  assert.equal(encouragement({ pathname: '/app', pet: basePet, owner: owner(1, 0), catalog, user, random: first }), 'Welcome back, Ana!')
  assert.equal(encouragement({ pathname: '/app/reports/12', pet: basePet, owner: owner(1, 0), catalog, user, random: first }), 'Every report you send makes Gloria a little greener.')
  assert.equal(encouragement({ pathname: '/app/barangays', pet: basePet, owner: owner(1, 0), catalog, user, random: first }), 'Let\'s help Barangay Malamig climb the ranks!')
  // /app/report is not mistaken for /app/reports.
  assert.equal(encouragement({ pathname: '/app/report', pet: basePet, owner: owner(1, 0), catalog, user, random: first }), 'You\'ve got this! A clear photo helps MENRO verify faster.')
})

test('adds goal nudges to the page lines', () => {
  const last = () => 0.999
  assert.equal(encouragement({ pathname: '/app/profile', pet: basePet, owner: owner(1, 0, 40), catalog, random: last }), 'When you reach Sprout, I can grow into a Junior!')
  assert.equal(encouragement({ pathname: '/app/profile', pet: basePet, owner: owner(2, 0, 150, { next_name: 'Sapling', next_min: 300 }), catalog, random: last }), '60 more growth and I can become a Junior! Meals help me grow.')
  assert.equal(encouragement({ pathname: '/app/profile', pet: { ...basePet, happiness: 40 }, owner: owner(2, 0, 150, { next_name: 'Sapling', next_min: 300 }), catalog, random: last }), 'Play with me? I grow faster when I\'m happy!')
})

test('locks a species until the owner reaches its eco level', () => {
  const sparkit = { key: 'sparkit', name: 'Sparkit', min_level: 3 }
  assert.deepEqual(speciesState(sparkit, owner(2, 0)), { locked: true, reason: 'Unlocks at level 3 · Sapling' })
  assert.deepEqual(speciesState(sparkit, owner(3, 0)), { locked: false, reason: null })
})

test('nudges towards the next species to unlock', () => {
  const withSpecies = { ...catalog, species: [{ key: 'dog', name: 'Dog', min_level: 1 }, { key: 'drakelet', name: 'Drakelet', min_level: 6 }, { key: 'sparkit', name: 'Sparkit', min_level: 3 }] }
  const pet = { ...basePet, next_stage: null }
  assert.equal(encouragement({ pathname: '/app/profile', pet, owner: owner(2, 0, 150, { next_name: 'Sapling', next_min: 300 }), catalog: withSpecies, random: () => 0.999 }), 'At Sapling, I can transform into a Sparkit!')
})

test('cheers in the pet\'s own voice', () => {
  assert.equal(cheer(basePet, first), 'Woof! Great job!')
  assert.equal(cheer({ species: 'cat' }, first), 'Mew! Great job!')
})
