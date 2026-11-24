import clsx from 'clsx'

/** Mix a #rrggbb colour towards another by `amount` (0-1). */
function mix(hex, toward, amount) {
  const parse = (value) => [1, 3, 5].map((offset) => parseInt(value.slice(offset, offset + 2), 16))
  const from = parse(hex)
  const to = parse(toward)
  return `#${from.map((channel, index) => Math.round(channel + (to[index] - channel) * amount).toString(16).padStart(2, '0')).join('')}`
}

/**
 * A flat portrait of the pet's face: thumbnails, the minimised companion,
 * and the stand-in when the browser cannot draw 3D.
 */
export function PetPortrait({ species = 'dog', coat = '#e0a458', stage = 1, mood = 'happy', className, title }) {
  const valid = /^#[0-9a-f]{6}$/i.test(coat) ? coat : '#e0a458'
  const dark = mix(valid, '#1d140f', 0.25)
  const light = mix(valid, '#fff6e8', 0.72)
  const sleepy = mood === 'sad'

  return (
    <svg viewBox="0 0 100 100" className={clsx('shrink-0', className)} role={title ? 'img' : undefined} aria-label={title} aria-hidden={title ? undefined : true}>
      {stage >= 4 && <circle cx="50" cy="54" r="46" fill={stage >= 5 ? '#ffd44d' : '#a7f0cd'} opacity="0.45" />}
      {species === 'cat' ? (
        <>
          <polygon points="20,44 27,10 46,30" fill={valid} />
          <polygon points="80,44 73,10 54,30" fill={valid} />
          <polygon points="26,36 29,19 39,30" fill="#f4a6b4" />
          <polygon points="74,36 71,19 61,30" fill="#f4a6b4" />
        </>
      ) : (
        <>
          <ellipse cx="22" cy="46" rx="11" ry="21" fill={dark} transform="rotate(18 22 46)" />
          <ellipse cx="78" cy="46" rx="11" ry="21" fill={dark} transform="rotate(-18 78 46)" />
        </>
      )}
      <circle cx="50" cy="54" r="31" fill={valid} />
      {species === 'cat' ? (
        <>
          <ellipse cx="44" cy="66" rx="8" ry="6" fill={light} />
          <ellipse cx="56" cy="66" rx="8" ry="6" fill={light} />
          <path d="M46.5 61 h7 l-3.5 4 z" fill="#f08a9a" />
          <g stroke="#5b524c" strokeWidth="1" strokeLinecap="round">
            <path d="M34 64 h-14 M34 68 l-13 3 M66 64 h14 M66 68 l13 3" />
          </g>
        </>
      ) : (
        <>
          <ellipse cx="50" cy="66" rx="14" ry="10" fill={light} />
          <ellipse cx="50" cy="60" rx="5.5" ry="4" fill="#3a2a26" />
          {mood === 'happy' && <ellipse cx="50" cy="73" rx="3.5" ry="3" fill="#ff7b93" />}
        </>
      )}
      {sleepy ? (
        <g stroke="#2a211d" strokeWidth="2.5" strokeLinecap="round" fill="none">
          <path d="M35 50 q4 3 8 0 M57 50 q4 3 8 0" />
        </g>
      ) : (
        <>
          <ellipse cx="39" cy="49" rx="4" ry="4.8" fill="#2a211d" />
          <ellipse cx="61" cy="49" rx="4" ry="4.8" fill="#2a211d" />
          <circle cx="40.4" cy="47.4" r="1.4" fill="#ffffff" />
          <circle cx="62.4" cy="47.4" r="1.4" fill="#ffffff" />
        </>
      )}
      <ellipse cx="30" cy="62" rx="4.5" ry="3" fill="#ff9db0" opacity="0.7" />
      <ellipse cx="70" cy="62" rx="4.5" ry="3" fill="#ff9db0" opacity="0.7" />
    </svg>
  )
}
