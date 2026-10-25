import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { buildScale, contrastRatio, DEFAULT_TOKENS, fromOklch, readableTextOn, themeCss, themeTokens, toOklch } from './theme.js'

const css = readFileSync(new URL('../index.css', import.meta.url), 'utf8')

describe('colour conversion', () => {
  it('round-trips hex through OKLCH', () => {
    for (const hex of ['#05825a', '#063d33', '#ffc021', '#c42b1c', '#ffffff', '#000000']) {
      assert.equal(fromOklch(toOklch(hex)), hex)
    }
  })

  it('computes WCAG contrast', () => {
    assert.ok(Math.abs(contrastRatio('#000000', '#ffffff') - 21) < 0.01)
    assert.equal(readableTextOn('#05825a'), '#ffffff')
    assert.equal(readableTextOn('#ffc021'), '#10241c')
  })
})

describe('scales', () => {
  it('keeps the administrator colour exactly at its step, lighter above and darker below', () => {
    const scale = buildScale('#1d4ed8', 600)
    assert.equal(scale[600], '#1d4ed8')
    assert.ok(toOklch(scale[50]).l > toOklch(scale[300]).l)
    assert.ok(toOklch(scale[300]).l > toOklch(scale[600]).l)
    assert.ok(toOklch(scale[600]).l > toOklch(scale[900]).l)
  })

  it('keeps generated text shades readable in both modes', () => {
    for (const primary of ['#1d4ed8', '#7c3aed', '#e11d48', '#0f766e', '#f59e0b']) {
      const { light, dark } = themeTokens({ primary })
      assert.ok(contrastRatio(light['brand-700'], '#ffffff') >= 4.5, `light 700 for ${primary}`)
      assert.ok(contrastRatio(light['brand-800'], light['brand-50']) >= 4.5, `light 800 on 50 for ${primary}`)
      assert.ok(contrastRatio(dark['brand-700'], DEFAULT_TOKENS.dark.surface) >= 4.5, `dark 700 for ${primary}`)
      assert.ok(contrastRatio(light.primary, light['on-primary']) >= 3, `button text for ${primary}`)
    }
  })
})

describe('built-in palette', () => {
  it('reads well in dark mode', () => {
    const dark = DEFAULT_TOKENS.dark
    assert.ok(contrastRatio(dark.ink, dark.surface) >= 7)
    assert.ok(contrastRatio(dark.ink, dark.canvas) >= 7)
    assert.ok(contrastRatio(dark.muted, dark.surface) >= 4.5)
    for (const family of ['brand', 'water', 'attention', 'danger', 'sun', 'lagoon']) {
      assert.ok(contrastRatio(dark[`${family}-700`], dark.surface) >= 4.5, `${family}-700 on dark surface`)
      assert.ok(contrastRatio(dark[`${family}-700`], dark[`${family}-50`]) >= 4.5, `${family}-700 on its dark tint`)
    }
  })

  it('matches the dark and always-light blocks in index.css', () => {
    const block = (opening) => {
      const start = css.indexOf(opening)
      assert.ok(start >= 0, `index.css should contain ${opening}`)
      return css.slice(start, css.indexOf('}', start))
    }
    const darkBlock = block("[data-theme='dark'] .palette-theme {")
    const lightBlock = block("[data-theme='dark'] :is(.palette-light, .surface-hero, .surface-sun) {")

    for (const [name, value] of Object.entries(DEFAULT_TOKENS.dark)) {
      assert.ok(darkBlock.includes(`--color-${name}: ${value};`), `dark block: --color-${name} should be ${value}`)
    }
    for (const [name, value] of Object.entries(DEFAULT_TOKENS.light)) {
      assert.ok(lightBlock.includes(`--color-${name}: ${value};`), `always-light block: --color-${name} should be ${value}`)
    }
  })

  it('matches the light values in index.css', () => {
    for (const [name, value] of Object.entries(DEFAULT_TOKENS.light)) {
      if (!value.startsWith('#')) continue
      assert.match(css, new RegExp(`--color-${name}:\\s*${value};`, 'i'), `--color-${name} should be ${value}`)
    }
  })
})

describe('themeCss', () => {
  it('generates nothing for the built-in theme', () => {
    assert.equal(themeCss({}), '')
    assert.equal(themeCss({ primary: null, text: '' }), '')
  })

  it('overrides only what a custom colour owns, for both modes and always-dark areas', () => {
    const output = themeCss({ primary: '#1d4ed8' })
    assert.match(output, /^:root:root,:root:root\[data-theme=dark\] :is\(\.palette-light,\.surface-hero,\.surface-sun\)\{/)
    assert.match(output, /--color-brand-600:#1d4ed8;/)
    assert.match(output, /:root:root\[data-theme=dark\],:root:root\[data-theme=dark\] \.palette-theme\{/)
    assert.doesNotMatch(output, /--color-canvas:/)
  })

  it('emits a complete palette for a scoped preview', () => {
    const output = themeCss({ primary: '#1d4ed8' }, { scope: '.theme-preview', mode: 'dark' })
    assert.ok(output.startsWith('.theme-preview.theme-preview{'))
    assert.match(output, new RegExp(`--color-surface:${DEFAULT_TOKENS.dark.surface};`))
    assert.match(output, /--color-primary:#1d4ed8;/)
  })
})

describe('themeContrastIssues', () => {
  it('accepts the built-in palette and flags unreadable choices', async () => {
    const { themeContrastIssues } = await import('./theme.js')
    assert.deepEqual(themeContrastIssues({}), {})
    const issues = themeContrastIssues({ text: '#c8d0cc', primary: '#7a7a7a', secondary: '#a7f0cd' })
    assert.deepEqual(Object.keys(issues).sort(), ['primary', 'secondary', 'text'])
  })
})
