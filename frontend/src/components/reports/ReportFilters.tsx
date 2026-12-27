import { fields, label, type Report } from '../../services/reports'

const control =
  'mt-1.5 block min-h-10 w-full min-w-0 rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus:border-blue-400 [color-scheme:dark]'

interface Props {
  report: Report
  draft: URLSearchParams
  update: (next: URLSearchParams) => void
  apply: (next: URLSearchParams) => void
}

export default function ReportFilters({ report, draft, update, apply }: Props) {
  function change(key: string, value: string) {
    const next = new URLSearchParams(draft)
    if (value) next.set(key, value)
    else next.delete(key)
    update(next)
  }

  return (
    <form
      className="rounded-2xl border border-slate-800 bg-slate-900 p-4 sm:p-5"
      onSubmit={(e) => {
        e.preventDefault()
        apply(draft)
      }}
    >
      <div className="grid gap-4 text-xs font-medium text-slate-300 sm:grid-cols-2 xl:grid-cols-4">
        {['from', 'to'].map((key) => (
          <label key={key} className="min-w-0">
            {label(key)}
            <input
              type="date"
              className={control}
              value={draft.get(key) ?? ''}
              onChange={(e) => change(key, e.target.value)}
              min={
                key === 'to'
                  ? (draft.get('from') ?? '1000-01-01')
                  : '1000-01-01'
              }
              max={
                key === 'from'
                  ? (draft.get('to') ?? '9999-12-30')
                  : '9999-12-30'
              }
            />
          </label>
        ))}
        {fields[report].map(([key, title, options]) => (
          <label key={key} className="min-w-0">
            {title}
            {options ? (
              <select
                className={control}
                value={draft.get(key) ?? ''}
                onChange={(e) => change(key, e.target.value)}
              >
                <option value="">All</option>
                {options.map((option) => (
                  <option key={option} value={option}>
                    {label(option)}
                  </option>
                ))}
              </select>
            ) : (
              <input
                className={control}
                value={draft.get(key) ?? ''}
                placeholder={key === 'event' ? 'e.g. status_changed' : 'Any'}
                pattern={
                  key === 'event' ? '[a-z][a-z_]{0,49}' : '[1-9][0-9]{0,18}'
                }
                title={
                  key === 'event'
                    ? 'Use lowercase letters and underscores'
                    : 'Enter a positive ID'
                }
                inputMode={key === 'event' ? 'text' : 'numeric'}
                onChange={(e) => change(key, e.target.value)}
              />
            )}
          </label>
        ))}
        <div className="flex flex-wrap items-end gap-2 text-sm">
          <button className="rounded-lg bg-blue-600 px-4 py-2.5 font-semibold text-white hover:bg-blue-500">
            Apply filters
          </button>
          <button
            type="button"
            className="rounded-lg px-3 py-2.5 hover:bg-slate-800"
            onClick={() => apply(new URLSearchParams())}
          >
            Reset
          </button>
        </div>
      </div>
    </form>
  )
}
