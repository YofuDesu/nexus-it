import type { ReactNode } from 'react'

export default function Panel({
  title,
  action,
  children,
}: {
  title: string
  action?: ReactNode
  children: ReactNode
}) {
  return (
    <section
      aria-label={title}
      className="min-w-0 rounded-2xl border border-slate-800 bg-slate-900/80 p-4 sm:p-6"
    >
      <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-semibold tracking-tight">{title}</h2>
        {action}
      </div>
      {children}
    </section>
  )
}

export function Feedback({
  error,
  retry,
}: {
  error?: string
  retry: () => void
}) {
  return error ? (
    <div
      role="alert"
      className="rounded-xl border border-rose-400/20 bg-rose-400/5 p-4 text-sm text-rose-300"
    >
      {error}{' '}
      <button onClick={retry} className="ml-2 underline">
        Retry
      </button>
    </div>
  ) : (
    <div
      role="status"
      className="grid min-h-32 place-items-center rounded-xl bg-slate-800/40 text-sm text-slate-400"
    >
      Loading data…
    </div>
  )
}
