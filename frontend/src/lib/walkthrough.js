const GAP = 12
const MARGIN = 16

const clamp = (value, min, max) => Math.max(min, Math.min(value, Math.max(min, max)))

/**
 * Where the walkthrough card goes: on the first side of the highlighted
 * area (`target`, a DOMRect-like box) with room for the card, kept inside
 * the viewport. Without a target, or when no side has room, the card is
 * centred, or pinned to the bottom of the screen.
 */
export function placeCard(target, card, viewport, sides = ['bottom', 'top', 'right', 'left']) {
  const { width: vw, height: vh } = viewport
  const { width: cw, height: ch } = card
  const x = (left) => clamp(left, MARGIN, vw - cw - MARGIN)
  const y = (top) => clamp(top, MARGIN, vh - ch - MARGIN)

  if (!target) return { side: 'center', top: y((vh - ch) / 2), left: x((vw - cw) / 2) }

  const centreX = target.left + target.width / 2 - cw / 2
  const centreY = target.top + target.height / 2 - ch / 2
  const fits = {
    bottom: target.bottom + GAP + ch <= vh - MARGIN,
    top: target.top - GAP - ch >= MARGIN,
    right: target.right + GAP + cw <= vw - MARGIN,
    left: target.left - GAP - cw >= MARGIN,
  }

  switch (sides.find((side) => fits[side])) {
    case 'bottom':
      return { side: 'bottom', top: target.bottom + GAP, left: x(centreX) }
    case 'top':
      return { side: 'top', top: target.top - GAP - ch, left: x(centreX) }
    case 'right':
      return { side: 'right', top: y(centreY), left: target.right + GAP }
    case 'left':
      return { side: 'left', top: y(centreY), left: target.left - GAP - cw }
    default:
      return { side: 'center', top: y(vh - ch - MARGIN), left: x(centreX) }
  }
}

/**
 * The first element on screen for a step's target: a selector, or a list
 * tried in order. Elements hidden at this screen size (display: none) are
 * passed over, so one step can point at the desktop or the phone version.
 */
export function findTarget(target, root = document) {
  if (!target) return null
  for (const selector of [target].flat()) {
    const element = [...root.querySelectorAll(selector)].find((candidate) => candidate.getClientRects().length > 0)
    if (element) return element
  }
  return null
}
