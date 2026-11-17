/**
 * One page of a list that is already fully loaded, with the same `meta`
 * shape as the Laravel paginator so <Pagination> can drive either. A page
 * past the end (e.g. after a search narrows the list) shows the last page.
 */
export function paginate(items, page, perPage) {
  const total = items?.length ?? 0
  const lastPage = Math.max(1, Math.ceil(total / perPage))
  const currentPage = Math.min(Math.max(1, page), lastPage)
  const start = (currentPage - 1) * perPage

  return {
    items: (items ?? []).slice(start, start + perPage),
    meta: { current_page: currentPage, last_page: lastPage, per_page: perPage, total },
  }
}
