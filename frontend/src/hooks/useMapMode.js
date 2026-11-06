import { useStoredChoice } from './useStoredChoice'

const MODES = ['markers', 'risk']
const RISK_STYLES = ['heat', 'grid']

/** Markers or the risk heatmap, remembered per map in this browser. */
export function useMapMode(storageKey) {
  return useStoredChoice(storageKey, MODES, 'markers')
}

/** How the risk layer is drawn: a smooth heat glow or square cells. */
export function useRiskStyle() {
  return useStoredChoice('ecomap.riskStyle', RISK_STYLES, 'heat')
}
