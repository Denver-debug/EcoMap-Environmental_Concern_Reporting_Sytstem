import clsx from 'clsx'
import { Check, Coins } from 'lucide-react'
import { useEffect, useId, useRef } from 'react'
import { confettiPieces, settled, stepPiece } from '../../lib/celebrations'
import { AnimatedNumber } from './AnimatedNumber'
import { Button } from './Button'
import { DynamicIcon } from './DynamicIcon'

const reducedMotion = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

/** Theme colours, read at launch so custom brand colours are used too. */
function confettiColors() {
  const style = getComputedStyle(document.documentElement)
  const colors = ['--color-brand-500', '--color-sun-400', '--color-lagoon-400', '--color-coral-400', '--color-water-400', '--color-sun-300']
    .map((name) => style.getPropertyValue(name).trim())
    .filter(Boolean)
  return colors.length ? colors : ['#05825a', '#ffc021', '#2bb3a3', '#ff7a59']
}

/**
 * Confetti drawn on a canvas that never takes clicks. Each change of
 * `burst` launches a new volley; nothing is drawn under reduced motion.
 */
export function ConfettiCanvas({ burst, className }) {
  const canvas = useRef(null)

  useEffect(() => {
    const node = canvas.current
    if (!burst || !node || reducedMotion()) return undefined

    const context = node.getContext('2d')
    if (!context) return undefined

    const ratio = Math.min(window.devicePixelRatio || 1, 2)
    const width = node.clientWidth
    const height = node.clientHeight
    node.width = width * ratio
    node.height = height * ratio
    context.scale(ratio, ratio)

    let pieces = confettiPieces(Math.min(160, Math.round(width / 6) + 60), width, height, confettiColors())
    let last = performance.now()
    let elapsed = 0
    let frame = requestAnimationFrame(function draw(now) {
      const dt = Math.min(0.05, (now - last) / 1000)
      last = now
      elapsed += dt
      pieces = pieces.map((piece) => stepPiece(piece, dt))
      context.clearRect(0, 0, width, height)

      for (const piece of pieces) {
        context.save()
        context.translate(piece.x, piece.y)
        context.rotate(piece.rotation)
        context.fillStyle = piece.color
        if (piece.shape === 'circle') {
          context.beginPath()
          context.arc(0, 0, piece.size / 2.4, 0, Math.PI * 2)
          context.fill()
        } else {
          context.fillRect(-piece.size / 2, -piece.size / 4, piece.size, piece.size / 2)
        }
        context.restore()
      }

      if (!settled(pieces, height, elapsed)) frame = requestAnimationFrame(draw)
      else context.clearRect(0, 0, width, height)
    })

    return () => {
      cancelAnimationFrame(frame)
      context.clearRect(0, 0, width, height)
    }
  }, [burst])

  return <canvas ref={canvas} aria-hidden="true" className={clsx('pointer-events-none fixed inset-0 h-full w-full', className)} />
}

const TONES = {
  success: { ring: 'bg-brand-400/40', disc: 'from-brand-400 to-lagoon-500 text-white', bar: 'from-brand-400 via-lagoon-400 to-sun-300' },
  points: { ring: 'bg-sun-300/50', disc: 'from-sun-300 to-sun-500 text-sun-900', bar: 'from-sun-300 via-coral-300 to-sun-400' },
  trophy: { ring: 'bg-sun-300/50', disc: 'from-sun-200 via-sun-400 to-coral-400 text-sun-900', bar: 'from-sun-300 via-coral-400 to-brand-400' },
  water: { ring: 'bg-water-300/40', disc: 'from-water-400 to-lagoon-500 text-white', bar: 'from-water-300 via-lagoon-400 to-brand-400' },
}

/**
 * A success moment: a badge that springs in with a burst ring and a check
 * that draws itself, the EcoPoints earned counting up, and confetti. It is
 * a modal dialog, so focus stays inside and Escape closes it.
 */
export function CelebrationDialog({ celebration, onClose }) {
  const ref = useRef(null)
  const titleId = useId()
  const tone = TONES[celebration.tone] ?? TONES.success
  const Icon = celebration.icon

  useEffect(() => {
    const dialog = ref.current
    if (dialog && !dialog.open) dialog.showModal()
    return () => {
      if (dialog?.open) dialog.close()
    }
  }, [])

  const actions = celebration.actions?.length ? celebration.actions : [{ label: 'Continue' }]

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(event) => {
        event.preventDefault()
        onClose()
      }}
      onClick={(event) => {
        if (event.target === ref.current) onClose()
      }}
      className="celebration fixed inset-0 m-0 hidden h-dvh max-h-none w-screen max-w-none items-center justify-center bg-transparent p-4 text-ink open:flex"
    >
      <ConfettiCanvas burst={celebration.id} className="absolute" />

      <div className="relative w-full max-w-sm animate-pop-in overflow-hidden rounded-3xl bg-surface text-center shadow-[var(--shadow-raised)] ring-1 ring-line">
        <div aria-hidden="true" className={clsx('h-1.5 bg-gradient-to-r', tone.bar)} />
        <div className="px-6 pt-8 pb-6">
          <div className="palette-light relative mx-auto size-24">
            <span aria-hidden="true" className={clsx('absolute inset-0 animate-burst-ring rounded-full', tone.ring)} />
            <span
              className={clsx(
                'relative inline-flex size-24 animate-celebrate-in items-center justify-center rounded-full bg-gradient-to-br shadow-[0_18px_36px_-16px_rgb(6_61_51/0.55)] ring-4 ring-surface',
                tone.disc,
              )}
            >
              {Icon ? (
                <Icon aria-hidden="true" className="size-11" />
              ) : celebration.badgeIcon ? (
                <DynamicIcon name={celebration.badgeIcon} className="size-11" />
              ) : (
                <svg aria-hidden="true" viewBox="0 0 24 24" className="size-12" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M5 12.5l4.5 4.5L19 7.5" pathLength="1" strokeDasharray="1" className="animate-draw" />
                </svg>
              )}
            </span>
            {Icon && (
              <span aria-hidden="true" className="absolute -right-1 -bottom-1 inline-flex size-8 animate-rise-in items-center justify-center rounded-full bg-brand-600 text-white ring-4 ring-surface">
                <Check className="size-4 stroke-[3]" />
              </span>
            )}
          </div>

          {celebration.eyebrow && <p className="eyebrow mt-5 animate-rise-in">{celebration.eyebrow}</p>}
          <h2 id={titleId} className={clsx('animate-rise-in font-display text-2xl font-extrabold tracking-tight text-ink', celebration.eyebrow ? 'mt-1' : 'mt-5')}>
            {celebration.title}
          </h2>
          {celebration.message && <p className="mt-2 animate-rise-in text-sm leading-6 text-ink-soft">{celebration.message}</p>}

          {celebration.points > 0 && (
            <p className="mt-4 inline-flex animate-rise-in items-center gap-2 rounded-full bg-sun-50 px-4 py-2 font-display text-lg font-extrabold text-sun-900 ring-1 ring-sun-200">
              <Coins aria-hidden="true" className="size-5 text-sun-700" />
              +<AnimatedNumber value={String(celebration.points)} duration={900} /> EcoPoints
            </p>
          )}

          {celebration.detail && <div className="mt-4 animate-rise-in">{celebration.detail}</div>}

          <div className="mt-6 flex flex-col gap-2">
            {actions.map((action, index) => (
              <Button
                key={action.label}
                autoFocus={index === 0}
                variant={index === 0 ? 'primary' : 'ghost'}
                size="lg"
                className="w-full"
                onClick={() => {
                  onClose()
                  action.onClick?.()
                }}
              >
                {action.label}
              </Button>
            ))}
          </div>
        </div>
      </div>
    </dialog>
  )
}
