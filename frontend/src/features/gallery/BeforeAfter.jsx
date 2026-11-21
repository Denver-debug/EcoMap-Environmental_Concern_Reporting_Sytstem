import { useId, useState } from 'react'

/**
 * Before and after photos of a clean-up, compared with a slider. The range
 * input underneath does the work, so it is keyboard and screen reader
 * friendly (arrow keys move the divider).
 */
export function BeforeAfter({ before, after, title }) {
  const [position, setPosition] = useState(50)
  const id = useId()

  return (
    <figure className="relative overflow-hidden rounded-2xl bg-canvas ring-1 ring-line select-none">
      <img src={after.url} alt={`After: ${title}`} className="block aspect-[4/3] w-full object-cover" draggable={false} />
      <img
        src={before.url}
        alt={`Before: ${title}`}
        className="absolute inset-0 block size-full object-cover"
        style={{ clipPath: `inset(0 ${100 - position}% 0 0)` }}
        draggable={false}
      />
      <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 w-0.5 bg-white shadow-[0_0_0_1px_rgb(0_0_0/0.15)]" style={{ left: `${position}%` }}>
        <span className="absolute top-1/2 left-1/2 inline-flex size-10 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-xs font-bold text-nav shadow-lg">
          ⇆
        </span>
      </span>
      <span aria-hidden="true" className="pointer-events-none absolute top-3 left-3 rounded-full bg-nav-deep/75 px-2.5 py-1 text-xs font-semibold text-white">
        Before
      </span>
      <span aria-hidden="true" className="pointer-events-none absolute top-3 right-3 rounded-full bg-brand-600/90 px-2.5 py-1 text-xs font-semibold text-white">
        After
      </span>
      <label htmlFor={id} className="sr-only">
        Compare before and after: move to show more of the before photo
      </label>
      <input
        id={id}
        type="range"
        min={0}
        max={100}
        value={position}
        onChange={(event) => setPosition(Number(event.target.value))}
        className="absolute inset-0 size-full cursor-ew-resize opacity-0"
      />
      <figcaption className="sr-only">Before and after photos of {title}</figcaption>
    </figure>
  )
}
