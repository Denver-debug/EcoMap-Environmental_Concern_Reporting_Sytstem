import clsx from 'clsx'
import { ChevronRight } from 'lucide-react'
import { Link } from 'react-router'

/**
 * A table on wide screens and stacked cards on narrow screens, so long
 * values stay readable instead of shrinking.
 *
 * columns: [{ key, header, render(row), className, primary, hideOnMobile }]
 * rowLink(row) optionally returns a route for the whole row; rowLabel(row)
 * names that link for screen readers.
 */
export function ResponsiveTable({ columns, rows, rowKey = (row) => row.id, rowLink, rowLabel = () => 'Open record', caption, className }) {
  const primary = columns.find((column) => column.primary) ?? columns[0]
  const secondary = columns.filter((column) => column !== primary && !column.hideOnMobile)

  return (
    <div className={clsx('min-w-0', className)}>
      <div className="hidden overflow-x-auto md:block">
        <table className="w-full border-separate border-spacing-0 text-left text-sm">
          {caption && <caption className="sr-only">{caption}</caption>}
          <thead>
            <tr>
              {columns.map((column) => (
                <th
                  key={column.key}
                  scope="col"
                  className={clsx(
                    'border-b border-line bg-canvas-raised px-3 py-2.5 text-xs font-semibold tracking-wide text-muted uppercase first:rounded-tl-lg last:rounded-tr-lg',
                    column.className,
                  )}
                >
                  {column.header}
                </th>
              ))}
              {rowLink && (
                <th scope="col" className="w-10 border-b border-line bg-canvas-raised last:rounded-tr-lg">
                  <span className="sr-only">Open</span>
                </th>
              )}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr key={rowKey(row)} className="group">
                {columns.map((column) => (
                  <td key={column.key} className={clsx('border-b border-line px-3 py-3 align-middle group-hover:bg-brand-50/50', column.className)}>
                    {column.render ? column.render(row) : row[column.key]}
                  </td>
                ))}
                {rowLink && (
                  <td className="border-b border-line px-2 py-3 text-right group-hover:bg-brand-50/50">
                    <Link
                      to={rowLink(row)}
                      className="inline-flex size-8 items-center justify-center rounded-md text-brand-700 hover:bg-brand-100"
                      aria-label={rowLabel(row)}
                    >
                      <ChevronRight aria-hidden="true" className="size-4" />
                    </Link>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <ul className="space-y-2.5 md:hidden">
        {rows.map((row) => {
          const content = (
            <>
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0 flex-1 font-semibold break-words text-ink">{primary.render ? primary.render(row) : row[primary.key]}</div>
                {rowLink && <ChevronRight aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-muted" />}
              </div>
              {secondary.length > 0 && (
                <dl className="mt-2 grid grid-cols-1 gap-x-4 gap-y-1.5 min-[400px]:grid-cols-2">
                  {secondary.map((column) => (
                    <div key={column.key} className="min-w-0">
                      <dt className="text-[11px] font-semibold tracking-wide text-faint uppercase">{column.header}</dt>
                      <dd className="text-sm break-words text-ink-soft">{column.render ? column.render(row) : row[column.key]}</dd>
                    </div>
                  ))}
                </dl>
              )}
            </>
          )

          return (
            <li key={rowKey(row)}>
              {rowLink ? (
                <Link to={rowLink(row)} className="card block p-3.5 transition-colors hover:border-brand-200">
                  {content}
                </Link>
              ) : (
                <div className="card p-3.5">{content}</div>
              )}
            </li>
          )
        })}
      </ul>
    </div>
  )
}
