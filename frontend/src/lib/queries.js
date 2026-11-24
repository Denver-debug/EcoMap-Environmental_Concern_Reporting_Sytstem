import { keepPreviousData } from '@tanstack/react-query'
import { api } from './api'

/** Shared query definitions so cache keys stay consistent across screens. */

export const municipalitiesQuery = () => ({
  queryKey: ['municipalities'],
  queryFn: () => api.get('/municipalities').then((response) => response.data),
  staleTime: 10 * 60_000,
})

export const categoriesQuery = () => ({
  queryKey: ['categories'],
  queryFn: () => api.get('/categories').then((response) => response.data),
  staleTime: 10 * 60_000,
})

export const barangaysQuery = (municipalityId) => ({
  queryKey: ['barangays', Number(municipalityId)],
  queryFn: () => api.get(`/municipalities/${municipalityId}/barangays`).then((response) => response.data),
  enabled: Boolean(municipalityId),
  staleTime: 10 * 60_000,
})

export const mapConfigQuery = (municipalityId) => ({
  queryKey: ['map-config', Number(municipalityId)],
  queryFn: () => api.get(`/map/municipalities/${municipalityId}`).then((response) => response.data),
  enabled: Boolean(municipalityId),
  staleTime: 10 * 60_000,
})

export const gamificationSummaryQuery = () => ({
  queryKey: ['gamification', 'summary'],
  queryFn: () => api.get('/gamification/summary').then((response) => response.data),
})

export const reportSummaryQuery = () => ({
  queryKey: ['reports', 'summary'],
  queryFn: () => api.get('/reports/summary').then((response) => response.data),
})

export const staffQuery = (municipalityId) => ({
  queryKey: ['menro', 'staff', Number(municipalityId)],
  queryFn: () => api.get('/menro/staff', { municipality_id: municipalityId }).then((response) => response.data),
  enabled: Boolean(municipalityId),
})

/**
 * Environmental risk grid for a whole municipality. `path` is the
 * community, MENRO, or public endpoint; the response keeps its meta.
 */
export const riskGridQuery = (path, params, options = {}) => ({
  queryKey: ['risk-grid', path, params],
  queryFn: ({ signal }) => api.get(path, params, { signal }),
  staleTime: 60_000,
  placeholderData: keepPreviousData,
  ...options,
})

/**
 * The eco pet with the owner's balance, level, and the pet catalog. Stats
 * fall over time, so it refreshes every few minutes while a page shows it.
 */
export const petQuery = () => ({
  queryKey: ['pet'],
  queryFn: () => api.get('/pet').then((response) => response.data),
  staleTime: 30_000,
  refetchInterval: 5 * 60_000,
})
