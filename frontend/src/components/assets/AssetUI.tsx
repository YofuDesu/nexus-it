import type { ReactNode } from 'react'
import { statusColors, type Status } from '../../services/assets'
export function Badge({ status }: { status: Status }) {
  return (
    <span
      className={
        'inline-flex items-center gap-2 rounded-full bg-slate-950/70 px-3 py-1 text-xs font-medium capitalize ' +
        statusColors[status]
      }
    >
      <span className="size-1.5 rounded-full bg-current" />
      {status}
    </span>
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
      className="my-4 rounded-xl bg-rose-500/10 p-4 text-rose-200"
    >
      {error}{' '}
      <button type="button" className="underline" onClick={retry}>
        Retry
      </button>
    </div>
  ) : (
    <p role="status" className="py-5 text-slate-400">
      Loading equipment…
    </p>
  )
}
export function Panel({
  title,
  children,
}: {
  title: string
  children: ReactNode
}) {
  return (
    <section className="mt-5 rounded-2xl border border-slate-800 bg-slate-900 p-5 sm:p-6">
      <h2 className="mb-5 text-lg font-semibold">{title}</h2>
      <div className="grid gap-5 text-sm sm:grid-cols-2">{children}</div>
    </section>
  )
}
