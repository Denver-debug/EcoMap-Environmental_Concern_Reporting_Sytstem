import { PawPrint, Sparkles } from 'lucide-react'
import { Link } from 'react-router'
import { Card, CardLink } from '../../components/ui/Card'
import { Skeleton } from '../../components/ui/feedback'
import { coatColor, evolutionProgress, MOOD_LABELS, SPECIES_LABELS } from '../../lib/pets'
import { PetPortrait } from './PetPortrait'
import { usePet, usePetsEnabled } from './usePet'

/** The pet on the home page: how it is doing, or an invitation to adopt one. */
export function PetDashboardCard() {
  const enabled = usePetsEnabled()
  const query = usePet()

  if (!enabled) return null
  if (query.isLoading) return <Skeleton className="h-36 w-full" />
  if (!query.data) return null

  const { pet, owner, catalog } = query.data

  if (!pet) {
    return (
      <Card title="Adopt an eco pet" description="A dog or cat that grows as you care for the environment, with more creatures to unlock.">
        <Link to="/app/pet" className="group flex items-center gap-3">
          <span className="flex -space-x-3">
            <PetPortrait species="dog" coat={coatColor(catalog, 'ash')} className="size-14 transition-transform group-hover:-rotate-6" />
            <PetPortrait species="cat" coat={coatColor(catalog, 'ginger')} className="size-14 transition-transform group-hover:rotate-6" />
          </span>
          <span className="min-w-0 text-sm text-ink-soft">
            Feed it with EcoPoints, dress it up, and help it evolve as your eco level grows.
            <span className="mt-1 flex items-center gap-1 font-semibold text-brand-700">
              <PawPrint aria-hidden="true" className="size-4" />
              Choose your pet
            </span>
          </span>
        </Link>
      </Card>
    )
  }

  const progress = evolutionProgress(pet, owner)

  return (
    <Card title={`${pet.name} · ${pet.stage.name}`} actions={<CardLink to="/app/pet">Visit</CardLink>}>
      <Link to="/app/pet" className="group flex items-center gap-3">
        <PetPortrait species={pet.species} coat={coatColor(catalog, pet.coat)} stage={pet.stage.number} mood={pet.mood} className="size-16 transition-transform group-hover:scale-105" />
        <div className="min-w-0 flex-1 space-y-2">
          <p className="text-sm text-muted">
            {SPECIES_LABELS[pet.species]} · {MOOD_LABELS[pet.mood] ?? 'Content'}
          </p>
          <MiniMeter label="Fullness" value={pet.fullness} className="from-sun-300 to-sun-500" />
          <MiniMeter label="Happiness" value={pet.happiness} className="from-coral-300 to-coral-500" />
          {pet.can_evolve ? (
            <p className="palette-light inline-flex items-center gap-1 rounded-full bg-sun-100 px-2 py-0.5 text-xs font-bold text-sun-900">
              <Sparkles aria-hidden="true" className="size-3.5" />
              Ready to evolve into a {pet.next_stage.name}!
            </p>
          ) : (
            progress && <MiniMeter label={`Growth to ${progress.next.name}`} value={progress.percent} className="from-brand-400 to-lagoon-500" />
          )}
        </div>
      </Link>
    </Card>
  )
}

function MiniMeter({ label, value, className }) {
  return (
    <div>
      <div className="flex justify-between text-xs font-medium text-ink-soft">
        <span>{label}</span>
        <span className="tabular text-muted">{value}%</span>
      </div>
      <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-canvas" role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={value}>
        <div className={`h-full rounded-full bg-gradient-to-r ${className}`} style={{ width: `${value}%` }} />
      </div>
    </div>
  )
}
