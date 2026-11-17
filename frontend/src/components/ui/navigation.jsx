import clsx from 'clsx'
import { ChevronDown, ChevronLeft, ChevronRight, Search, SlidersHorizontal, X } from 'lucide-react'
import { useId, useLayoutEffect, useRef, useState } from 'react'
import { formatNumber } from '../../lib/format'

export function PageHeader({ title, subtitle, eyebrow, actions, className }) {
  return (
    <div className={clsx('flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between', className)}>
      <div className="min-w-0">
        {eyebrow && <div className="mb-1">{eyebrow}</div>}
        <h1 className="text-2xl leading-tight font-bold tracking-tight sm:text-[1.75rem]">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-muted">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  )
}

/**
 * Segmented tabs. A pill slides to the selected tab; it is positioned
 * directly on the DOM so resizing never causes a re-render.
 */
export function Tabs({ tabs, value, onChange, label = 'Sections', className }) {
  const list = useRef(null)
  const pill = useRef(null)

  useLayoutEffect(() => {
    const listNode = list.current
    const pillNode = pill.current
    if (!listNode || !pillNode) return undefined

    const place = () => {
      const selected = listNode.querySelector('[aria-selected="true"]')
      pillNode.style.opacity = selected ? '1' : '0'
      if (!selected) return
      pillNode.style.transform = `translateX(${selected.offsetLeft}px)`
      pillNode.style.width = `${selected.offsetWidth}px`
    }

    place()
    const observer = new ResizeObserver(place)
    listNode.querySelectorAll('[role="tab"]').forEach((tab) => observer.observe(tab))
    return () => observer.disconnect()
  }, [value, tabs])

  return (
    <div className={clsx('-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0', className)}>
      <div ref={list} role="tablist" aria-label={label} className="relative inline-flex min-w-full gap-1 rounded-xl bg-surface p-1 shadow-[var(--shadow-card)] ring-1 ring-line sm:min-w-0">
        <span
          ref={pill}
          aria-hidden="true"
          className="absolute inset-y-1 left-0 rounded-lg bg-primary opacity-0 shadow-[var(--shadow-glow)] transition-[transform,width] duration-300 ease-[cubic-bezier(0.2,0.7,0.2,1)]"
        />
        {tabs.map((tab) => {
          const selected = tab.value === value
          return (
            <button
              key={tab.value}
              type="button"
              role="tab"
              aria-selected={selected}
              onClick={() => onChange(tab.value)}
              className={clsx(
                'relative inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg px-3.5 text-sm font-semibold whitespace-nowrap transition-colors duration-200',
                selected ? 'text-on-primary' : 'text-ink-soft hover:bg-brand-50 hover:text-ink',
              )}
            >
              {tab.label}
              {tab.count !== undefined && (
                <span className={clsx('tabular rounded-full px-1.5 text-xs transition-colors', selected ? 'bg-white/20' : 'bg-canvas text-muted')}>
                  {formatNumber(tab.count)}
                </span>
              )}
            </button>
          )
        })}
      </div>
    </div>
  )
}

/** Pagination for Laravel paginator `meta`. */
export function Pagination({ meta, onPageChange, className }) {
  if (!meta || meta.last_page <= 1) return null

  return (
    <nav aria-label="Pagination" className={clsx('flex items-center justify-between gap-3 pt-4', className)}>
      <p className="text-sm text-muted">
        Page <span className="tabular font-semibold text-ink">{meta.current_page}</span> of{' '}
        <span className="tabular">{meta.last_page}</span>
        {meta.total !== undefined && <span className="hidden sm:inline"> · {formatNumber(meta.total)} total</span>}
      </p>
      <div className="flex gap-2">
        <button
          type="button"
          disabled={meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}
          className="inline-flex min-h-10 items-center gap-1 rounded-lg bg-surface px-3 text-sm font-semibold text-ink-soft ring-1 ring-line-strong ring-inset hover:bg-canvas disabled:opacity-50"
        >
          <ChevronLeft aria-hidden="true" className="size-4" />
          <span className="hidden sm:inline">Previous</span>
          <span className="sr-only sm:hidden">Previous page</span>
        </button>
        <button
          type="button"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onPageChange(meta.current_page + 1)}
          className="inline-flex min-h-10 items-center gap-1 rounded-lg bg-surface px-3 text-sm font-semibold text-ink-soft ring-1 ring-line-strong ring-inset hover:bg-canvas disabled:opacity-50"
        >
          <span className="hidden sm:inline">Next</span>
          <span className="sr-only sm:hidden">Next page</span>
          <ChevronRight aria-hidden="true" className="size-4" />
        </button>
      </div>
    </nav>
  )
}

export function SearchInput({ value, onChange, placeholder = 'Search', label = 'Search', className }) {
  const id = useId()

  return (
    <div className={clsx('min-w-0', className)}>
      <label htmlFor={id} className="mb-1 block text-xs font-medium text-muted">
        {label}
      </label>
      <div className="relative">
        <Search aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
        <input
          id={id}
          type="search"
          value={value}
          onChange={(event) => onChange(event.target.value)}
          placeholder={placeholder}
          className="block h-10 w-full min-w-0 rounded-lg border border-line-strong bg-surface pr-9 pl-9 text-sm placeholder:text-faint focus:border-brand-500 focus:ring-3 focus:ring-brand-100 focus:outline-none"
        />
        {value && (
          <button
            type="button"
            onClick={() => onChange('')}
            className="absolute top-1/2 right-1.5 inline-flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted hover:bg-canvas"
            aria-label="Clear search"
          >
            <X aria-hidden="true" className="size-4" />
          </button>
        )}
      </div>
    </div>
  )
}

/**
 * Responsive grid for filter controls. On phones the controls fold behind a
 * toggle so results are visible without scrolling past every filter.
 */
export function FilterBar({ children, actions, className, activeCount = 0 }) {
  const [open, setOpen] = useState(false)
  const id = useId()

  return (
    <div className={clsx('card p-3 sm:p-4', className)}>
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        aria-controls={id}
        className="flex min-h-10 w-full items-center justify-between gap-2 rounded-lg px-1 text-sm font-semibold text-ink-soft md:hidden"
      >
        <span className="inline-flex items-center gap-2">
          <SlidersHorizontal aria-hidden="true" className="size-4" />
          Filters{activeCount > 0 ? ` · ${activeCount} active` : ''}
        </span>
        <ChevronDown aria-hidden="true" className={clsx('size-4 transition-transform', open && 'rotate-180')} />
      </button>
      <div id={id} className={clsx(open ? 'mt-3 block' : 'hidden', 'md:mt-0 md:block')}>
        <div className="grid grid-cols-1 gap-3 min-[480px]:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">{children}</div>
        {actions && <div className="mt-3 flex flex-wrap justify-end gap-2">{actions}</div>}
      </div>
    </div>
  )
}
