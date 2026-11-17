/** Short map caption that is honest about the boundary data shown. */
export function coverageLabel(config) {
  if (!config) return undefined
  if (!config.has_boundary && !config.boundary) return `${config.name} · No boundary configured`
  return `${config.name} coverage · ${config.boundary_verified ? 'Verified boundary' : 'Illustrative boundaries'}`
}
