import { useState } from 'react'
import { Link, useLocation, useParams } from 'react-router'
import { useAuth } from '../context/AuthContext'
import { useKnowledgeWrite } from '../hooks/useKnowledgeWrite'
import { useTicketData as useApiData } from '../hooks/useTicketData'
import {
  articleUrl,
  libraryPath,
  type Details,
  type Status,
} from '../services/knowledge'
import {
  ArticleText,
  BackToLibrary,
  LoadState,
  SaveNotice,
  StatusPill,
} from '../components/knowledge/KnowledgeUI'

export default function KnowledgeArticlePage() {
  const { id } = useParams()
  const { user } = useAuth()
  return (
    <Reader key={id + '-' + user?.id + '-' + user?.role} url={articleUrl(id)} />
  )
}
function Reader({ url }: { url: string | null }) {
  const { user } = useAuth()
  const { search, state } = useLocation()
  const { data, error, retry } = useApiData<{ data: Details }>(url)
  const action = useKnowledgeWrite()
  const [notice, setNotice] = useState(state?.saved ? 'Draft saved.' : '')
  const a = data?.data
  const admin = user?.role === 'administrator' && a?.can_manage_status
  function transition(status: Status) {
    if (!url || !admin || !a?.version) return
    const warning =
      status === 'published'
        ? 'Publish for all signed-in users?'
        : status === 'archived'
          ? 'Archive this article? Only administrators will be able to read it.'
          : a.status === 'published'
            ? 'Unpublish now? Readers will lose access until this article is published again.'
            : 'Restore this article as a draft for review?'
    if (!window.confirm(warning)) return
    setNotice('')
    void action.save<Details>(
      url + '/status',
      'PATCH',
      { status, version: a.version },
      () => {
        setNotice(
          status === 'draft'
            ? 'Article returned to draft.'
            : 'Article ' + status + '.',
        )
        retry()
      },
    )
  }
  return (
    <div className="mx-auto max-w-4xl">
      <BackToLibrary />
      {notice && (
        <p role="status" className="mb-4 text-emerald-300">
          {notice}
        </p>
      )}
      {!url ? (
        <p role="alert">Invalid article ID.</p>
      ) : !a ? (
        <LoadState error={error} retry={retry} />
      ) : (
        <>
          <article className="rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-9">
            <div className="mb-5 flex flex-wrap items-center gap-3 text-sm wrap-anywhere">
              <Link
                className="text-blue-300 hover:underline"
                to={libraryPath + '?category_id=' + a.category.id}
              >
                {a.category.name}
              </Link>
              <StatusPill status={a.status} />
              <span className="text-slate-400">
                {a.published_at
                  ? 'Published ' + new Date(a.published_at).toLocaleDateString()
                  : 'Updated ' + new Date(a.updated_at).toLocaleDateString()}
              </span>
            </div>
            <ArticleText title={a.title} summary={a.summary} body={a.body} />
            {admin && (
              <footer className="mt-8 flex flex-wrap gap-4 border-t border-slate-700 pt-5 text-xs text-slate-400 wrap-anywhere">
                <span>Author · {a.author?.name}</span>
                <span>Last edit · {a.last_editor?.name}</span>
                {a.publisher && <span>Published by {a.publisher.name}</span>}
                {a.archived_at && (
                  <span>
                    Archived {new Date(a.archived_at).toLocaleString()}
                  </span>
                )}
              </footer>
            )}
          </article>
          <SaveNotice action={action} />
          {action.error ? (
            <button
              className="ticket-primary"
              onClick={() => {
                setNotice('')
                action.clear()
                retry()
              }}
            >
              Reload article
            </button>
          ) : (
            <fieldset
              disabled={action.saving}
              className="mt-5 flex flex-wrap items-center gap-3 text-sm"
            >
              {a.can_edit && user?.role !== 'requester' && !action.saving && (
                <Link
                  className="rounded-xl border border-slate-600 px-4 py-3 hover:bg-slate-800"
                  to={libraryPath + '/' + a.id + '/edit' + search}
                >
                  Edit draft
                </Link>
              )}
              {admin && (
                <>
                  {a.status === 'draft' ? (
                    <button
                      className="ticket-primary"
                      onClick={() => transition('published')}
                    >
                      Publish
                    </button>
                  ) : (
                    <button
                      className="ticket-primary"
                      onClick={() => transition('draft')}
                    >
                      {a.status === 'archived'
                        ? 'Restore draft'
                        : 'Unpublish to draft'}
                    </button>
                  )}
                  {a.status !== 'archived' && (
                    <button
                      className="rounded-xl border border-rose-500/40 px-4 py-3 text-rose-300"
                      onClick={() => transition('archived')}
                    >
                      Archive
                    </button>
                  )}
                </>
              )}
              {action.saving && <p role="status">Updating…</p>}
            </fieldset>
          )}
        </>
      )}
    </div>
  )
}
