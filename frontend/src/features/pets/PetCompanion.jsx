import clsx from 'clsx'
import { Minus, Sparkles, X } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import { useAuth } from '../../hooks/useAuth'
import { cheer, coatColor, encouragement, PET_EVENT, prefersReducedMotion } from '../../lib/pets'
import { PetPortrait } from './PetPortrait'
import { PetViewer } from './PetViewer'
import { usePet, usePetsEnabled } from './usePet'

const MINIMIZED_KEY = 'ecomap.pet.minimized'

/** Gap kept between the pet and the edges of the window, in pixels. */
const EDGE = 12

/** Walking speed in pixels per second, by mood. */
const SPEEDS = { happy: 72, okay: 56, hungry: 34, sad: 34 }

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

const between = (min, max) => min + Math.random() * (max - min)

/**
 * The pet that walks with the resident across the community pages. It
 * strolls along the bottom of the window, sits down for a while, and
 * stops to say a line of encouragement on each page or cheer after every
 * celebration. Tap it for another line, or pick it up and drop it
 * somewhere else. It can be tucked away for the session, or turned off in
 * the pet's settings. Not shown on the pet's own page.
 */
export function PetCompanion() {
  const enabled = usePetsEnabled()
  const { user } = useAuth()
  const location = useLocation()
  const query = usePet()
  const state = query.data
  const pet = state?.pet
  const viewer = useRef(null)
  const box = useRef(null)
  const hideTimer = useRef(null)
  const latest = useRef(null)
  // Where the pet is and what it is doing; changed every frame, so kept out of React state.
  const walker = useRef({ x: EDGE, target: null, restUntil: 0, facing: 1, moving: false, lift: 0, fall: 0, hovered: false, drag: null, dragged: false })
  const [minimized, setMinimized] = useState(readMinimized)
  const [line, setLine] = useState(null)
  const [onRight, setOnRight] = useState(false)
  const [reducedMotion] = useState(prefersReducedMotion)
  const hidden = !enabled || !pet || !pet.show_companion || location.pathname.startsWith('/app/pet')

  useEffect(() => {
    latest.current = { state, user, pathname: location.pathname, line }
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

  // Stroll: pick a spot along the bottom, walk there, sit a while, repeat.
  // The pet stops while it talks, while the pointer is on it, and while
  // it is carried; dropped, it falls back to the ground.
  useEffect(() => {
    if (hidden || minimized) return undefined
    const walk = walker.current
    let frame = 0
    let last = performance.now()
    let reported = null
    let side = null
    if (box.current) box.current.style.transform = `translate3d(${walk.x}px, ${-walk.lift}px, 0)`

    const report = (next) => {
      const key = `${next.moving}|${next.facing}|${next.carried}|${next.speed}`
      if (key === reported) return
      reported = key
      viewer.current?.setLocomotion(next)
    }

    const step = (time) => {
      frame = requestAnimationFrame(step)
      const dt = Math.min(0.1, (time - last) / 1000)
      last = time
      const node = box.current
      if (!node || document.hidden) return

      const maxX = Math.max(EDGE, window.innerWidth - node.offsetWidth - EDGE)
      const mood = latest.current?.state?.pet?.mood ?? 'okay'
      const speed = SPEEDS[mood] ?? SPEEDS.okay
      const busy = Boolean(latest.current?.line) || walk.hovered

      if (walk.drag) {
        walk.target = null
        walk.restUntil = time + between(2500, 5000)
      } else if (walk.lift > 0 || walk.fall !== 0) {
        // Falling after a drop, with one small bounce.
        walk.fall -= 2600 * dt
        walk.lift += walk.fall * dt
        if (walk.lift <= 0) {
          walk.lift = 0
          walk.fall = walk.fall < -500 ? -walk.fall * 0.25 : 0
        }
      } else if (reducedMotion || busy) {
        walk.target = null
        walk.restUntil = Math.max(walk.restUntil, time + 1500)
      } else if (walk.target === null && time > walk.restUntil) {
        const span = maxX - EDGE
        let target = between(EDGE, maxX)
        if (Math.abs(target - walk.x) < span * 0.2) target = walk.x < EDGE + span / 2 ? between(walk.x + span * 0.25, maxX) : between(EDGE, walk.x - span * 0.25)
        walk.target = Math.min(maxX, Math.max(EDGE, target))
        walk.facing = walk.target > walk.x ? 1 : -1
      } else if (walk.target !== null) {
        const distance = walk.target - walk.x
        if (Math.abs(distance) < 2) {
          walk.target = null
          walk.restUntil = time + between(4000, 10000) * (mood === 'hungry' || mood === 'sad' ? 2 : 1)
        } else {
          walk.x += Math.sign(distance) * Math.min(Math.abs(distance), speed * dt)
        }
      }

      walk.x = Math.min(maxX, Math.max(EDGE, walk.x))
      walk.moving = walk.target !== null && !walk.drag
      node.style.transform = `translate3d(${walk.x}px, ${-walk.lift}px, 0)`
      report({ moving: walk.moving, facing: walk.facing, speed: speed / SPEEDS.happy, carried: Boolean(walk.drag) || walk.lift > 0 })

      const right = walk.x + node.offsetWidth / 2 > window.innerWidth / 2
      if (right !== side) {
        side = right
        setOnRight(right)
      }
    }

    frame = requestAnimationFrame(step)
    return () => cancelAnimationFrame(frame)
  }, [hidden, minimized, reducedMotion])

  if (hidden) return null

  const coat = coatColor(state.catalog, pet.coat)
  const minimize = (value) => {
    setMinimized(value)
    writeMinimized(value)
    if (value) setLine(null)
  }

  // Pick up and drop: the pet follows the pointer once it moves a few pixels.
  const onPointerDown = (event) => {
    if (event.button !== 0 || reducedMotion) return
    const walk = walker.current
    walk.drag = { pointerX: event.clientX, pointerY: event.clientY, x: walk.x, lift: walk.lift, moved: false }
    walk.dragged = false
    event.currentTarget.setPointerCapture?.(event.pointerId)
  }
  const onPointerMove = (event) => {
    const walk = walker.current
    const drag = walk.drag
    if (!drag) return
    const dx = event.clientX - drag.pointerX
    const dy = event.clientY - drag.pointerY
    if (!drag.moved && Math.hypot(dx, dy) < 6) return
    drag.moved = true
    walk.x = drag.x + dx
    walk.lift = Math.max(0, drag.lift - dy)
    walk.fall = 0
    walk.facing = dx >= 0 ? 1 : -1
  }
  const onPointerUp = () => {
    const walk = walker.current
    if (!walk.drag) return
    walk.dragged = walk.drag.moved
    walk.drag = null
    if (walk.dragged && walk.lift > 0) walk.fall = -1
  }

  return (
    <aside
      ref={box}
      aria-label={`${pet.name}, your eco pet`}
      className="pointer-events-none fixed bottom-[calc(5.25rem+env(safe-area-inset-bottom))] left-0 z-[1010] will-change-transform lg:bottom-3 print:hidden"
    >
      {line && !minimized && (
        <div
          aria-live="polite"
          className={clsx(
            'pointer-events-auto absolute bottom-full mb-1 w-max max-w-[15.5rem] animate-pop-in rounded-2xl bg-surface py-2.5 pr-8 pl-3.5 text-sm text-ink shadow-[var(--shadow-raised)] ring-1 ring-line',
            onRight ? 'right-2 rounded-br-sm' : 'left-2 rounded-bl-sm',
          )}
        >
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
        <div
          className="group pointer-events-auto relative size-24 sm:size-32"
          onPointerEnter={() => {
            walker.current.hovered = true
          }}
          onPointerLeave={() => {
            walker.current.hovered = false
          }}
        >
          <button
            type="button"
            onPointerDown={onPointerDown}
            onPointerMove={onPointerMove}
            onPointerUp={onPointerUp}
            onPointerCancel={onPointerUp}
            onClick={() => {
              // A drag ends in a click too; only a tap says hello.
              if (walker.current.dragged) {
                walker.current.dragged = false
                return
              }
              viewer.current?.react('boop')
              const text = nextLine()
              if (text) say(text)
            }}
            aria-label={`Pet ${pet.name}`}
            title={reducedMotion ? undefined : `Tap ${pet.name}, or drag to move`}
            className="block size-full cursor-grab touch-none rounded-full select-none focus-visible:ring-3 focus-visible:ring-brand-300 focus-visible:outline-none active:cursor-grabbing"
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
              furLayers={10}
              label={`${pet.name}, your eco pet`}
            />
          </button>
          {pet.can_evolve && (
            <Link
              to="/app/pet"
              aria-label={`${pet.name} is ready to evolve`}
              title="Ready to evolve!"
              className="palette-light absolute top-1 left-1 inline-flex size-7 animate-bounce items-center justify-center rounded-full bg-sun-300 text-sun-900 shadow-md"
            >
              <Sparkles aria-hidden="true" className="size-4" />
            </Link>
          )}
          <button
            type="button"
            onClick={() => minimize(true)}
            aria-label={`Tuck ${pet.name} away for now`}
            title="Tuck away"
            className="absolute top-1 right-1 inline-flex size-6 items-center justify-center rounded-full bg-surface text-muted opacity-0 shadow-sm ring-1 ring-line transition-opacity group-hover:opacity-100 hover:text-ink focus-visible:opacity-100 pointer-coarse:opacity-100"
          >
            <Minus aria-hidden="true" className="size-3.5" />
          </button>
        </div>
      )}
    </aside>
  )
}
