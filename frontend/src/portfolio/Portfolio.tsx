import { useLayoutEffect, useRef, useState } from 'react'
import { Link, useLocation } from 'react-router'
import Icon from '../components/layout/Icon'
import StatusBadge from '../components/tickets/StatusBadge'
import { records, type Example } from './records'

const sections = [
  { path: '/tickets', title: 'Tickets', icon: 'ticket' },
  { path: '/assets', title: 'Equipment', icon: 'asset' },
  { path: '/knowledge-base', title: 'Knowledge base', icon: 'book' },
] as const

type Section = (typeof sections)[number]
function title(row: Example, section: Section) {
  if (section.icon === 'asset') return row.device
  if (section.icon === 'book') return row.guide
  return row.issue
}

function Explorer({ section }: { section: Section }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [id, setId] = useState(records[0].id)
  const [showDetail, setShowDetail] = useState(false)
  const [guide, setGuide] = useState(section.icon === 'book')
  const [capacity, setCapacity] = useState(records.length)
  const pane = useRef<HTMLDivElement>(null)
  const results = records.filter(
    (row) =>
      (!status || row.status === status) &&
      [
        row.id,
        row.issue,
        row.device,
        row.location,
        row.tag,
        row.guide,
        row.priority,
      ]
        .join(' ')
        .toLowerCase()
        .includes(search.trim().toLowerCase()),
  )
  const active = results.find((row) => row.id === id) ?? results[0]
  // Measure the remaining space after the header, navigation and filters.
  const hasResults = results.length > 0
  useLayoutEffect(() => {
    const element = pane.current
    if (!element) return
    const observer = new ResizeObserver(([entry]) => {
      const { width, height } = entry.contentRect
      const rowHeight = width < 440 || (width >= 860 && width < 960) ? 82 : 68
      setCapacity(Math.max(1, Math.floor((height - 54) / rowHeight)))
    })
    observer.observe(element)
    return () => observer.disconnect()
  }, [hasResults])
  const page = Math.floor(results.indexOf(active) / capacity)
  const pages = Math.ceil(results.length / capacity)
  const visible = results.slice(page * capacity, (page + 1) * capacity)
  function select(row: Example) {
    setId(row.id)
    setGuide(section.icon === 'book')
  }
  function focusPanel(selector: string) {
    requestAnimationFrame(() =>
      document
        .querySelector<HTMLElement>(selector)
        ?.focus({ preventScroll: true }),
    )
  }
  return (
    <>
      <div className="filters">
        <label className="flex min-w-0 flex-1 items-center gap-3 rounded-xl border border-slate-700 bg-slate-900 px-4 py-3 text-slate-400 focus-within:border-blue-400">
          <Icon name="search" />
          <input
            type="search"
            aria-label="Search records"
            placeholder="Search by issue, device or asset tag"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setShowDetail(false)
              setId(-1)
            }}
            className="w-full min-w-0 text-sm text-white placeholder:text-slate-400 focus-visible:outline-none"
          />
        </label>
        <select
          aria-label="Ticket status"
          value={status}
          onChange={(e) => {
            setStatus(e.target.value)
            setShowDetail(false)
            setId(-1)
          }}
          className="rounded-xl border border-slate-700 bg-slate-900 px-4 py-3 text-sm"
        >
          <option value="">All ticket statuses</option>
          {['open', 'in_progress', 'pending', 'resolved', 'closed'].map((s) => (
            <option key={s} value={s}>
              {s[0].toUpperCase() + s.slice(1).replace('_', ' ')}
            </option>
          ))}
        </select>
      </div>
      {!active ? (
        <div role="status" className="rounded-xl bg-slate-900 p-8 text-center">
          No matching records.{' '}
          <button
            onClick={() => {
              setSearch('')
              setStatus('')
            }}
            className="text-blue-300 underline"
          >
            Reset filters
          </button>
        </div>
      ) : (
        <div ref={pane} className="workspace" data-detail={showDetail}>
          <section className="results rounded-2xl border border-slate-800 bg-slate-900/70">
            <h2 className="flex items-center justify-between p-5 font-semibold">
              {section.title}
              <span className="flex items-center gap-2 text-xs font-normal text-slate-300">
                {pages > 1 && (
                  <button
                    aria-label="Previous page"
                    disabled={!page}
                    onClick={() => select(results[(page - 1) * capacity])}
                  >
                    ‹
                  </button>
                )}
                <span aria-live="polite">
                  {pages > 1
                    ? `${page + 1} / ${pages}`
                    : `${results.length} result${results.length === 1 ? '' : 's'}`}
                </span>
                {pages > 1 && (
                  <button
                    aria-label="Next page"
                    disabled={page + 1 === pages}
                    onClick={() => select(results[(page + 1) * capacity])}
                  >
                    ›
                  </button>
                )}
              </span>
            </h2>
            {visible.map((row) => (
              <button
                key={row.id}
                aria-pressed={row === active}
                onClick={() => {
                  select(row)
                  setShowDetail(true)
                  if (
                    window.matchMedia('(max-width: 899px), (max-height: 519px)')
                      .matches
                  )
                    focusPanel('#detail')
                }}
                className="flex w-full flex-wrap items-center justify-between gap-3 border-t border-slate-800 p-5 text-left hover:bg-slate-800 aria-pressed:bg-blue-500/10 aria-pressed:shadow-[inset_3px_0_0_#60a5fa]"
              >
                <span className="min-w-0 flex-1">
                  <span className="mb-1 block font-mono text-xs text-blue-300">
                    #{row.id} · {row.tag}
                  </span>
                  <span className="block text-sm font-medium">
                    {title(row, section)}
                  </span>
                </span>
                <StatusBadge status={row.status} />
              </button>
            ))}
          </section>
          <section
            id="detail"
            tabIndex={-1}
            className="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-7"
          >
            <div className="detail-bar">
              <button
                className="back"
                onClick={() => {
                  setShowDetail(false)
                  focusPanel('.results [aria-pressed=true]')
                }}
              >
                ‹ Back
              </button>
              <button className="switch" onClick={() => setGuide(!guide)}>
                {guide ? 'Ticket details' : 'Related guide'}
              </button>
            </div>
            <div className="summary" hidden={guide}>
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="font-mono text-xs text-blue-300">
                  TICKET #{active.id}
                </span>
                <StatusBadge status={active.status} />
              </div>
              <h2 className="mt-5 text-xl font-bold">{active.issue}</h2>
              <p className="mt-3 text-sm leading-6 text-slate-300">
                {active.note}
              </p>
              <dl className="my-5 grid gap-3 border-y border-slate-800 py-5 text-sm">
                {Object.entries({
                  Priority: active.priority,
                  Equipment: active.device,
                  'Asset tag': active.tag,
                  Location: active.location,
                }).map(([key, value]) => (
                  <div
                    key={key}
                    className="flex flex-wrap justify-between gap-2"
                  >
                    <dt className="text-slate-400">{key}</dt>
                    <dd className="capitalize">{value}</dd>
                  </div>
                ))}
              </dl>
            </div>
            <div className="guide" hidden={!guide}>
              <div className="mb-3 flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-teal-300">
                <Icon name="book" />
                Related guide
              </div>
              <h3 className="font-semibold">{active.guide}</h3>
              <ol className="mt-3 list-decimal space-y-2 pl-5 text-sm leading-6 text-slate-300 marker:text-teal-300">
                {active.steps.map((step) => (
                  <li key={step}>{step}</li>
                ))}
              </ol>
            </div>
          </section>
        </div>
      )}
    </>
  )
}

export default function Portfolio() {
  const location = useLocation()
  const section =
    sections.find((s) => s.path === location.pathname) ?? sections[0]
  return (
    <div className="preview">
      <header className="border-b border-slate-800 bg-slate-900/60">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-5 sm:px-8">
          <Link to="/" className="flex items-center gap-3 text-xl font-bold">
            <span className="grid size-9 place-items-center rounded-xl bg-blue-600">
              N
            </span>
            <span>
              Nexus <span className="text-blue-400">IT</span>
            </span>
          </Link>
          <span className="rounded-full border border-slate-700 px-3 py-1 text-xs text-slate-300">
            Portfolio preview
          </span>
        </div>
      </header>
      <main className="mx-auto max-w-6xl px-4 py-8 sm:px-8 sm:py-11">
        <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">
          IT service desk
        </h1>
        <p className="mt-3 text-sm leading-6 text-slate-400">
          Explore sample tickets, linked equipment and troubleshooting guides.
          All records are fictional and read-only.
        </p>
        <nav aria-label="Workspace" className="mt-6 mb-5 flex flex-wrap gap-2">
          {sections.map((s) => (
            <Link
              key={s.path}
              to={s.path}
              aria-current={section === s ? 'page' : undefined}
              className="flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-300 hover:bg-slate-800 aria-[current=page]:bg-blue-600 aria-[current=page]:text-white"
            >
              <Icon name={s.icon} />
              {s.title}
            </Link>
          ))}
        </nav>
        <Explorer key={section.path} section={section} />
      </main>
    </div>
  )
}
