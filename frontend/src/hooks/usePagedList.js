import { useState } from 'react'
import { paginate } from '../lib/pagination'

/**
 * Client-side paging for a list the API returns in full (catalogs,
 * barangays, municipalities). Call `setPage(1)` when a filter changes.
 */
export function usePagedList(items, perPage = 10) {
  const [page, setPage] = useState(1)
  return { ...paginate(items, page, perPage), setPage }
}
