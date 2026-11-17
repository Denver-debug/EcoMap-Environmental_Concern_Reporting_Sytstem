import clsx from 'clsx'
import { useEffect, useState } from 'react'
import { flushSync } from 'react-dom'
import { LogoMark } from '../../components/ui/brand'
import { useSettings } from '../../hooks/useSettings'
import { apiUrl } from '../../lib/api'
import { formatDate, formatDateTime, formatDuration, formatNumber, formatPercent } from '../../lib/format'

const currentTime = () => new Date()

function PrintSection({ title, children, className }) {
  return (
    <section className={clsx('mt-6 break-inside-avoid', className)}>
      <h2 className="mb-2 border-b border-line-strong pb-1 text-sm font-bold tracking-wide uppercase">{title}</h2>
      {children}
    </section>
  )
}

/** A plain table: the first `textColumns` columns are text, the rest right-aligned numbers. */
function PrintTable({ headers, rows, textColumns = 1, empty = 'None in this period.' }) {
  if (!rows.length) return <p className="text-sm text-muted">{empty}</p>

  return (
    <table className="w-full border-collapse text-sm">
      <thead>
        <tr>
          {headers.map((header, index) => (
            <th key={header} scope="col" className={clsx('border-b border-line-strong py-1 font-semibold', index < textColumns ? 'text-left' : 'text-right')}>
              {header}
            </th>
          ))}
        </tr>
      </thead>
      <tbody>
        {rows.map((row, rowIndex) => (
          <tr key={rowIndex} className="break-inside-avoid">
            {row.map((cell, index) => (
              <td key={index} className={clsx('border-b border-line py-1 align-top', index < textColumns ? 'pr-4 text-left' : 'tabular pl-4 text-right')}>
                {cell}
              </td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

/**
 * The analytics page as a printable municipal report (A4, light colours in
 * either theme): tables instead of charts and maps, which print poorly.
 * Hidden on screen; the page's "Print report" button opens it.
 */
export function AnalyticsPrintReport({ data, officeName, filtersLabel, preparedBy, timeZone }) {
  const { branding } = useSettings()
  const [printedAt, setPrintedAt] = useState(currentTime)

  // Stamp the moment of printing, not of loading; flushSync renders it before the print snapshot.
  useEffect(() => {
    const stamp = () => flushSync(() => setPrintedAt(currentTime()))
    window.addEventListener('beforeprint', stamp)
    return () => window.removeEventListener('beforeprint', stamp)
  }, [])

  const totals = data.totals
  const share = (count) => (totals.total > 0 ? formatPercent((count / totals.total) * 100) : '—')
  const logo = branding.assets?.primary_logo
  const reporting = data.by_barangay.filter((row) => row.count > 0)
  const quiet = data.by_barangay.length - reporting.length

  return (
    <article className="palette-light hidden bg-white text-ink print:block" aria-label="Printable report">
      <header className="flex items-start justify-between gap-6 border-b-2 border-ink pb-3">
        <div className="flex items-center gap-3">
          {logo ? <img src={apiUrl(logo)} alt="" className="h-12 w-auto max-w-[9rem] object-contain" /> : <LogoMark className="size-10" />}
          <div>
            <p className="text-lg font-bold">{branding.name}</p>
            {branding.organization && <p className="text-xs text-muted">{branding.organization}</p>}
          </div>
        </div>
        <div className="text-right text-xs text-muted">
          <p>Prepared {formatDateTime(printedAt, timeZone, { withYear: true })}</p>
          {preparedBy && <p>by {preparedBy}</p>}
        </div>
      </header>

      <h1 className="mt-4 text-xl font-bold">Environmental concern report · {data.municipality.name}</h1>
      <p className="mt-1 text-sm text-ink-soft">
        {[officeName, `${formatDate(data.period.from, timeZone)} to ${formatDate(data.period.to, timeZone)}`, filtersLabel].filter(Boolean).join(' · ')}
      </p>
      {data.contains_demo_data && <p className="mt-2 text-sm font-semibold">Contains demonstration data · Not live municipal records</p>}

      <PrintSection title="Summary">
        <PrintTable
          headers={['Measure', 'Value']}
          rows={[
            ['Reports submitted in the period', formatNumber(totals.total)],
            ['Pending verification', formatNumber(totals.pending_verification)],
            ['Verified and in response', formatNumber(totals.verified + totals.assigned + totals.in_progress)],
            ['Resolved', formatNumber(totals.resolved)],
            ['Rejected', formatNumber(totals.rejected)],
            ['Duplicate', formatNumber(totals.duplicate)],
            ['Median time to verify', `${formatDuration(data.response_times.verification.median_hours)} (${formatNumber(data.response_times.verification.count)} reports)`],
            ['Median time to resolve', `${formatDuration(data.response_times.resolution.median_hours)} (${formatNumber(data.response_times.resolution.count)} reports)`],
          ]}
        />
      </PrintSection>

      <div className="grid grid-cols-2 gap-x-8">
        <PrintSection title="By status">
          <PrintTable headers={['Status', 'Reports', 'Share']} rows={data.by_status.map((row) => [row.label, formatNumber(row.count), share(row.count)])} />
        </PrintSection>
        <PrintSection title="By category">
          <PrintTable
            headers={['Category', 'Reports', 'Share']}
            rows={data.by_category.filter((row) => row.count > 0).map((row) => [row.name, formatNumber(row.count), share(row.count)])}
          />
        </PrintSection>
      </div>

      <PrintSection title="By barangay">
        <PrintTable headers={['Barangay', 'Reports', 'Resolved']} rows={reporting.map((row) => [row.name, formatNumber(row.count), formatNumber(row.resolved)])} />
        {quiet > 0 && <p className="mt-1 text-xs text-muted">{formatNumber(quiet)} other {quiet === 1 ? 'barangay had' : 'barangays had'} no reports in this period.</p>}
      </PrintSection>

      <PrintSection title="Monthly trend">
        <PrintTable
          headers={['Month', 'Submitted', 'Verified', 'Resolved']}
          rows={data.monthly.map((row) => [row.label, formatNumber(row.submitted), formatNumber(row.verified), formatNumber(row.resolved)])}
        />
      </PrintSection>

      <PrintSection title="Recurring locations">
        <PrintTable
          headers={['Barangay', 'Main concern', 'Near', 'Verified reports']}
          textColumns={2}
          rows={data.hotspots.map((spot) => [
            spot.barangay ?? 'Unspecified barangay',
            spot.top_category ?? 'Mixed',
            `${spot.lat.toFixed(3)}, ${spot.lng.toFixed(3)}`,
            formatNumber(spot.count),
          ])}
          empty="No location had repeated verified reports in this period."
        />
      </PrintSection>

      <PrintSection title="Community participation">
        <PrintTable
          headers={['Measure', 'Value']}
          rows={[
            ['Active challenges', formatNumber(data.participation.active_challenges)],
            ['Participants', formatNumber(data.participation.participants)],
            ['Reports counted in challenges', formatNumber(data.participation.verified_contributions)],
            ['EcoPoints issued', formatNumber(data.participation.points_issued)],
          ]}
        />
      </PrintSection>

      <footer className="mt-8 border-t border-line-strong pt-2 text-[11px] leading-4 text-muted">
        Each report is counted once, under its current status. Recurring locations group verified reports within about 500 m; they show where concerns
        are reported repeatedly, not their cause. Reporter identities are not included.
      </footer>
    </article>
  )
}
