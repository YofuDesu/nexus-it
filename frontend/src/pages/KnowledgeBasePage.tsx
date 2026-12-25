import { Link, useSearchParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { usePageFocus } from '../hooks/usePageFocus'
import {
  articlesUrl,
  categoriesUrl,
  libraryPath,
  type Category,
  type ArticlePage,
} from '../services/knowledge'
import { LoadState, StatusPill } from '../components/knowledge/KnowledgeUI'
import Icon from '../components/layout/Icon'

export default function KnowledgeBasePage() {
  const { user } = useAuth()
  const admin = user?.role === 'administrator'
  const writer = admin || user?.role === 'technician'
  const [query, setQuery] = useSearchParams()
  const statuses = admin
    ? ['published', 'draft', 'archived']
    : writer
      ? ['published', 'draft']
      : ['published']
  const status = query.get('status') || ''
  const category = query.get('category_id') || ''
  const search = query.get('search') || ''
  const params = new URLSearchParams()
  if (statuses.includes(status)) params.set('status', status)
  if (category) params.set('category_id', category)
  if (search) params.set('search', search)
  if (query.has('page')) params.set('page', query.get('page') || '1')
  const suffix = params.size ? '?' + params : ''
  const categories = useApiData<{ data: Category[] }>(categoriesUrl)
  const { data, error, retry } = useApiData<ArticlePage>(articlesUrl + suffix)
  const { target, requestFocus } = usePageFocus(!!data)
  function change(key: string, value: string) {
    const next = new URLSearchParams(params)
    if (key !== 'page') next.delete('page')
    if (value) next.set(key, value)
    else next.delete(key)
    if (params.toString() === next.toString()) return
    if (key === 'page') requestFocus()
    setQuery(next)
  }
  const meta = data?.meta
  return (
    <div className="space-y-6">
      <header className="welcome rounded-2xl border border-blue-400/20 p-5 sm:p-8">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <div className="mb-3 flex items-center gap-2 text-xs font-semibold tracking-widest text-blue-200 uppercase">
              <Icon name="book" /> IT support guides
            </div>
            <h1 className="text-3xl font-bold tracking-tight">
              Knowledge base
            </h1>
          </div>
          {writer && (
            <div className="flex flex-wrap gap-3 text-sm">
              {admin && (
                <Link
                  className="rounded-xl border border-blue-200/40 px-4 py-3 hover:bg-white/10"
                  to={libraryPath + '/categories' + suffix}
                >
                  Manage categories
                </Link>
              )}
              <Link
                className="ticket-primary"
                to={libraryPath + '/new' + suffix}
              >
                + New article
              </Link>
            </div>
          )}
        </div>
        <form
          key={suffix}
          role="search"
          className="mt-6 flex flex-col gap-3 sm:flex-row"
          onSubmit={(event) => {
            event.preventDefault()
            change(
              'search',
              String(
                new FormData(event.currentTarget).get('search') ?? '',
              ).trim(),
            )
          }}
        >
          <label className="flex min-w-0 flex-1 items-center gap-3 rounded-xl border border-slate-700 bg-slate-950/80 px-4 text-slate-400 focus-within:ring-2 focus-within:ring-blue-400">
            <Icon name="search" />
            <input
              className="w-full min-w-0 py-3 text-white outline-none"
              type="search"
              name="search"
              aria-label="Search articles"
              defaultValue={search}
              placeholder="Search articles"
              maxLength={100}
            />
          </label>
          <button className="rounded-xl bg-white px-4 py-3 text-sm font-semibold text-slate-950 hover:bg-blue-100">
            Search
          </button>
        </form>
      </header>
      <div className="grid items-start gap-6 xl:grid-cols-[15rem_minmax(0,1fr)]">
        <aside
          aria-label="Article categories"
          className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900 p-4"
        >
          {categories.data ? (
            <>
              <label className="block text-sm xl:hidden">
                Category
                <select
                  className="ticket-input"
                  value={category}
                  onChange={(e) => change('category_id', e.target.value)}
                >
                  <option value="">All categories</option>
                  {categories.data.data.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                      {c.is_active === false ? ' (disabled)' : ''}
                    </option>
                  ))}
                </select>
              </label>
              <div className="hidden xl:block">
                <h2 className="px-3 py-2 text-xs font-semibold tracking-widest text-slate-400 uppercase">
                  Categories
                </h2>
                {[
                  { id: 0, name: 'All categories', slug: '', is_active: true },
                  ...categories.data.data,
                ].map((c) => (
                  <button
                    key={c.id}
                    aria-pressed={(category || '0') === String(c.id)}
                    onClick={() =>
                      change('category_id', c.id ? String(c.id) : '')
                    }
                    className="mt-1 block w-full rounded-lg p-3 text-left text-sm wrap-anywhere hover:bg-slate-800 aria-pressed:bg-blue-500/15 aria-pressed:text-blue-300"
                  >
                    {c.name}
                    {c.is_active === false ? ' (disabled)' : ''}
                  </button>
                ))}
              </div>
            </>
          ) : (
            <LoadState error={categories.error} retry={categories.retry} />
          )}
        </aside>
        <section className="min-w-0">
          {writer && (
            <div
              role="group"
              aria-label="Article status"
              className="mb-4 flex flex-wrap gap-2"
            >
              {['', ...statuses].map((s) => (
                <button
                  key={s}
                  className="rounded-lg border border-slate-700 px-3 py-2 text-sm capitalize hover:border-blue-400 aria-pressed:border-blue-500 aria-pressed:bg-blue-500/15 aria-pressed:text-blue-200"
                  aria-pressed={s === (params.get('status') || '')}
                  onClick={() => change('status', s)}
                >
                  {s === 'draft'
                    ? admin
                      ? 'Drafts'
                      : 'My drafts'
                    : s || 'All articles'}
                </button>
              ))}
            </div>
          )}
          <div tabIndex={-1} ref={target} className="scroll-mt-24">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3 text-sm">
              <p role="status" className="text-slate-400 wrap-anywhere">
                {meta &&
                  meta.total +
                    ' ' +
                    (meta.total === 1 ? 'article' : 'articles')}
                {search && ' matching “' + search + '”'}
              </p>
              {!!query.size && (
                <button
                  className="text-blue-300 hover:underline"
                  onClick={() => setQuery({})}
                >
                  Clear filters
                </button>
              )}
            </div>
            {!data ? (
              <LoadState error={error} retry={retry} />
            ) : (
              <>
                {!data.data.length && (
                  <div className="rounded-2xl border border-dashed border-slate-700 p-8 text-center">
                    <h2 className="font-semibold">
                      {params.size ? 'No matching articles' : 'No articles yet'}
                    </h2>
                    <p className="mt-2 text-sm text-slate-400">
                      {params.size
                        ? 'Try another search or clear your filters.'
                        : writer
                          ? 'Choose New article to write the first guide.'
                          : 'Published guides will appear here.'}
                    </p>
                  </div>
                )}
                <ul className="space-y-3">
                  {data.data.map((a) => (
                    <li key={a.id}>
                      <Link
                        to={libraryPath + '/' + a.id + suffix}
                        className="group block rounded-2xl border border-slate-800 bg-slate-900 p-5 wrap-anywhere hover:border-blue-500 sm:p-6"
                      >
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs font-medium text-blue-300">
                          <span>{a.category.name}</span>
                          {writer && <StatusPill status={a.status} />}
                        </div>
                        <div className="mt-3 flex items-center justify-between gap-3">
                          <h2 className="text-lg font-semibold group-hover:text-blue-300">
                            {a.title}
                          </h2>
                          <Icon name="arrow" />
                        </div>
                        <p className="mt-2 line-clamp-2 text-sm leading-6 text-slate-300">
                          {a.summary}
                        </p>
                        <p className="mt-4 text-xs text-slate-400">
                          Updated {new Date(a.updated_at).toLocaleDateString()}
                          {admin && a.author && ' · ' + a.author.name}
                        </p>
                      </Link>
                    </li>
                  ))}
                </ul>
                {meta && (meta.last_page > 1 || meta.current_page > 1) && (
                  <nav
                    aria-label="Article pages"
                    className="mt-5 flex flex-wrap items-center justify-between gap-2 text-sm"
                  >
                    <button
                      className="rounded-lg border border-slate-700 p-3 disabled:opacity-40"
                      disabled={meta.current_page === 1}
                      onClick={() =>
                        change('page', String(meta.current_page - 1))
                      }
                    >
                      Previous
                    </button>
                    {meta.current_page} / {meta.last_page}
                    <button
                      className="rounded-lg border border-slate-700 p-3 disabled:opacity-40"
                      disabled={meta.current_page >= meta.last_page}
                      onClick={() =>
                        change('page', String(meta.current_page + 1))
                      }
                    >
                      Next
                    </button>
                  </nav>
                )}
              </>
            )}
          </div>
        </section>
      </div>
    </div>
  )
}
