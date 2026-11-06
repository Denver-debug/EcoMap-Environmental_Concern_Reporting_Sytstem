/**
 * Colours drawn on top of map imagery. Base maps look the same in light and
 * dark mode, so these stay fixed rather than following the interface theme
 * (controls, popups, and legends do follow it).
 */
export const MAP_COLORS = {
  boundary: '#063d33',
  boundaryFill: '#10a56f',
  barangay: '#10a56f',
  hotspot: '#063d33',
  device: '#1570b3',
  route: '#1570b3',
  routeCasing: '#ffffff',
  routeAlternative: '#5b6b64',
  start: '#063d33',
}

/**
 * Environmental risk grid, green to red (ColorBrewer RdYlGn). The order
 * carries the meaning; each level also has a text label in the legend and
 * tooltips, so colour is never the only cue.
 */
export const RISK_COLORS = {
  low: '#1a9850',
  moderate: '#fee08b',
  high: '#fc8d59',
  severe: '#d73027',
}
