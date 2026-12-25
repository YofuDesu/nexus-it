import { Link, useLocation } from 'react-router'
import type { useKnowledgeWrite } from '../../hooks/useKnowledgeWrite'
import { libraryPath, type Status } from '../../services/knowledge'

const colors = {
  published: 'bg-emerald-400/10 text-emerald-300',
  draft: 'bg-amber-400/10 text-amber-300',
  archived: 'bg-slate-700 text-slate-200',
}
export function StatusPill({ status }: { status: Status }) {
  return (
    <span
      className={
        'inline-block rounded-full px-3 py-1 text-xs font-medium capitalize ' +
        colors[status]
      }
    >
      {status}
    </span>
  )
}
export function BackToLibrary() {
  const { search } = useLocation()
  return (
    <Link
      className="inline-block mb-6 text-sm text-blue-300 hover:underline"
      to={libraryPath + search}
    >
      ← Knowledge base
    </Link>
  )
}
export function LoadState({
  error,
  retry,
}: {
  error?: string
  retry: () => void
}) {
  return error ? (
    <div
      role="alert"
      className="rounded-xl bg-rose-500/10 p-4 text-sm text-rose-200"
    >
      {error}{' '}
      <button type="button" className="underline" onClick={retry}>
        Retry
      </button>
    </div>
  ) : (
    <p role="status" className="py-4 text-sm text-slate-400">
      Loading…
    </p>
  )
}
export function SaveNotice({
  action: { alert, error },
}: {
  action: ReturnType<typeof useKnowledgeWrite>
}) {
  return (
    <div tabIndex={-1} ref={alert} className="scroll-mt-24">
      {error && (
        <p
          role="alert"
          className="my-4 rounded-xl bg-rose-500/10 p-4 text-sm text-rose-200 wrap-anywhere"
        >
          {error.message}
        </p>
      )}
    </div>
  )
}
export function ArticleText({
  title,
  summary,
  body,
}: {
  title: string
  summary: string
  body: string
}) {
  return (
    <div className="max-w-[72ch] wrap-anywhere">
      <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">{title}</h1>
      <p className="mt-4 text-lg leading-relaxed text-slate-300">{summary}</p>
      <div className="mt-6 border-t border-slate-700 pt-6 leading-8 whitespace-pre-wrap text-slate-100">
        {body}
      </div>
    </div>
  )
}
