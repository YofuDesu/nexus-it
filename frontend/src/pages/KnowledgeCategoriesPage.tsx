import { useState, type FormEvent } from 'react'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { useKnowledgeWrite } from '../hooks/useKnowledgeWrite'
import { categoriesUrl, type Category } from '../services/knowledge'
import {
  BackToLibrary,
  LoadState,
  SaveNotice,
} from '../components/knowledge/KnowledgeUI'

export default function KnowledgeCategoriesPage() {
  const { data, error, retry } = useApiData<{ data: Category[] }>(categoriesUrl)
  const [current, setCurrent] = useState<Category>()
  const [notice, setNotice] = useState('')
  const action = useKnowledgeWrite()
  function select(c?: Category) {
    setCurrent(c)
    setNotice('')
    action.clear()
  }
  function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const fields = new FormData(e.currentTarget)
    const name = String(fields.get('name') ?? '').trim()
    const active = fields.has('active')
    if (
      current?.is_active &&
      !active &&
      !window.confirm(
        'Disable this category? It will no longer be available for new drafts.',
      )
    )
      return
    void action.save<Category>(
      current ? categoriesUrl + '/' + current.id : categoriesUrl,
      current ? 'PATCH' : 'POST',
      current
        ? { name, is_active: active, version: current.version }
        : { name, slug: String(fields.get('slug') ?? '').trim() },
      (result) => {
        setCurrent(undefined)
        setNotice(result.name + ' saved.')
        retry()
      },
    )
  }
  return (
    <>
      <BackToLibrary />
      <h1 className="mb-6 text-3xl font-bold">Manage categories</h1>
      {notice && (
        <p role="status" className="mb-4 text-emerald-300 wrap-anywhere">
          {notice}
        </p>
      )}
      {!data ? (
        <LoadState error={error} retry={retry} />
      ) : (
        <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
          <form
            key={current?.id || 'new'}
            className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-sm"
            onSubmit={save}
          >
            <fieldset className="grid min-w-0 gap-5" disabled={action.saving}>
              <h2 className="text-lg font-semibold">
                {current ? 'Edit category' : 'New category'}
              </h2>
              <label>
                Name
                <input
                  name="name"
                  required
                  pattern=".*\S.*"
                  className="ticket-input"
                  maxLength={100}
                  defaultValue={current?.name}
                  aria-invalid={!!action.error?.fields.name}
                />
              </label>
              <label>
                Slug
                <input
                  name="slug"
                  required
                  readOnly={!!current}
                  className="ticket-input read-only:text-slate-400"
                  pattern="[a-z0-9]+(-[a-z0-9]+)*"
                  maxLength={100}
                  defaultValue={current?.slug}
                  aria-invalid={!!action.error?.fields.slug}
                  placeholder="remote-access"
                />
                <span className="mt-2 block text-xs text-slate-400">
                  {current
                    ? 'The slug is permanent.'
                    : 'Use lowercase letters, numbers and single hyphens. The slug is permanent.'}
                </span>
              </label>
              {current && (
                <label className="flex items-center gap-3">
                  <input
                    type="checkbox"
                    name="active"
                    className="size-4"
                    defaultChecked={current.is_active}
                  />
                  Active category
                </label>
              )}
              <div className="flex flex-wrap items-center gap-3">
                <button className="ticket-primary">
                  {action.saving
                    ? 'Saving…'
                    : current
                      ? 'Save category'
                      : 'Create category'}
                </button>
                {current && (
                  <button
                    type="button"
                    className="p-3"
                    onClick={() => select()}
                  >
                    Cancel
                  </button>
                )}
              </div>
            </fieldset>
            <SaveNotice action={action} />
            {action.error?.status === 409 && (
              <button
                type="button"
                className="text-blue-300 underline"
                onClick={() => {
                  select()
                  retry()
                }}
              >
                Reload categories
              </button>
            )}
          </form>
          <section className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900 p-5">
            <h2 className="mb-4 text-lg font-semibold">
              Categories ({data.data.length})
            </h2>
            {data.data.map((c) => (
              <div
                className="flex flex-wrap items-center gap-3 border-t border-slate-800 py-3 text-sm"
                key={c.id}
              >
                <div className="mr-auto min-w-0 wrap-anywhere">
                  <p className="font-medium">{c.name}</p>
                  <p className="text-xs text-slate-400">{c.slug}</p>
                </div>
                <span
                  className={
                    c.is_active ? 'text-emerald-300' : 'text-slate-400'
                  }
                >
                  {c.is_active ? 'Active' : 'Disabled'}
                </span>
                <button
                  className="p-3 text-blue-300 hover:underline"
                  aria-label={'Edit ' + c.name}
                  disabled={action.saving}
                  onClick={() => {
                    select(c)
                    window.scrollTo(0, 0)
                  }}
                >
                  Edit
                </button>
              </div>
            ))}
          </section>
        </div>
      )}
    </>
  )
}
