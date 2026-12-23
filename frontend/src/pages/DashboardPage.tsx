import { useAuth } from '../context/AuthContext'
import type { Role } from '../services/authService'

const roleLabels: Record<Role, string> = {
  administrator: 'Administrator',
  technician: 'IT Technician',
  requester: 'Requester',
}

export default function DashboardPage() {
  const { user, error, loggingOut, signOut } = useAuth()

  if (!user) {
    return null
  }

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-white">
      <section className="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-8">
        <h1 className="text-3xl font-bold">
          Welcome, {user.name}
        </h1>

        <p className="mt-3 text-slate-400">
          {user.email}
        </p>

        <p className="mt-2 font-medium text-blue-400">
          {roleLabels[user.role]}
        </p>

        {error && (
          <p role="alert" className="mt-4 text-sm text-red-400">
            {error}
          </p>
        )}

        <button
          type="button"
          onClick={signOut}
          disabled={loggingOut}
          className="mt-8 w-full rounded-lg bg-red-600 p-3 font-medium hover:bg-red-500 disabled:opacity-50"
        >
          {loggingOut ? 'Signing out...' : 'Sign out'}
        </button>
      </section>
    </main>
  )
}