import { useAuth } from '../context/AuthContext'
import { roleLabels } from '../config/navigation'

export default function AccountPage() {
  const { user, loggingOut, signOut } = useAuth()
  if (!user) return null

  return (
    <section className="max-w-2xl">
      <h1 className="text-3xl font-semibold tracking-tight">My account</h1>
      <dl className="my-6 divide-y divide-slate-800 rounded-2xl border border-slate-800 bg-slate-900 px-6">
        {[
          ['Name', user.name],
          ['Email address', '••••••@•••••• (hidden)'],
          ['Role', roleLabels[user.role]],
        ].map(([field, value]) => (
          <div key={field} className="grid gap-1 py-5 sm:grid-cols-[10rem_1fr]">
            <dt className="text-slate-400">{field}</dt>
            <dd className="wrap-anywhere">{value}</dd>
          </div>
        ))}
      </dl>
      <button
        onClick={() => void signOut()}
        disabled={loggingOut}
        className="rounded-xl border border-rose-400/30 px-5 py-3 text-rose-300 hover:bg-rose-500/10 disabled:opacity-60"
      >
        {loggingOut ? 'Signing out…' : 'Sign out'}
      </button>
    </section>
  )
}
