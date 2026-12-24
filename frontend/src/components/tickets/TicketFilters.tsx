import { useState, type FormEvent } from 'react'
import { useTicketData } from '../../hooks/useTicketData'
import { priorities, statuses, type Category } from '../../services/tickets'

interface Props {
  filters: URLSearchParams
  apply: (params: URLSearchParams) => void
}

export default function TicketFilters({ filters, apply }: Props) {
  const categories = useTicketData<{ data: Category[] }>(
    '/api/ticket-categories',
  )
  const [selected, setSelected] = useState(filters.get('category_id') || '')

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const values = new FormData(event.currentTarget)
    const next = new URLSearchParams()
    for (const name of ['search', 'status', 'priority', 'category_id']) {
      const value = String(values.get(name) ?? '').trim()
      if (value) next.set(name, value)
    }
    apply(next)
  }

  return (
    <form
      onSubmit={submit}
      aria-label="Filter tickets"
      className="mb-5 rounded-2xl border border-slate-800 bg-slate-900/60 p-5 text-sm text-slate-300"
    >
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-[1.6fr_1fr_1fr_1.2fr]">
        <label className="min-w-0">
          Search
          <input
            type="search"
            name="search"
            className="ticket-input"
            placeholder="Subject or description"
            defaultValue={filters.get('search') || ''}
          />
        </label>
        {(
          [
            ['Status', 'status', statuses],
            ['Priority', 'priority', priorities],
          ] as const
        ).map(([label, key, values]) => (
          <label className="min-w-0" key={key}>
            {label}
            <select
              className="ticket-input"
              name={key}
              defaultValue={filters.get(key) || ''}
            >
              <option value="">
                All {key === 'status' ? 'statuses' : 'priorities'}
              </option>
              {values.map((value) => (
                <option key={value} value={value}>
                  {value[0].toUpperCase() + value.slice(1).replaceAll('_', ' ')}
                </option>
              ))}
            </select>
          </label>
        ))}
        <label className="min-w-0">
          Category
          <select
            className="ticket-input"
            name="category_id"
            value={selected}
            onChange={(event) => setSelected(event.target.value)}
          >
            <option value="">All categories</option>
            {selected &&
              !categories.data?.data.some((c) => String(c.id) === selected) && (
                <option value={selected}>Category #{selected}</option>
              )}
            {categories.data?.data.map((c) => (
              <option value={c.id} key={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
      </div>
      {categories.error && (
        <p role="alert" className="mt-3 text-amber-200">
          Categories unavailable.{' '}
          <button
            type="button"
            onClick={categories.retry}
            className="underline"
          >
            Retry
          </button>
        </p>
      )}
      <div className="mt-4 flex flex-wrap items-center justify-end gap-4">
        <button
          type="button"
          className="p-2 hover:text-white"
          onClick={(e) => {
            e.currentTarget.form?.reset()
            setSelected('')
            apply(new URLSearchParams())
          }}
        >
          Clear filters
        </button>
        <button className="ticket-primary">Apply filters</button>
      </div>
    </form>
  )
}
