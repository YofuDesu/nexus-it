import type { AssetPage } from '../../services/assets'
export default function RecordPages({
  meta,
  change,
  label,
}: {
  meta: AssetPage['meta']
  change: (n: number) => void
  label: string
}) {
  const { current_page: page, last_page: last } = meta
  if (last <= 1 && page === 1) return null
  return (
    <nav
      aria-label={label}
      className="flex flex-wrap items-center justify-between gap-2 pt-4 text-sm"
    >
      <button
        type="button"
        className="rounded-lg border border-slate-700 px-3 py-2 disabled:opacity-40"
        disabled={page === 1}
        onClick={() => change(page - 1)}
      >
        Previous
      </button>
      <span className="text-slate-300">
        {page} / {last}
      </span>
      <button
        type="button"
        className="rounded-lg border border-slate-700 px-3 py-2 disabled:opacity-40"
        disabled={page >= last}
        onClick={() => change(page + 1)}
      >
        Next
      </button>
    </nav>
  )
}
