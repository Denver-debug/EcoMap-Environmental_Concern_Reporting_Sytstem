/**
 * Theme colours: the built-in palette, colour maths (OKLCH, WCAG contrast),
 * and the CSS that applies an administrator's colours in light and dark
 * mode. Plain functions with no DOM access, so they run under `node --test`.
 *
 * Custom colours only replace what they own: a custom primary colour
 * regenerates the brand scale and button colours; everything else keeps
 * the built-in values from index.css. With no custom colours, no CSS is
 * generated at all.
 */

// ---------------------------------------------------------------------------
// Colour conversion
// ---------------------------------------------------------------------------

const HEX = /^#[0-9a-f]{6}$/i

export function isHexColor(value) {
  return typeof value === 'string' && HEX.test(value)
}

function hexToRgb(hex) {
  const value = Number.parseInt(hex.slice(1), 16)
  return [(value >> 16) & 255, (value >> 8) & 255, value & 255].map((channel) => channel / 255)
}

function rgbToHex(rgb) {
  return `#${rgb.map((channel) => Math.round(Math.min(1, Math.max(0, channel)) * 255).toString(16).padStart(2, '0')).join('')}`
}

const toLinear = (channel) => (channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4)
const fromLinear = (channel) => (channel <= 0.0031308 ? channel * 12.92 : 1.055 * channel ** (1 / 2.4) - 0.055)

function linearToOklab([r, g, b]) {
  const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b)
  const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b)
  const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b)
  return [
    0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
    1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s,
    0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s,
  ]
}

function oklabToLinear([L, a, b]) {
  const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3
  const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3
  const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3
  return [
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
    -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
  ]
}

export function toOklch(hex) {
  const [L, a, b] = linearToOklab(hexToRgb(hex).map(toLinear))
  return { l: L, c: Math.hypot(a, b), h: ((Math.atan2(b, a) * 180) / Math.PI + 360) % 360 }
}

const inGamut = (rgb) => rgb.every((channel) => channel >= -0.0005 && channel <= 1.0005)

/** OKLCH to hex, lowering chroma until the colour fits sRGB. */
export function fromOklch({ l, c, h }) {
  const lightness = Math.min(1, Math.max(0, l))
  const radians = (h * Math.PI) / 180
  const linear = (chroma) => oklabToLinear([lightness, chroma * Math.cos(radians), chroma * Math.sin(radians)])

  let low = 0
  let high = Math.max(0, c)
  if (!inGamut(linear(high))) {
    for (let step = 0; step < 24; step += 1) {
      const middle = (low + high) / 2
      if (inGamut(linear(middle))) low = middle
      else high = middle
    }
    high = low
  }
  return rgbToHex(linear(high).map(fromLinear))
}

/** Blend two colours in OKLab; amount 0 gives `a`, 1 gives `b`. */
export function mix(a, b, amount) {
  const first = linearToOklab(hexToRgb(a).map(toLinear))
  const second = linearToOklab(hexToRgb(b).map(toLinear))
  const blended = first.map((value, index) => value + (second[index] - value) * amount)
  return rgbToHex(oklabToLinear(blended).map(fromLinear))
}

export function relativeLuminance(hex) {
  const [r, g, b] = hexToRgb(hex).map(toLinear)
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function contrastRatio(a, b) {
  const [lighter, darker] = [relativeLuminance(a), relativeLuminance(b)].sort((x, y) => y - x)
  return (lighter + 0.05) / (darker + 0.05)
}

export const INK = '#10241c'

/** White or near-black, whichever reads better on the background. */
export function readableTextOn(background) {
  return contrastRatio(background, '#ffffff') >= contrastRatio(background, INK) ? '#ffffff' : INK
}

/** Move a colour's lightness until it reaches `ratio` against `against`. */
export function withContrast(hex, against, ratio = 4.5) {
  if (contrastRatio(hex, against) >= ratio) return hex
  const color = toOklch(hex)
  const direction = relativeLuminance(against) > 0.18 ? -1 : 1
  for (let l = color.l; l >= 0 && l <= 1; l += direction * 0.01) {
    const candidate = fromOklch({ ...color, l })
    if (contrastRatio(candidate, against) >= ratio) return candidate
  }
  return direction < 0 ? '#000000' : '#ffffff'
}

// ---------------------------------------------------------------------------
// Scales
// ---------------------------------------------------------------------------

const STEPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
const LIGHTEST = 0.975
const DARKEST = 0.2

/**
 * A light-mode scale (50 lightest to 950 darkest) with `hex` exactly at
 * `anchor`. Lighter steps soften toward white, darker steps deepen.
 */
export function buildScale(hex, anchor = 600) {
  const base = toOklch(hex)
  const anchorIndex = STEPS.indexOf(anchor)
  const scale = {}

  STEPS.forEach((step, index) => {
    if (index === anchorIndex) {
      scale[step] = hex.toLowerCase()
      return
    }
    if (index < anchorIndex) {
      const t = (anchorIndex - index) / anchorIndex
      const eased = 1 - (1 - t) ** 1.5
      scale[step] = fromOklch({ l: base.l + (LIGHTEST - base.l) * eased, c: base.c * (1 - 0.78 * t ** 1.3), h: base.h })
    } else {
      const t = (index - anchorIndex) / (STEPS.length - 1 - anchorIndex)
      scale[step] = fromOklch({ l: base.l - (base.l - DARKEST) * t * 0.85, c: base.c * (1 - 0.3 * t), h: base.h })
    }
  })

  return scale
}

/** Dark surfaces the dark-mode text shades must stay readable on. */
const DARK_SURFACE = '#15211c'
const DARK_CANVAS = '#0d1613'

/**
 * The same family for dark mode: light tints (50–300, used as backgrounds)
 * become deep tinted surfaces, mid tones (400–500) stay, and dark shades
 * (600–950, used as text) become light enough to read on dark surfaces.
 */
export function buildDarkScale(lightScale, baseHex) {
  const base = toOklch(baseHex)
  const tint = { 50: [0.235, 0.45], 100: [0.27, 0.6], 200: [0.32, 0.75], 300: [0.4, 0.9] }
  const shade = { 600: [0.74, 0.75], 700: [0.81, 0.6], 800: [0.87, 0.45], 900: [0.91, 0.35], 950: [0.94, 0.25] }
  const chroma = Math.min(base.c, 0.16)
  const scale = {}

  for (const step of Object.keys(lightScale).map(Number)) {
    if (tint[step]) {
      scale[step] = fromOklch({ l: tint[step][0], c: Math.min(chroma * tint[step][1], 0.075), h: base.h })
    } else if (shade[step]) {
      const color = fromOklch({ l: shade[step][0], c: chroma * shade[step][1], h: base.h })
      scale[step] = withContrast(color, DARK_SURFACE, 4.5)
    } else {
      scale[step] = lightScale[step]
    }
  }

  return scale
}

/** Keep the text shades of a light scale readable on its own tints. */
function readableLightScale(scale) {
  const safe = { ...scale }
  if (safe[700]) safe[700] = withContrast(safe[700], '#ffffff', 4.5)
  if (safe[800] && safe[50]) safe[800] = withContrast(safe[800], safe[50], 4.5)
  if (safe[800] && safe[100]) safe[800] = withContrast(safe[800], safe[100], 4.5)
  return safe
}

function pick(scale, steps) {
  return Object.fromEntries(steps.map((step) => [step, scale[step]]))
}

// ---------------------------------------------------------------------------
// The built-in palette (index.css carries the same values)
// ---------------------------------------------------------------------------

const FAMILIES = {
  forest: { steps: [600, 700, 800, 900, 950], light: { 950: '#032b24', 900: '#063d33', 800: '#0a5244', 700: '#0d6655', 600: '#117a66' }, base: 700 },
  brand: {
    steps: [50, 100, 200, 300, 400, 500, 600, 700, 800, 900],
    light: { 900: '#064430', 800: '#075539', 700: '#066a4a', 600: '#05825a', 500: '#10a56f', 400: '#34c98a', 300: '#6fe0ae', 200: '#a7f0cd', 100: '#d2f8e4', 50: '#ecfcf3' },
    base: 600,
  },
  lagoon: { steps: [50, 100, 300, 400, 500, 600, 700], light: { 700: '#0f6e69', 600: '#0b7f78', 500: '#13ab9e', 400: '#2cc9b8', 300: '#5fe3cf', 100: '#cdf9f0', 50: '#ecfdfa' }, base: 600 },
  sun: {
    steps: [50, 100, 200, 300, 400, 500, 600, 700, 800, 900],
    light: { 900: '#773c10', 800: '#91480f', 700: '#b35d09', 600: '#d97f06', 500: '#f5a30b', 400: '#ffc021', 300: '#ffd44d', 200: '#ffe58a', 100: '#fff2c2', 50: '#fffbea' },
    base: 600,
  },
  coral: { steps: [50, 100, 300, 400, 500, 600], light: { 600: '#e2491f', 500: '#f96540', 400: '#ff8664', 300: '#ffab92', 100: '#ffe2d8', 50: '#fff3ef' }, base: 600 },
  attention: { steps: [50, 100, 500, 600, 700], light: { 50: '#fff7e8', 100: '#ffebc2', 500: '#e0950b', 600: '#b97606', 700: '#925a08' }, base: 600 },
  water: { steps: [50, 100, 300, 400, 500, 600, 700], light: { 50: '#ebf6fe', 100: '#cfe9fc', 300: '#7cc4f4', 400: '#45a8eb', 500: '#1f8ad6', 600: '#1570b3', 700: '#135a8f' }, base: 600 },
  danger: { steps: [50, 100, 600, 700], light: { 50: '#fff0ee', 100: '#ffd8d2', 600: '#c42b1c', 700: '#9d2316' }, base: 600 },
  success: {
    steps: [50, 100, 200, 600, 700, 800],
    light: { 50: '#ecfcf3', 100: '#d2f8e4', 200: '#a7f0cd', 600: '#05825a', 700: '#066a4a', 800: '#075539' },
    base: 600,
  },
}

const LIGHT_NEUTRALS = {
  canvas: '#f3f8f3',
  'canvas-raised': '#f8fbf8',
  surface: '#ffffff',
  'map-bg': '#e8efe9',
  line: '#dfe9e2',
  'line-strong': '#c7d7cc',
  ink: '#10241c',
  'ink-soft': '#2c4338',
  muted: '#566b61',
  faint: '#7a8f85',
}

const DARK_NEUTRALS = {
  canvas: DARK_CANVAS,
  'canvas-raised': '#122019',
  surface: DARK_SURFACE,
  'map-bg': '#18241f',
  line: '#26372f',
  'line-strong': '#36493f',
  ink: '#e4ede8',
  'ink-soft': '#c3d2ca',
  muted: '#98aca2',
  faint: '#7a8f85',
}

function semanticTokens({ primary, primaryHover, primaryActive, primaryAlt, nav, navRaised, navDeep, danger, dangerHover, link }) {
  return {
    primary,
    'primary-hover': primaryHover,
    'primary-active': primaryActive,
    // The second stop of brand gradients (leaf to lagoon by default).
    'primary-alt': primaryAlt,
    'on-primary': readableTextOn(primary),
    nav,
    'nav-raised': navRaised,
    'nav-deep': navDeep,
    'danger-solid': danger,
    'danger-solid-hover': dangerHover,
    link,
  }
}

function flatten(prefix, scale) {
  return Object.fromEntries(Object.entries(scale).map(([step, value]) => [`${prefix}-${step}`, value]))
}

function lightDefaults() {
  const tokens = { ...LIGHT_NEUTRALS }
  for (const [name, family] of Object.entries(FAMILIES)) Object.assign(tokens, flatten(name, family.light))
  return {
    ...tokens,
    ...semanticTokens({
      primary: FAMILIES.brand.light[600],
      primaryHover: FAMILIES.brand.light[700],
      primaryActive: FAMILIES.brand.light[800],
      primaryAlt: FAMILIES.lagoon.light[600],
      nav: FAMILIES.forest.light[900],
      navRaised: FAMILIES.forest.light[800],
      navDeep: FAMILIES.forest.light[950],
      danger: FAMILIES.danger.light[600],
      dangerHover: FAMILIES.danger.light[700],
      link: FAMILIES.brand.light[700],
    }),
    'chart-1': '#3a7cb0',
    'chart-2': '#b87a12',
    'chart-3': '#1f7a52',
    'chart-grid': '#e4ebe6',
  }
}

function darkDefaults() {
  const tokens = { ...DARK_NEUTRALS }
  const dark = {}
  for (const [name, family] of Object.entries(FAMILIES)) {
    dark[name] = buildDarkScale(family.light, family.light[family.base])
    Object.assign(tokens, flatten(name, dark[name]))
  }
  return {
    ...tokens,
    // Solid fills keep their light-mode colours: white text stays readable.
    ...semanticTokens({
      primary: FAMILIES.brand.light[600],
      primaryHover: FAMILIES.brand.light[700],
      primaryActive: FAMILIES.brand.light[800],
      primaryAlt: FAMILIES.lagoon.light[600],
      nav: FAMILIES.forest.light[950],
      navRaised: FAMILIES.forest.light[900],
      navDeep: '#021d18',
      danger: FAMILIES.danger.light[600],
      dangerHover: FAMILIES.danger.light[700],
      link: dark.brand[700],
    }),
    'chart-1': '#7cb6e6',
    'chart-2': '#e7b04e',
    'chart-3': '#5fd39a',
    'chart-grid': DARK_NEUTRALS.line,
  }
}

/** Every colour token, light and dark, as index.css defines them. */
export const DEFAULT_TOKENS = { light: lightDefaults(), dark: darkDefaults() }

/** Admin theme keys and the built-in colour each replaces (matches the API's theme_defaults). */
export const THEME_DEFAULTS = {
  primary: FAMILIES.brand.light[600],
  secondary: FAMILIES.forest.light[900],
  accent: FAMILIES.sun.light[400],
  background: LIGHT_NEUTRALS.canvas,
  surface: LIGHT_NEUTRALS.surface,
  text: LIGHT_NEUTRALS.ink,
  muted: LIGHT_NEUTRALS.muted,
  border: LIGHT_NEUTRALS.line,
  success: FAMILIES.success.light[600],
  warning: FAMILIES.attention.light[500],
  danger: FAMILIES.danger.light[600],
  link: FAMILIES.brand.light[700],
}

// ---------------------------------------------------------------------------
// Custom themes
// ---------------------------------------------------------------------------

/**
 * Tokens that change for the given admin colours, for light and dark mode.
 * Keys left empty (null) produce nothing.
 */
export function themeTokens(theme = {}) {
  const light = {}
  const dark = {}
  const has = (key) => isHexColor(theme[key])

  if (has('primary')) {
    const scale = readableLightScale(pick(buildScale(theme.primary, 600), FAMILIES.brand.steps))
    const base = toOklch(scale[600])
    const solids = {
      primary: scale[600],
      'primary-hover': scale[700],
      'primary-active': scale[800],
      // A neighbouring hue at the same lightness, so gradient text stays readable.
      'primary-alt': fromOklch({ ...base, h: (base.h + 25) % 360 }),
      'on-primary': readableTextOn(scale[600]),
    }
    Object.assign(light, flatten('brand', scale), solids)
    const darkScale = buildDarkScale(scale, scale[600])
    Object.assign(dark, flatten('brand', darkScale), solids)
    if (!has('link')) {
      light.link = scale[700]
      dark.link = darkScale[700]
    }
  }

  if (has('secondary')) {
    const scale = pick(buildScale(theme.secondary, 900), FAMILIES.forest.steps)
    Object.assign(light, flatten('forest', scale), { nav: scale[900], 'nav-raised': scale[800], 'nav-deep': scale[950] })
    const darkScale = buildDarkScale(scale, scale[700])
    Object.assign(dark, flatten('forest', darkScale), { nav: scale[950], 'nav-raised': scale[900], 'nav-deep': mix(scale[950], '#000000', 0.35) })
  }

  if (has('accent')) {
    const scale = pick(buildScale(theme.accent, 400), FAMILIES.sun.steps)
    Object.assign(light, flatten('sun', readableLightScale(scale)))
    Object.assign(dark, flatten('sun', buildDarkScale(scale, scale[600])))
  }

  const status = [
    ['success', 'success', 600],
    ['warning', 'attention', 500],
    ['danger', 'danger', 600],
  ]
  for (const [key, family, anchor] of status) {
    if (!has(key)) continue
    const scale = readableLightScale(pick(buildScale(theme[key], anchor), FAMILIES[family].steps))
    Object.assign(light, flatten(family, scale))
    Object.assign(dark, flatten(family, buildDarkScale(scale, scale[anchor === 500 ? 600 : anchor])))
    if (family === 'danger') {
      Object.assign(light, { 'danger-solid': scale[600], 'danger-solid-hover': scale[700] })
      Object.assign(dark, { 'danger-solid': scale[600], 'danger-solid-hover': scale[700] })
    }
  }

  // Neutrals shape light mode only; dark mode keeps its tuned neutrals.
  if (has('background')) {
    light.canvas = theme.background
    light['canvas-raised'] = mix(theme.background, theme.surface ?? LIGHT_NEUTRALS.surface, 0.5)
  }
  if (has('surface')) light.surface = theme.surface
  if (has('text')) {
    light.ink = theme.text
    light['ink-soft'] = mix(theme.text, theme.muted ?? LIGHT_NEUTRALS.muted, 0.4)
  }
  if (has('muted')) {
    light.muted = theme.muted
    light.faint = mix(theme.muted, theme.surface ?? LIGHT_NEUTRALS.surface, 0.25)
  }
  if (has('border')) {
    light.line = theme.border
    const border = toOklch(theme.border)
    light['line-strong'] = fromOklch({ ...border, l: border.l - 0.08 })
  }
  if (has('link')) {
    light.link = theme.link
    dark.link = withContrast(fromOklch({ ...toOklch(theme.link), l: 0.8 }), DARK_SURFACE, 4.5)
  }

  return { light, dark }
}

function declarations(tokens) {
  return Object.entries(tokens)
    .map(([name, value]) => `--color-${name}:${value};`)
    .join('')
}

/**
 * CSS for an administrator's theme. Selectors use doubled specificity so
 * they beat the built-in rules wherever the stylesheet loads.
 *
 * - The app: light tokens on :root, dark tokens under data-theme="dark",
 *   and light tokens again inside always-dark areas (sidebar, hero).
 * - A preview (`scope`): the full palette for one mode inside that element,
 *   so the settings page can show both modes side by side.
 */
export function themeCss(theme, { scope, mode } = {}) {
  const custom = themeTokens(theme)

  if (scope) {
    const tokens = { ...DEFAULT_TOKENS[mode ?? 'light'], ...custom[mode ?? 'light'] }
    return `${scope}${scope}{${declarations(tokens)}}`
  }

  const css = []
  if (Object.keys(custom.light).length) {
    css.push(`:root:root,:root:root[data-theme=dark] :is(.palette-light,.surface-hero,.surface-sun){${declarations(custom.light)}}`)
  }
  if (Object.keys(custom.dark).length) {
    css.push(`:root:root[data-theme=dark],:root:root[data-theme=dark] .palette-theme{${declarations(custom.dark)}}`)
  }
  return css.join('\n')
}

export function hasCustomTheme(theme) {
  return Object.values(theme ?? {}).some(isHexColor)
}

// ---------------------------------------------------------------------------
// Readability checks (the API enforces the same rules)
// ---------------------------------------------------------------------------

const CONTRAST_PAIRS = [
  ['text', 'background', 'text', 'Text on the page background'],
  ['text', 'surface', 'text', 'Text on cards'],
  ['muted', 'surface', 'muted', 'Secondary text on cards'],
  ['link', 'surface', 'link', 'Links on cards'],
  ['danger', 'surface', 'danger', 'Error messages on cards'],
]

/** Problems keyed by theme field, e.g. { text: 'Text on cards would be hard to read…' }. */
export function themeContrastIssues(theme = {}) {
  const color = (key) => (isHexColor(theme[key]) ? theme[key] : THEME_DEFAULTS[key]).toLowerCase()
  const issues = {}

  for (const [foreground, background, field, description] of CONTRAST_PAIRS) {
    const ratio = contrastRatio(color(foreground), color(background))
    if (ratio < 4.5 && !issues[field]) issues[field] = `${description} would be hard to read (contrast ${ratio.toFixed(1)}:1, needs at least 4.5:1).`
  }

  const primary = color('primary')
  const buttonRatio = contrastRatio(primary, readableTextOn(primary))
  if (buttonRatio < 4.5) issues.primary = `Button labels would be hard to read on this colour (best contrast ${buttonRatio.toFixed(1)}:1, needs 4.5:1).`

  const navRatio = contrastRatio(color('secondary'), '#ffffff')
  if (navRatio < 4.5) issues.secondary = `White navigation text would be hard to read on this colour (contrast ${navRatio.toFixed(1)}:1, needs 4.5:1).`

  return issues
}
