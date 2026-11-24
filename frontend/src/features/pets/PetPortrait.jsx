import clsx from 'clsx'

/** Mix a #rrggbb colour towards another by `amount` (0-1). */
function mix(hex, toward, amount) {
  const parse = (value) => [1, 3, 5].map((offset) => parseInt(value.slice(offset, offset + 2), 16))
  const from = parse(hex)
  const to = parse(toward)
  return `#${from.map((channel, index) => Math.round(channel + (to[index] - channel) * amount).toString(16).padStart(2, '0')).join('')}`
}

/** Eye colours, matching the 3D pet. */
const EYES = { dog: '#3f93dc', cat: '#79bf45', leafbun: '#7a4f33', sparkit: '#3b2a24', emberfox: '#e48b26', tidalot: '#2a5f93', drakelet: '#f2b52b' }

function Ears({ species, coat, light, dark }) {
  switch (species) {
    case 'cat':
      return (
        <>
          <polygon points="20,44 25,12 45,30" fill={coat} />
          <polygon points="80,44 75,12 55,30" fill={coat} />
          <polygon points="26,37 28,21 38,30" fill="#f2a5b4" />
          <polygon points="74,37 72,21 62,30" fill="#f2a5b4" />
        </>
      )
    case 'leafbun':
      return (
        <>
          <ellipse cx="36" cy="18" rx="8" ry="20" fill={coat} transform="rotate(-10 36 18)" />
          <ellipse cx="64" cy="18" rx="8" ry="20" fill={coat} transform="rotate(14 64 18)" />
          <ellipse cx="36" cy="20" rx="4.5" ry="14" fill="#a8d98a" transform="rotate(-10 36 20)" />
          <ellipse cx="64" cy="20" rx="4.5" ry="14" fill="#a8d98a" transform="rotate(14 64 20)" />
        </>
      )
    case 'sparkit':
      return (
        <>
          <polygon points="24,40 28,8 44,28" fill={coat} />
          <polygon points="76,40 72,8 56,28" fill={coat} />
          <polygon points="29,33 30,17 38,28" fill={light} />
          <polygon points="71,33 70,17 62,28" fill={light} />
          <circle cx="28" cy="8" r="4" fill="#7ff3ff" />
          <circle cx="72" cy="8" r="4" fill="#7ff3ff" />
        </>
      )
    case 'emberfox':
      return (
        <>
          <polygon points="18,44 22,4 46,28" fill={coat} />
          <polygon points="82,44 78,4 54,28" fill={coat} />
          <polygon points="21,16 22,4 30,12" fill={dark} />
          <polygon points="79,16 78,4 70,12" fill={dark} />
          <polygon points="25,36 26,18 38,29" fill={light} />
          <polygon points="75,36 74,18 62,29" fill={light} />
        </>
      )
    case 'tidalot':
      return (
        <>
          <path d="M44 26 q4 -16 16 -14 q-6 6 -4 14 z" fill="#7fd6f7" />
          <circle cx="23" cy="38" r="7" fill={dark} />
          <circle cx="77" cy="38" r="7" fill={dark} />
        </>
      )
    case 'drakelet':
      return (
        <>
          <polygon points="32,30 28,8 40,26" fill="#f3e6c6" />
          <polygon points="68,30 72,8 60,26" fill="#f3e6c6" />
          <polygon points="20,50 6,40 22,40" fill={dark} />
          <polygon points="80,50 94,40 78,40" fill={dark} />
        </>
      )
    default:
      return (
        <>
          <polygon points="20,42 25,10 46,28" fill={coat} />
          <polygon points="80,42 75,10 54,28" fill={coat} />
          <polygon points="26,35 28,19 39,29" fill={light} />
          <polygon points="74,35 72,19 61,29" fill={light} />
        </>
      )
  }
}

function Markings({ species, light, dark }) {
  switch (species) {
    case 'dog':
      return (
        <>
          <ellipse cx="50" cy="69" rx="25" ry="15" fill={light} />
          <circle cx="38" cy="43" r="7.5" fill={light} />
          <circle cx="62" cy="43" r="7.5" fill={light} />
        </>
      )
    case 'cat':
      return (
        <>
          <ellipse cx="50" cy="70" rx="13" ry="8" fill={light} />
          <path d="M44 27 v7 M50 25 v9 M56 27 v7" stroke={dark} strokeWidth="2.5" strokeLinecap="round" />
        </>
      )
    case 'emberfox':
      return <path d="M20 58 q12 2 30 18 q18 -16 30 -18 q-4 26 -30 27 q-26 -1 -30 -27 z" fill={light} />
    case 'tidalot':
      return <ellipse cx="50" cy="64" rx="24" ry="17" fill={light} />
    case 'drakelet':
      return <ellipse cx="50" cy="74" rx="18" ry="9" fill={light} />
    case 'sparkit':
      return (
        <>
          <ellipse cx="50" cy="70" rx="13" ry="8" fill={light} />
          <polygon points="48,26 54,26 51,33 55,33 47,42 49,35 45,35" fill="#5fe8ff" />
        </>
      )
    default:
      return <ellipse cx="50" cy="70" rx="13" ry="8" fill={light} />
  }
}

/**
 * A flat portrait of the pet's face: thumbnails, the minimised companion,
 * and the stand-in when the browser cannot draw 3D.
 */
export function PetPortrait({ species = 'dog', coat = '#8d949c', stage = 1, mood = 'happy', className, title }) {
  const valid = /^#[0-9a-f]{6}$/i.test(coat) ? coat : '#8d949c'
  const dark = mix(valid, '#1d140f', 0.3)
  const light = mix(valid, '#fbf7f0', species === 'drakelet' ? 0.55 : 0.86)
  const eye = EYES[species] ?? EYES.dog
  const sleepy = mood === 'sad'
  const bigNose = ['dog', 'emberfox', 'tidalot'].includes(species)

  return (
    <svg viewBox="0 0 100 100" className={clsx('shrink-0', className)} role={title ? 'img' : undefined} aria-label={title} aria-hidden={title ? undefined : true}>
      {stage >= 4 && <circle cx="50" cy="54" r="46" fill={stage >= 5 ? '#ffd44d' : '#a7f0cd'} opacity="0.45" />}
      <Ears species={species} coat={valid} light={light} dark={dark} />
      <circle cx="50" cy="56" r="32" fill={valid} />
      <Markings species={species} light={light} dark={dark} />
      {species === 'leafbun' && <path d="M50 26 v-8 M50 19 q-8 -6 -12 -1 q6 4 12 1 M50 19 q8 -6 12 -1 q-6 4 -12 1" stroke="#4cae5b" strokeWidth="2" fill="#4cae5b" />}
      {sleepy ? (
        <g stroke="#2a211d" strokeWidth="2.5" strokeLinecap="round" fill="none">
          <path d="M32 54 q6 4 12 0 M56 54 q6 4 12 0" />
        </g>
      ) : (
        <>
          {[38, 62].map((cx) => (
            <g key={cx}>
              <circle cx={cx} cy="53" r="9.5" fill="#fbfbff" />
              <circle cx={cx} cy="53" r="8" fill={eye} />
              {species === 'drakelet' ? <ellipse cx={cx} cy="53" rx="1.8" ry="6" fill="#0c0a10" /> : <circle cx={cx} cy="53" r="4" fill="#0c0a10" />}
              <circle cx={cx - 3} cy="49.5" r="2.6" fill="#ffffff" />
              <circle cx={cx + 3} cy="57" r="1.2" fill="#ffffff" />
            </g>
          ))}
        </>
      )}
      {species !== 'drakelet' && (
        <path d={sleepy ? 'M31 41 l9 -3 M69 41 l-9 -3' : 'M32 40 q5 -2.5 10 -1 M68 40 q-5 -2.5 -10 -1'} stroke="#2a2321" strokeWidth="1.6" strokeLinecap="round" fill="none" />
      )}
      {species === 'drakelet' ? (
        <>
          <circle cx="46" cy="68" r="1.4" fill="#2b2222" />
          <circle cx="54" cy="68" r="1.4" fill="#2b2222" />
        </>
      ) : (
        <ellipse cx="50" cy="66" rx={bigNose ? 5 : 3} ry={bigNose ? 3.6 : 2.3} fill={['cat', 'leafbun'].includes(species) ? '#ee8899' : '#1d1819'} />
      )}
      <path d="M44 72 q3 3 6 0 q3 3 6 0" stroke="#2b2222" strokeWidth="1.5" strokeLinecap="round" fill="none" />
      {mood === 'happy' && bigNose && <ellipse cx="50" cy="75.5" rx="2.8" ry="2.2" fill="#ff7b93" />}
      {species !== 'sparkit' && (
        <>
          <ellipse cx="27" cy="64" rx="4.5" ry="2.8" fill="#ff9db0" opacity="0.6" />
          <ellipse cx="73" cy="64" rx="4.5" ry="2.8" fill="#ff9db0" opacity="0.6" />
        </>
      )}
    </svg>
  )
}
