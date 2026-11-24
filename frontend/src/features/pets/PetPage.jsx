import clsx from 'clsx'
import {
  Apple,
  CalendarDays,
  Camera,
  Check,
  CirclePlus,
  Coins,
  Drumstick,
  Gamepad2,
  Heart,
  Lock,
  PawPrint,
  Shirt,
  Sparkles,
  Sprout,
  Trophy,
  Utensils,
  Wand2,
} from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link, Navigate } from 'react-router'
import { Badge } from '../../components/ui/Badge'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { ErrorState, PageLoader } from '../../components/ui/feedback'
import { Checkbox, TextField } from '../../components/ui/inputs'
import { ConfirmDialog } from '../../components/ui/Modal'
import { PageHeader, Tabs } from '../../components/ui/navigation'
import { useAuth } from '../../hooks/useAuth'
import { useCelebration } from '../../hooks/useCelebration'
import { useDocumentTitle } from '../../hooks/useDocumentTitle'
import { useSettings } from '../../hooks/useSettings'
import { useToast } from '../../hooks/useToast'
import { formatNumber } from '../../lib/format'
import {
  byKey,
  coatColor,
  encouragement,
  evolutionProgress,
  foodState,
  levelName,
  MOOD_LABELS,
  outfitState,
  SPECIES_LABELS,
  speciesState,
  stageStatus,
} from '../../lib/pets'
import { PetPortrait } from './PetPortrait'
import { PetViewer } from './PetViewer'
import { petError, usePet, usePetAction, usePetsEnabled } from './usePet'

const NAME_IDEAS = {
  dog: ['Bantay', 'Choco', 'Brownie', 'Bruno'],
  cat: ['Mingming', 'Luna', 'Mochi', 'Tisay'],
  leafbun: ['Dahon', 'Pechay', 'Usbong', 'Clover'],
  sparkit: ['Kidlat', 'Volt', 'Sinag', 'Zappy'],
  emberfox: ['Apoy', 'Ember', 'Alab', 'Blaze'],
  tidalot: ['Alon', 'Ilog', 'Bubbles', 'Marina'],
  drakelet: ['Bakunawa', 'Gubat', 'Jade', 'Draco'],
}

const FOOD_ICONS = { berries: Apple, veggie_bowl: Utensils, eco_feast: Drumstick }

export function PetPage() {
  useDocumentTitle('My eco pet')
  const enabled = usePetsEnabled()
  const pet = usePet()

  if (!enabled) return <Navigate to="/app" replace />
  if (pet.isLoading) return <PageLoader label="Visiting your pet" />
  if (pet.isError) return <ErrorState error={pet.error} onRetry={pet.refetch} />

  return pet.data.pet ? <PetHome state={pet.data} /> : <AdoptPet catalog={pet.data.catalog} owner={pet.data.owner} />
}

/** Choose a species (dog and cat for everyone, more as the eco level rises), its coat, and its name. */
function AdoptPet({ catalog, owner }) {
  const { celebrate } = useCelebration()
  const action = usePetAction()
  const [species, setSpecies] = useState('dog')
  const [coat, setCoat] = useState(() => byKey(catalog.species, 'dog')?.coat ?? 'ash')
  const [name, setName] = useState('')
  const [error, setError] = useState(null)
  const trimmed = name.trim()

  const adopt = (event) => {
    event.preventDefault()
    setError(null)
    action.mutate(
      { method: 'post', path: '/pet', body: { name: trimmed, species, coat } },
      {
        onSuccess: (state) =>
          celebrate({
            tone: 'success',
            icon: PawPrint,
            eyebrow: 'New friend',
            title: `Say hello to ${state.pet.name}!`,
            message: `${state.pet.name} will grow as you care for the environment. Earn EcoPoints to feed it, and reach new eco levels to help it evolve.`,
          }),
        onError: setError,
      },
    )
  }

  return (
    <div className="space-y-5">
      <PageHeader title="Adopt an eco pet" subtitle="A companion that grows with every good thing you do for your community." />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
        <section className="card relative overflow-hidden">
          <div className="relative h-72 bg-gradient-to-b from-water-50 to-brand-50 sm:h-96 lg:h-full lg:min-h-96">
            <PetViewer
              key={species}
              species={species}
              coat={coatColor(catalog, coat)}
              stage={1}
              neck="green_bandana"
              mood="happy"
              scenery
              interactive
              label={`Your new ${(SPECIES_LABELS[species] ?? 'pet').toLowerCase()}`}
            />
            <p className="pointer-events-none absolute inset-x-0 bottom-3 text-center">
              <span className="rounded-full bg-surface/85 px-2.5 py-1 text-xs font-medium text-ink-soft shadow-sm">Drag to turn · tap to say hi</span>
            </p>
          </div>
        </section>

        <Card title="Your new companion">
          <form onSubmit={adopt} className="space-y-5">
            <fieldset>
              <legend className="text-sm font-medium text-ink">Choose your pet</legend>
              <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3">
                {catalog.species.map((option) => {
                  const status = speciesState(option, owner)
                  return (
                    <label
                      key={option.key}
                      className={clsx(
                        'flex items-center gap-2.5 rounded-xl p-2.5 ring-1 transition-colors ring-inset has-focus-visible:ring-2 has-focus-visible:ring-brand-500',
                        status.locked && 'cursor-not-allowed bg-canvas ring-line',
                        !status.locked && (species === option.key ? 'cursor-pointer bg-brand-50 ring-brand-400' : 'cursor-pointer ring-line-strong hover:bg-canvas'),
                      )}
                    >
                      <input
                        type="radio"
                        name="species"
                        value={option.key}
                        checked={species === option.key}
                        disabled={status.locked}
                        onChange={() => {
                          setSpecies(option.key)
                          setCoat(option.coat)
                        }}
                        className="sr-only"
                      />
                      <PetPortrait species={option.key} coat={coatColor(catalog, option.coat)} className={clsx('size-10', status.locked && 'opacity-60 grayscale')} />
                      <span className="min-w-0">
                        <span className="block truncate text-sm font-semibold">{option.name}</span>
                        {status.locked && (
                          <span className="flex items-center gap-1 text-xs text-muted">
                            <Lock aria-hidden="true" className="size-3" />
                            Level {option.min_level}
                          </span>
                        )}
                      </span>
                    </label>
                  )
                })}
              </div>
              <p className="mt-2 text-xs text-muted">More creatures unlock as your eco level rises. You can change your pet into any unlocked one later.</p>
            </fieldset>

            <CoatPicker catalog={catalog} value={coat} onChange={setCoat} />

            <div>
              <TextField
                label="Name"
                required
                maxLength={24}
                value={name}
                onChange={(event) => setName(event.target.value)}
                error={error?.field?.('name')}
                hint="Up to 24 letters or numbers. You can rename it later."
              />
              <div className="mt-2 flex flex-wrap gap-1.5">
                {(NAME_IDEAS[species] ?? NAME_IDEAS.dog).map((idea) => (
                  <button
                    key={idea}
                    type="button"
                    onClick={() => setName(idea)}
                    className="rounded-full bg-canvas px-2.5 py-1 text-xs font-semibold text-ink-soft ring-1 ring-line ring-inset hover:bg-brand-50 hover:text-brand-700"
                  >
                    {idea}
                  </button>
                ))}
              </div>
            </div>

            {error && !error.field?.('name') && <p className="text-sm font-medium text-danger-700">{petError(error)}</p>}

            <Button type="submit" size="lg" icon={PawPrint} loading={action.isPending} disabled={!trimmed} className="w-full">
              Adopt {trimmed || 'my pet'}
            </Button>
          </form>
        </Card>
      </div>

      <HowToEarn />
    </div>
  )
}

function CoatPicker({ catalog, value, onChange, disabled = false }) {
  return (
    <fieldset disabled={disabled}>
      <legend className="text-sm font-medium text-ink">Coat</legend>
      <div className="mt-2 flex flex-wrap gap-2">
        {catalog.coats.map((coat) => (
          <label key={coat.key} title={coat.name} className="cursor-pointer">
            <input type="radio" name="coat" value={coat.key} checked={value === coat.key} onChange={() => onChange(coat.key)} className="peer sr-only" />
            <span
              className="block size-9 rounded-full ring-2 ring-line ring-offset-2 ring-offset-surface transition-shadow peer-checked:ring-brand-500 peer-focus-visible:ring-brand-500"
              style={{ backgroundColor: coat.color }}
            />
            <span className="sr-only">{coat.name}</span>
          </label>
        ))}
      </div>
    </fieldset>
  )
}

/** The pet's home: the 3D stage, its wellbeing, and everything to do with it. */
function PetHome({ state }) {
  const { pet, owner, catalog } = state
  const { user } = useAuth()
  const toast = useToast()
  const { celebrate, burst } = useCelebration()
  const action = usePetAction()
  const viewer = useRef(null)
  const timer = useRef(null)
  const care = useRef(null)
  const [tab, setTab] = useState('food')
  const [line, setLine] = useState(() => encouragement({ pathname: '/app/pet', pet, owner, catalog, user }))
  const progress = evolutionProgress(pet, owner)
  const coat = coatColor(catalog, pet.coat)

  useEffect(() => () => clearTimeout(timer.current), [])

  const run = (request, { reaction, detail, say, success }) =>
    action.mutate(request, {
      onSuccess: (next) => {
        if (reaction) viewer.current?.react(reaction, detail)
        if (say) setLine(typeof say === 'function' ? say(next) : say)
        success?.(next)
      },
      onError: (error) => toast.error(petError(error)),
    })

  const feed = (food) =>
    run(
      { method: 'post', path: '/pet/feed', body: { food: food.key } },
      { reaction: 'eat', detail: food.key, say: `Yum! Thank you for the ${food.name.toLowerCase()}!`, success: () => toast.success(`${pet.name} enjoyed the ${food.name.toLowerCase()} · −${food.cost} EcoPoints`) },
    )

  const play = () => run({ method: 'post', path: '/pet/play' }, { reaction: 'play', say: (next) => (next.pet.plays_left > 0 ? 'That was fun! Again?' : 'That was the best day! I need a nap now.') })

  const evolve = () =>
    run(
      { method: 'post', path: '/pet/evolve' },
      {
        reaction: 'evolve',
        say: (next) => `Look at me! I'm a ${next.pet.stage.name} now!`,
        success: (next) => {
          burst()
          timer.current = setTimeout(
            () =>
              celebrate({
                tone: 'trophy',
                icon: Sparkles,
                eyebrow: 'Evolution',
                title: `${next.pet.name} became a ${next.pet.stage.name}!`,
                message: next.pet.next_stage
                  ? `Keep caring for the environment: at ${levelName(next.pet.next_stage.min_level)} with ${formatNumber(next.pet.next_stage.min_growth)} growth, ${next.pet.name} can become a ${next.pet.next_stage.name}.`
                  : `${next.pet.name} reached the final stage. Thank you for everything you do for your community.`,
              }),
            1800,
          )
        },
      },
    )

  const tabs = [
    { value: 'food', label: 'Food' },
    { value: 'outfits', label: 'Outfits' },
    { value: 'forms', label: 'Forms' },
    { value: 'evolution', label: 'Evolution' },
    { value: 'settings', label: 'Settings' },
  ]

  return (
    <div className="space-y-5">
      <PageHeader
        title={`${pet.name}'s home`}
        subtitle={`${SPECIES_LABELS[pet.species]} · ${pet.stage.name} · ${MOOD_LABELS[pet.mood] ?? 'Content'}`}
        actions={
          <span className="palette-light inline-flex items-center gap-2 rounded-full bg-sun-100 px-3 py-1.5 text-sm font-bold text-sun-900 shadow-sm">
            <Coins aria-hidden="true" className="size-4" />
            {formatNumber(owner.balance)} EcoPoints · Level {owner.level.level}
          </span>
        }
      />

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-5">
          <section className="card overflow-hidden">
            <div className="relative h-80 bg-gradient-to-b from-water-50 to-brand-50 sm:h-[26rem]">
              <PetViewer
                ref={viewer}
                species={pet.species}
                coat={coat}
                stage={pet.stage.number}
                hat={pet.hat}
                neck={pet.neck}
                mood={pet.mood}
                scenery
                interactive
                onBoop={() => setLine(encouragement({ pathname: '/app/pet', pet, owner, catalog, user }))}
                label={`${pet.name}, your ${pet.stage.name.toLowerCase()} ${SPECIES_LABELS[pet.species].toLowerCase()}`}
              />
              {line && (
                <p aria-live="polite" className="absolute top-3 left-3 max-w-[16rem] animate-pop-in rounded-2xl rounded-bl-sm bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-[var(--shadow-raised)] ring-1 ring-line sm:top-4 sm:left-4">
                  {line}
                </p>
              )}
              <span className="absolute top-3 right-3 sm:top-4 sm:right-4">
                <Badge tone={pet.stage.number >= 4 ? 'sun' : 'brand'}>
                  Stage {pet.stage.number} · {pet.stage.name}
                </Badge>
              </span>
              <p className="pointer-events-none absolute inset-x-0 bottom-3 text-center">
                <span className="rounded-full bg-surface/85 px-2.5 py-1 text-xs font-medium text-ink-soft shadow-sm">Drag to turn · tap {pet.name} to say hi</span>
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2 border-t border-line p-4">
              <Button variant="secondary" icon={Gamepad2} onClick={play} disabled={action.isPending || pet.plays_left === 0}>
                Play ({pet.plays_left} left today)
              </Button>
              {pet.next_stage && (
                <Button icon={Sparkles} onClick={evolve} disabled={action.isPending || !pet.can_evolve} className={clsx(pet.can_evolve && 'animate-pulse')}>
                  {pet.can_evolve ? `Evolve into ${pet.next_stage.name}` : `Evolve (${pet.next_stage.name})`}
                </Button>
              )}
              <Button
                variant="ghost"
                icon={Utensils}
                onClick={() => {
                  setTab('food')
                  care.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                }}
              >
                Feed
              </Button>
            </div>
          </section>

          <Card title="Wellbeing" description={`Happy pets grow ${catalog.rules.happy_growth_percent - 100}% faster from food. Fullness and happiness fall a little every hour.`}>
            <div className="space-y-4">
              <Meter label="Fullness" value={pet.fullness} icon={Utensils} tone="sun" hint={pet.fullness < 25 ? 'Hungry' : pet.fullness >= catalog.rules.full_at ? 'Full' : null} />
              <Meter label="Happiness" value={pet.happiness} icon={Heart} tone="coral" hint={pet.happiness >= catalog.rules.happy_at ? 'Growth bonus' : null} />
            </div>
          </Card>

          {progress ? (
            <Card title={`Next: ${progress.next.name}`} description="Your eco level and the growth meals give unlock each stage.">
              <Meter label="Growth" value={progress.percent} icon={Sprout} tone="brand" valueText={`${formatNumber(pet.growth)} / ${formatNumber(progress.next.min_growth)}`} />
              <ul className="mt-4 space-y-2 text-sm">
                <Requirement met={progress.levelMet}>
                  Eco level {progress.levelNeeded} · {progress.levelNeededName}
                  {!progress.levelMet && owner.level.next_name && <span className="text-muted"> ({formatNumber(owner.level.next_min - owner.level.points)} EcoPoints to your next level)</span>}
                </Requirement>
                <Requirement met={progress.growthMet}>
                  {formatNumber(progress.next.min_growth)} growth
                  {!progress.growthMet && <span className="text-muted"> ({formatNumber(progress.growthNeeded)} to go)</span>}
                </Requirement>
              </ul>
            </Card>
          ) : (
            <Card title="Final stage reached">
              <p className="text-sm text-ink-soft">{pet.name} is a {pet.stage.name}. Keep caring for your community to keep it happy.</p>
            </Card>
          )}
        </div>

        <div ref={care} className="min-w-0 scroll-mt-20 space-y-5">
          <Tabs tabs={tabs} value={tab} onChange={setTab} label={`${pet.name}'s care`} />
          {tab === 'food' && <FoodPanel state={state} busy={action.isPending} onFeed={feed} />}
          {tab === 'outfits' && <OutfitPanel state={state} action={action} run={run} />}
          {tab === 'forms' && <FormsPanel state={state} action={action} run={run} />}
          {tab === 'evolution' && <EvolutionPath state={state} />}
          {tab === 'settings' && <PetSettings state={state} action={action} run={run} />}
          <HowToEarn />
        </div>
      </div>
    </div>
  )
}

const METER_TONES = {
  sun: 'from-sun-300 to-sun-500',
  coral: 'from-coral-300 to-coral-500',
  brand: 'from-brand-400 to-lagoon-500',
}

function Meter({ label, value, icon: Icon, tone, hint, valueText }) {
  return (
    <div>
      <div className="flex items-center justify-between gap-2 text-sm">
        <span className="inline-flex items-center gap-1.5 font-semibold text-ink">
          <Icon aria-hidden="true" className="size-4 text-muted" />
          {label}
          {hint && <span className="text-xs font-medium text-muted">· {hint}</span>}
        </span>
        <span className="tabular text-xs font-semibold text-muted">{valueText ?? `${value}%`}</span>
      </div>
      <div className="mt-1.5 h-2.5 overflow-hidden rounded-full bg-canvas ring-1 ring-line ring-inset" role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={value}>
        <div className={clsx('h-full rounded-full bg-gradient-to-r transition-[width] duration-700', METER_TONES[tone])} style={{ width: `${value}%` }} />
      </div>
    </div>
  )
}

function Requirement({ met, children }) {
  return (
    <li className="flex items-start gap-2">
      <span className={clsx('mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full', met ? 'bg-brand-100 text-brand-700' : 'bg-canvas text-faint ring-1 ring-line ring-inset')}>
        {met ? <Check aria-hidden="true" className="size-3.5" /> : <Lock aria-hidden="true" className="size-3" />}
      </span>
      <span className={met ? 'text-ink' : 'text-ink-soft'}>
        <span className="sr-only">{met ? 'Done: ' : 'Not yet: '}</span>
        {children}
      </span>
    </li>
  )
}

function FoodPanel({ state, busy, onFeed }) {
  const { pet, owner, catalog } = state

  return (
    <Card title="Food" description="Meals cost EcoPoints from your balance. Spending never lowers your eco level or leaderboard rank.">
      <ul className="space-y-3">
        {catalog.foods.map((food) => {
          const status = foodState(food, pet, owner, catalog.rules)
          const Icon = FOOD_ICONS[food.key] ?? Utensils
          return (
            <li key={food.key} className={clsx('flex items-start gap-3 rounded-xl p-3 ring-1 ring-line ring-inset', status.locked && 'bg-canvas')}>
              <span className={clsx('palette-light inline-flex size-11 shrink-0 items-center justify-center rounded-xl', status.locked ? 'bg-canvas text-faint' : 'bg-sun-100 text-sun-800')}>
                {status.locked ? <Lock aria-hidden="true" className="size-5" /> : <Icon aria-hidden="true" className="size-5" />}
              </span>
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-ink">{food.name}</p>
                <p className="text-xs text-muted">{food.description}</p>
                <p className="mt-1 text-xs font-medium text-ink-soft">
                  +{food.growth} growth · +{food.fullness} fullness · +{food.happiness} happiness
                </p>
                {status.reason && <p className="mt-1 text-xs font-medium text-attention-700">{status.reason}</p>}
              </div>
              <Button size="sm" icon={Coins} onClick={() => onFeed(food)} disabled={busy || Boolean(status.reason)} aria-label={`Feed ${food.name} for ${food.cost} EcoPoints`}>
                {food.cost}
              </Button>
            </li>
          )
        })}
      </ul>
    </Card>
  )
}

function OutfitPanel({ state, action, run }) {
  const { pet, owner, catalog } = state
  const [buying, setBuying] = useState(null)

  const wear = (outfit) => run({ method: 'patch', path: '/pet', body: { [outfit.slot]: outfit.key } }, { reaction: 'outfit', say: 'How do I look?' })
  const takeOff = (outfit) => run({ method: 'patch', path: '/pet', body: { [outfit.slot]: null } }, {})
  const unlock = (outfit) =>
    run(
      { method: 'post', path: '/pet/outfits', body: { outfit: outfit.key } },
      { reaction: 'outfit', say: `I love my new ${outfit.name.toLowerCase()}!`, success: () => setBuying(null) },
    )

  const groups = [
    { slot: 'hat', title: 'Hats' },
    { slot: 'neck', title: 'Neckwear' },
  ]

  return (
    <Card title="Outfits" description="Some are free; the rest you unlock once with EcoPoints. Better outfits open up at higher eco levels.">
      <div className="space-y-5">
        {groups.map((group) => (
          <section key={group.slot}>
            <h3 className="text-sm font-bold text-ink">{group.title}</h3>
            <ul className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
              {catalog.outfits
                .filter((outfit) => outfit.slot === group.slot)
                .map((outfit) => {
                  const status = outfitState(outfit, pet, owner)
                  return (
                    <li key={outfit.key} className={clsx('flex items-center justify-between gap-2 rounded-xl p-3 ring-1 ring-inset', status.equipped ? 'bg-brand-50 ring-brand-300' : 'ring-line')}>
                      <div className="min-w-0">
                        <p className="truncate text-sm font-semibold text-ink">{outfit.name}</p>
                        <p className="text-xs text-muted">
                          {status.status === 'locked' ? `Level ${outfit.min_level} · ${levelName(outfit.min_level)}` : outfit.cost === 0 ? 'Free' : status.owned ? 'Unlocked' : `${outfit.cost} EcoPoints`}
                        </p>
                      </div>
                      {status.status === 'equipped' && (
                        <Button size="sm" variant="ghost" onClick={() => takeOff(outfit)} disabled={action.isPending}>
                          Take off
                        </Button>
                      )}
                      {status.status === 'owned' && (
                        <Button size="sm" variant="secondary" icon={Shirt} onClick={() => wear(outfit)} disabled={action.isPending}>
                          Wear
                        </Button>
                      )}
                      {status.status === 'buy' && (
                        <Button size="sm" icon={Coins} onClick={() => setBuying(outfit)} disabled={action.isPending || !status.affordable} aria-label={`Unlock ${outfit.name} for ${outfit.cost} EcoPoints`}>
                          {outfit.cost}
                        </Button>
                      )}
                      {status.status === 'locked' && <Lock aria-label="Locked" className="size-4 shrink-0 text-faint" />}
                    </li>
                  )
                })}
            </ul>
          </section>
        ))}
      </div>

      <ConfirmDialog
        open={Boolean(buying)}
        onClose={() => setBuying(null)}
        onConfirm={() => unlock(buying)}
        title={buying ? `Unlock the ${buying.name.toLowerCase()}?` : ''}
        message={buying ? `${buying.cost} EcoPoints come off your balance (${formatNumber(owner.balance)} now). ${pet.name} keeps it for good and puts it on right away.` : ''}
        confirmLabel="Unlock"
        loading={action.isPending}
      />
    </Card>
  )
}

/** Change into any species the owner's eco level has unlocked; free, and the pet keeps everything else. */
function FormsPanel({ state, action, run }) {
  const { pet, owner, catalog } = state
  const coat = coatColor(catalog, pet.coat)

  const transform = (species) => run({ method: 'patch', path: '/pet', body: { species: species.key } }, { reaction: 'evolve', say: `Ta-da! I'm a ${species.name} now!` })

  return (
    <Card title="Forms" description={`New creatures unlock as your eco level rises. Changing is free, and ${pet.name} keeps its stage, growth, and outfits.`}>
      <ul className="space-y-2">
        {catalog.species.map((species) => {
          const status = speciesState(species, owner)
          const current = pet.species === species.key
          return (
            <li key={species.key} className={clsx('flex items-center gap-3 rounded-xl p-3 ring-1 ring-inset', current ? 'bg-brand-50 ring-brand-300' : 'ring-line', status.locked && 'bg-canvas')}>
              <PetPortrait species={species.key} coat={status.locked ? coatColor(catalog, species.coat) : coat} stage={pet.stage.number} className={clsx('size-12', status.locked && 'opacity-60 grayscale')} />
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-ink">{species.name}</p>
                <p className="text-xs text-muted">{status.locked ? status.reason : species.description}</p>
              </div>
              {current && <Badge tone="brand">Now</Badge>}
              {!current && !status.locked && (
                <Button size="sm" variant="secondary" icon={Wand2} onClick={() => transform(species)} disabled={action.isPending} aria-label={`Change ${pet.name} into a ${species.name}`}>
                  Change
                </Button>
              )}
              {status.locked && <Lock aria-label="Locked" className="size-4 shrink-0 text-faint" />}
            </li>
          )
        })}
      </ul>
    </Card>
  )
}

function EvolutionPath({ state }) {
  const { pet, catalog } = state
  const coat = coatColor(catalog, pet.coat)

  return (
    <Card title="Evolution path" description="Each stage needs an eco level and growth from meals. Evolving fills your pet with joy.">
      <ol className="space-y-3">
        {catalog.stages.map((stage) => {
          const status = stageStatus(stage.number, pet)
          return (
            <li key={stage.key} className={clsx('flex items-center gap-3 rounded-xl p-3 ring-1 ring-inset', status === 'current' ? 'bg-brand-50 ring-brand-300' : 'ring-line', status === 'later' && 'opacity-70')}>
              <PetPortrait species={pet.species} coat={coat} stage={stage.number} className={clsx('size-11', status === 'later' && 'grayscale')} />
              <div className="min-w-0 flex-1">
                <p className="font-semibold text-ink">
                  {stage.number}. {stage.name}
                </p>
                <p className="text-xs text-muted">{stage.number === 1 ? 'Where every pet starts' : `Level ${stage.min_level} · ${levelName(stage.min_level)} and ${formatNumber(stage.min_growth)} growth`}</p>
              </div>
              {status === 'done' && <Badge tone="success">Done</Badge>}
              {status === 'current' && <Badge tone="brand">Now</Badge>}
              {status === 'next' && <Badge tone={pet.can_evolve ? 'sun' : 'neutral'}>{pet.can_evolve ? 'Ready!' : 'Next'}</Badge>}
            </li>
          )
        })}
      </ol>
    </Card>
  )
}

function PetSettings({ state, action, run }) {
  const { pet, catalog } = state
  const [name, setName] = useState(pet.name)
  const trimmed = name.trim()

  return (
    <Card title="Settings">
      <div className="space-y-5">
        <form
          className="flex items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault()
            run({ method: 'patch', path: '/pet', body: { name: trimmed } }, { say: (next) => `${next.pet.name}? I love it!` })
          }}
        >
          <TextField label="Name" maxLength={24} value={name} onChange={(event) => setName(event.target.value)} className="flex-1" />
          <Button type="submit" variant="secondary" disabled={action.isPending || !trimmed || trimmed === pet.name}>
            Rename
          </Button>
        </form>

        <CoatPicker catalog={catalog} value={pet.coat} disabled={action.isPending} onChange={(coat) => run({ method: 'patch', path: '/pet', body: { coat } }, { reaction: 'outfit' })} />

        <Checkbox
          label={`Show ${pet.name} around the app`}
          description={`${pet.name} walks with you across the community pages with tips and encouragement.`}
          checked={pet.show_companion}
          disabled={action.isPending}
          onChange={(event) => run({ method: 'patch', path: '/pet', body: { show_companion: event.target.checked } }, {})}
        />
      </div>
    </Card>
  )
}

/** Where EcoPoints come from, with links to each. */
function HowToEarn() {
  const { features } = useSettings()
  const ways = [
    { to: '/app/report', icon: CirclePlus, label: 'Report a concern', detail: 'Points when MENRO verifies it', show: true },
    { to: '/app/missions', icon: Trophy, label: 'Join missions', detail: 'Challenges pay out when completed', show: features.challenges },
    { to: '/app/events', icon: CalendarDays, label: 'Attend eco events', detail: 'Points when MENRO checks you in', show: features.events },
    { to: '/app/gallery/new', icon: Camera, label: 'Share a clean-up', detail: 'Points when it is approved', show: features.gallery },
  ].filter((way) => way.show)

  return (
    <Card title="Earn EcoPoints" description="Food and outfits are paid for with EcoPoints you earn helping the environment.">
      <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
        {ways.map((way) => (
          <li key={way.to}>
            <Link to={way.to} className="group flex items-center gap-3 rounded-xl p-2.5 ring-1 ring-line transition-colors ring-inset hover:bg-brand-50">
              <span className="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-700 transition-transform group-hover:scale-105">
                <way.icon aria-hidden="true" className="size-4.5" />
              </span>
              <span className="min-w-0">
                <span className="block text-sm font-semibold text-ink">{way.label}</span>
                <span className="block text-xs text-muted">{way.detail}</span>
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </Card>
  )
}
