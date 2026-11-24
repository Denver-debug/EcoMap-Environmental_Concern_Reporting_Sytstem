import { Minus, Sparkles, X } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { cheer, coatColor, encouragement, PET_EVENT } from '../../lib/pets'
import { PetPortrait } from './PetPortrait'
import { PetViewer } from './PetViewer'
import { usePet, usePetsEnabled } from './usePet'

const MINIMIZED_KEY = 'ecomap.pet.minimized'

function readMinimized() {
  try {
    return window.sessionStorage.getItem(MINIMIZED_KEY) === '1'
  } catch {
    return false
  }
}

function writeMinimized(value) {
  try {
    window.sessionStorage.setItem(MINIMIZED_KEY, value ? '1' : '0')
  } catch {
    // Not remembered: the pet comes back on the next page load.
  }
}

/**
 * The pet that walks with the resident across the community pages: a
 * line of encouragement on each page, a cheer after every celebration,
 * and a tap for another line. It can be tucked away for the session, or
 * turned off in the pet's settings. Not shown on the pet's own page.
 */
export function PetCompanion() {
  const enabled = usePetsEnabled()
  const { user } = useAuth()
  const location = useLocation()
  const query = usePet()
  const state = query.data
  const pet = state?.pet
  const viewer = useRef(null)
  const hideTimer = useRef(null)
  const latest = useRef(null)
  const [minimized, setMinimized] = useState(readMinimized)
  const [line, setLine] = useState(null)
  const hidden = !enabled || !pet || !pet.show_companion || location.pathname.startsWith('/app/pet')

  useEffect(() => {
    latest.current = { state, user, pathname: location.pathname }
  })

  const say = useCallback((text) => {
    setLine(text)
    clearTimeout(hideTimer.current)
    hideTimer.current = setTimeout(() => setLine(null), 9000)
  }, [])

  const nextLine = useCallback(() => {
    const current = latest.current
    if (!current?.state?.pet) return null
    return encouragement({ pathname: current.pathname, pet: current.state.pet, owner: current.state.owner, catalog: current.state.catalog, user: current.user })
  }, [])

  useEffect(() => () => clearTimeout(hideTimer.current), [])

  // A fresh line shortly after each page opens.
  useEffect(() => {
    if (hidden || minimized) return undefined
    const timer = setTimeout(() => {
      const text = nextLine()
      if (text) say(text)
    }, 1200)
    return () => clearTimeout(timer)
  }, [location.pathname, hidden, minimized, nextLine, say])

  // Cheer along with the app's celebrations.
  useEffect(() => {
    const onPetEvent = (event) => {
      if (event.detail?.kind !== 'cheer' || !latest.current?.state?.pet) return
      viewer.current?.react('cheer')
      say(cheer(latest.current.state.pet))
    }
    window.addEventListener(PET_EVENT, onPetEvent)
    return () => window.removeEventListener(PET_EVENT, onPetEvent)
  }, [say])

  if (hidden) return null

  const coat = coatColor(state.catalog, pet.coat)
  const minimize = (value) => {
    setMinimized(value)
    writeMinimized(value)
    if (value) setLine(null)
  }

  return (
    <aside
      aria-label={`${pet.name}, your eco pet`}
      className="pointer-events-none fixed bottom-[calc(5.25rem+env(safe-area-inset-bottom))] left-3 z-[1010] flex flex-col items-start gap-1.5 lg:bottom-5 lg:left-5 print:hidden"
    >
      {line && !minimized && (
        <div aria-live="polite" className="pointer-events-auto relative max-w-[15.5rem] animate-pop-in rounded-2xl rounded-bl-sm bg-surface py-2.5 pr-8 pl-3.5 text-sm text-ink shadow-[var(--shadow-raised)] ring-1 ring-line">
          <p className="font-medium">{line}</p>
          <Link to="/app/pet" className="mt-1 inline-flex text-xs font-semibold text-brand-700 hover:underline">
            Visit {pet.name}
          </Link>
          <button
            type="button"
            onClick={() => setLine(null)}
            aria-label="Dismiss message"
            className="absolute top-1.5 right-1.5 inline-flex size-6 items-center justify-center rounded-full text-muted hover:bg-canvas hover:text-ink"
          >
            <X aria-hidden="true" className="size-3.5" />
          </button>
        </div>
      )}

      {minimized ? (
        <button
          type="button"
          onClick={() => minimize(false)}
          aria-label={`Show ${pet.name}`}
          title={`Show ${pet.name}`}
          className="pointer-events-auto inline-flex size-12 items-center justify-center rounded-full bg-surface shadow-[var(--shadow-raised)] ring-1 ring-line transition-transform hover:scale-105"
        >
          <PetPortrait species={pet.species} coat={coat} stage={pet.stage.number} mood={pet.mood} className="size-10" />
        </button>
      ) : (
        <div className="pointer-events-auto relative size-20 sm:size-28">
          <button
            type="button"
            onClick={() => {
              viewer.current?.react('boop')
              const text = nextLine()
              if (text) say(text)
            }}
            aria-label={`Pet ${pet.name}`}
            className="block size-full rounded-full focus-visible:ring-3 focus-visible:ring-brand-300 focus-visible:outline-none"
          >
            <PetViewer
              ref={viewer}
              species={pet.species}
              coat={coat}
              stage={pet.stage.number}
              hat={pet.hat}
              neck={pet.neck}
              mood={pet.mood}
              maxFps={30}
              label={`${pet.name}, your eco pet`}
            />
          </button>
          {pet.can_evolve && (
            <Link
              to="/app/pet"
              aria-label={`${pet.name} is ready to evolve`}
              title="Ready to evolve!"
              className="palette-light absolute -top-1 left-0 inline-flex size-7 animate-bounce items-center justify-center rounded-full bg-sun-300 text-sun-900 shadow-md"
            >
              <Sparkles aria-hidden="true" className="size-4" />
            </Link>
          )}
          <button
            type="button"
            onClick={() => minimize(true)}
            aria-label={`Tuck ${pet.name} away for now`}
            title="Tuck away"
            className="absolute top-0 right-0 inline-flex size-6 items-center justify-center rounded-full bg-surface text-muted shadow-sm ring-1 ring-line hover:text-ink"
          >
            <Minus aria-hidden="true" className="size-3.5" />
          </button>
        </div>
      )}
    </aside>
  )
}
