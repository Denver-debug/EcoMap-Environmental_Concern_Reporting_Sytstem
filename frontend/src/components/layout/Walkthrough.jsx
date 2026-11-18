import clsx from 'clsx'
import { ArrowLeft, ArrowRight, X } from 'lucide-react'
import { useCallback, useId, useLayoutEffect, useRef, useState } from 'react'
import { findTarget, placeCard } from '../../lib/walkthrough'
import { Button } from '../ui/Button'

// Space around the highlighted element.
const PADDING = 6

/**
 * Step-by-step walkthrough that highlights parts of the page with a short
 * explanation beside each. A modal <dialog>: the page behind cannot be
 * used until it is finished or skipped (Escape skips; arrow keys move).
 */
export function Walkthrough({ steps, onClose }) {
  const dialog = useRef(null)
  const spotlight = useRef(null)
  const card = useRef(null)
  const next = useRef(null)
  const titleId = useId()
  const bodyId = useId()
  // Only the steps whose element is on screen as the walkthrough opens.
  const [available] = useState(() => steps.filter((step) => !step.target || findTarget(step.target)))
  const [index, setIndex] = useState(0)
  const step = available[index]
  const last = index === available.length - 1

  const layout = useCallback(() => {
    if (!spotlight.current || !card.current) return
    const element = findTarget(step.target)
    const viewport = { width: window.innerWidth, height: window.innerHeight }
    const rect = element?.getBoundingClientRect()
    const target = rect && {
      left: rect.left - PADDING,
      top: rect.top - PADDING,
      width: rect.width + PADDING * 2,
      height: rect.height + PADDING * 2,
      right: rect.right + PADDING,
      bottom: rect.bottom + PADDING,
    }

    // Without a target the spotlight shrinks to the centre and only dims.
    Object.assign(spotlight.current.style, {
      left: `${target ? target.left : viewport.width / 2}px`,
      top: `${target ? target.top : viewport.height / 2}px`,
      width: `${target ? target.width : 0}px`,
      height: `${target ? target.height : 0}px`,
    })
    spotlight.current.dataset.empty = String(!target)

    const place = placeCard(target, { width: card.current.offsetWidth, height: card.current.offsetHeight }, viewport, step.sides)
    Object.assign(card.current.style, { left: `${place.left}px`, top: `${place.top}px` })
  }, [step])

  // Open before the effect below measures the card (a closed dialog has no size).
  useLayoutEffect(() => {
    const element = dialog.current
    element.showModal()
    document.body.style.overflow = 'hidden'
    return () => {
      element.close()
      document.body.style.overflow = ''
    }
  }, [])

  useLayoutEffect(() => {
    findTarget(step.target)?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
    layout()
    next.current?.focus({ preventScroll: true })

    let frame = 0
    const schedule = () => {
      cancelAnimationFrame(frame)
      frame = requestAnimationFrame(layout)
    }
    window.addEventListener('resize', schedule)
    window.addEventListener('scroll', schedule, true)
    return () => {
      cancelAnimationFrame(frame)
      window.removeEventListener('resize', schedule)
      window.removeEventListener('scroll', schedule, true)
    }
  }, [layout, step])

  const go = (offset) => setIndex((current) => Math.min(Math.max(current + offset, 0), available.length - 1))

  function onKeyDown(event) {
    if (event.key === 'ArrowRight' && !last) go(1)
    if (event.key === 'ArrowLeft') go(-1)
  }

  const Icon = step.icon

  return (
    <dialog
      ref={dialog}
      aria-labelledby={titleId}
      aria-describedby={bodyId}
      onCancel={(event) => {
        event.preventDefault()
        onClose()
      }}
      onKeyDown={onKeyDown}
      className="walkthrough fixed inset-0 m-0 size-full max-h-none max-w-none overflow-hidden border-0 bg-transparent p-0 text-ink"
    >
      <div
        ref={spotlight}
        aria-hidden="true"
        className="pointer-events-none fixed rounded-2xl shadow-[0_0_0_9999px_rgb(3_43_36/0.6)] ring-2 ring-white/90 transition-all duration-300 ease-out data-[empty=true]:ring-0 dark:shadow-[0_0_0_9999px_rgb(0_0_0/0.7)]"
      />

      <div
        ref={card}
        className="fixed w-[min(22rem,calc(100vw-2rem))] rounded-2xl border border-line bg-surface p-5 shadow-[var(--shadow-raised)] transition-[left,top] duration-300 ease-out"
      >
        <div key={index} className="animate-pop-in">
          <div className="flex items-start justify-between gap-3">
            <span className="inline-flex size-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-50 to-lagoon-50 text-brand-700 ring-1 ring-brand-100 ring-inset">
              {Icon && <Icon aria-hidden="true" className="size-5" />}
            </span>
            <button
              type="button"
              onClick={onClose}
              className="-mt-1 -mr-2 inline-flex size-9 shrink-0 items-center justify-center rounded-lg text-muted hover:bg-canvas hover:text-ink"
              aria-label="Close walkthrough"
            >
              <X aria-hidden="true" className="size-4.5" />
            </button>
          </div>
          <p className="mt-3 text-xs font-semibold tracking-wide text-brand-700 uppercase">
            Step {index + 1} of {available.length}
          </p>
          <h2 id={titleId} className="mt-1 text-lg font-bold text-balance">
            {step.title}
          </h2>
          <p id={bodyId} className="mt-1.5 text-sm leading-6 text-ink-soft">
            {step.body}
          </p>
        </div>

        <div aria-hidden="true" className="mt-4 flex gap-1.5">
          {available.map((item, position) => (
            <span
              key={item.title}
              className={clsx('h-1.5 rounded-full transition-all duration-300', position === index ? 'w-5 bg-brand-500' : 'w-1.5 bg-line-strong')}
            />
          ))}
        </div>

        <div className="mt-4 flex items-center gap-2">
          {!last && (
            <Button variant="ghost" size="sm" onClick={onClose} className="-ml-2 whitespace-nowrap">
              Skip tour
            </Button>
          )}
          <div className="ml-auto flex gap-2">
            {index > 0 && (
              <Button variant="secondary" size="sm" icon={ArrowLeft} onClick={() => go(-1)}>
                {/* Icon only on narrow phones, so the three buttons fit on one line. */}
                <span className="sr-only min-[360px]:not-sr-only">Back</span>
              </Button>
            )}
            <Button ref={next} size="sm" iconRight={last ? undefined : ArrowRight} onClick={last ? onClose : () => go(1)}>
              {last ? (step.done ?? 'Done') : 'Next'}
            </Button>
          </div>
        </div>
      </div>
    </dialog>
  )
}
