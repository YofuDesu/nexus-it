import { useEffect, useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import { useKnowledgeWrite } from '../hooks/useKnowledgeWrite'
import { useAuth } from '../context/AuthContext'
import {
  articleUrl,
  articlesUrl,
  categoriesUrl,
  libraryPath,
  type Category,
  type Details,
} from '../services/knowledge'
import {
  BackToLibrary,
  LoadState,
  SaveNotice,
  ArticleText,
} from '../components/knowledge/KnowledgeUI'

export default function KnowledgeEditorPage() {
  const { id } = useParams()
  const { user } = useAuth()
  const url = articleUrl(id)
  const article = useApiData<{ data: Details }>(url)
  const categories = useApiData<{ data: Category[] }>(categoriesUrl)
  const a = article.data?.data
  if (id && !url)
    return (
      <>
        <BackToLibrary />
        <p role="alert">Invalid article ID.</p>
      </>
    )
  if (id && !a)
    return (
      <>
        <BackToLibrary />
        <LoadState error={article.error} retry={article.retry} />
      </>
    )
  if (a && (!a.can_edit || a.status !== 'draft' || !a.version))
    return (
      <>
        <BackToLibrary />
        <p role="alert">You can only edit authorized drafts.</p>
      </>
    )
  if (!categories.data)
    return (
      <>
        <BackToLibrary />
        <LoadState error={categories.error} retry={categories.retry} />
      </>
    )
  const active = categories.data.data.filter((c) => c.is_active !== false)
  if (!active.length)
    return (
      <>
        <BackToLibrary />
        <p role="alert">
          An administrator must enable a category before you can save a draft.
        </p>
      </>
    )
  return <Editor key={id + '-' + user?.id} article={a} categories={active} />
}
function Editor({
  article,
  categories,
}: {
  article?: Details
  categories: Category[]
}) {
  const { search } = useLocation()
  const navigate = useNavigate()
  const action = useKnowledgeWrite()
  const [title, setTitle] = useState(article?.title ?? '')
  const [summary, setSummary] = useState(article?.summary ?? '')
  const [body, setBody] = useState(article?.body ?? '')
  const initial = categories.some((c) => c.id === article?.category.id)
    ? String(article?.category.id)
    : ''
  const [category, setCategory] = useState(initial)
  const [preview, setPreview] = useState(false)
  const dirty =
    title !== (article?.title ?? '') ||
    summary !== (article?.summary ?? '') ||
    body !== (article?.body ?? '') ||
    category !== initial
  const back = libraryPath + (article ? '/' + article.id : '') + search
  useEffect(() => {
    if (!dirty) return
    function warn(e: BeforeUnloadEvent) {
      e.preventDefault()
      e.returnValue = true
    }
    function confirmLink(e: MouseEvent) {
      if (
        e.defaultPrevented ||
        e.button !== 0 ||
        e.ctrlKey ||
        e.metaKey ||
        e.shiftKey ||
        e.altKey
      )
        return
      const link =
        e.target instanceof Element ? e.target.closest('a[href]') : null
      if (!link || link.getAttribute('target') === '_blank') return
      if (!window.confirm('Discard unsaved changes?')) {
        e.preventDefault()
        e.stopPropagation()
      }
    }
    window.addEventListener('beforeunload', warn)
    document.addEventListener('click', confirmLink, true)
    return () => {
      window.removeEventListener('beforeunload', warn)
      document.removeEventListener('click', confirmLink, true)
    }
  }, [dirty])
  function save(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (!dirty || !title.trim() || !summary.trim() || !body.trim() || !category)
      return
    const fields = {
      title: title.trim(),
      summary: summary.trim(),
      body: body.trim(),
      category_id: Number(category),
    }
    void action.save<Details>(
      article ? articlesUrl + '/' + article.id : articlesUrl,
      article ? 'PATCH' : 'POST',
      article ? { ...fields, version: article.version } : fields,
      (result) => {
        void navigate(libraryPath + '/' + result.id + search, {
          replace: true,
          state: { saved: true },
        })
      },
    )
  }
  const blocked =
    action.error && [0, 403, 404, 409].includes(action.error.status)
  return (
    <div className="mx-auto max-w-4xl">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-3xl font-bold">
          {article ? 'Edit draft' : 'New article'}
        </h1>
        <button
          type="button"
          aria-pressed={preview}
          className="rounded-xl border border-slate-700 px-4 py-2 text-sm text-blue-300"
          onClick={() => setPreview(!preview)}
        >
          {preview ? 'Continue editing' : 'Preview'}
        </button>
      </div>
      <form onSubmit={save}>
        <fieldset
          disabled={action.saving}
          className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-7"
        >
          {preview ? (
            <ArticleText
              title={title || 'Untitled'}
              summary={summary}
              body={body}
            />
          ) : (
            <div className="grid min-w-0 gap-5 text-sm">
              <label>
                Title
                <input
                  className="ticket-input"
                  required
                  maxLength={180}
                  value={title}
                  aria-invalid={!!action.error?.fields.title}
                  onChange={(e) => setTitle(e.target.value)}
                />
              </label>
              <label>
                Category
                <select
                  className="ticket-input"
                  value={category}
                  required
                  aria-invalid={!!action.error?.fields.category_id}
                  onChange={(e) => setCategory(e.target.value)}
                >
                  <option value="" disabled>
                    {article && !initial
                      ? 'Previous category disabled. Choose another.'
                      : 'Choose a category'}
                  </option>
                  {categories.map((c) => (
                    <option key={c.id} value={c.id}>
                      {c.name}
                    </option>
                  ))}
                </select>
              </label>
              <label>
                Summary
                <textarea
                  className="ticket-input"
                  required
                  rows={3}
                  maxLength={500}
                  value={summary}
                  aria-invalid={!!action.error?.fields.summary}
                  onChange={(e) => setSummary(e.target.value)}
                />
                <span className="mt-1 block text-right text-xs text-slate-400">
                  {summary.length} / 500
                </span>
              </label>
              <label>
                Article body
                <textarea
                  className="ticket-input"
                  required
                  rows={13}
                  maxLength={50000}
                  value={body}
                  placeholder="Describe the issue and list the steps to resolve it."
                  aria-invalid={!!action.error?.fields.body}
                  onChange={(e) => setBody(e.target.value)}
                />
                <span className="mt-1 flex flex-wrap justify-between gap-2 text-xs text-slate-400">
                  <span>Plain text · Line breaks are preserved</span>
                  <span>{body.length} / 50,000</span>
                </span>
              </label>
            </div>
          )}
        </fieldset>
        <SaveNotice action={action} />
        {blocked && (
          <p className="mb-4 text-sm text-slate-300">
            Your text is still here. Copy it before leaving.{' '}
            <Link
              className="text-blue-300 underline"
              to={back}
              target="_blank"
              rel="noopener noreferrer"
            >
              Check the latest version in a new tab
            </Link>
          </p>
        )}
        <div className="mt-5 flex flex-wrap items-center justify-end gap-4 text-sm">
          {dirty && (
            <span className="mr-auto text-slate-400">Unsaved changes</span>
          )}
          <button
            type="button"
            className="p-3"
            disabled={action.saving}
            onClick={() => {
              if (!dirty || window.confirm('Discard unsaved changes?'))
                void navigate(back, { replace: true })
            }}
          >
            Cancel
          </button>
          <button
            className="ticket-primary"
            disabled={
              !!blocked ||
              action.saving ||
              !dirty ||
              !category ||
              !title.trim() ||
              !summary.trim() ||
              !body.trim()
            }
          >
            {action.saving ? 'Saving…' : 'Save draft'}
          </button>
        </div>
      </form>
    </div>
  )
}
