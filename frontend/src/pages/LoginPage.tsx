import AuthInput from '../components/AuthInput'
import { useState } from 'react'
import type { FormEvent } from 'react'
import { AuthApiError } from '../services/authService'
import type { LoginCredentials } from '../services/authService'

interface LoginPageProps {
  onLogin: (credentials: LoginCredentials) => Promise<void>
  onRegister: () => void
  registeredEmail: string
}

export default function LoginPage({
  onLogin,
  onRegister,
  registeredEmail,
}: LoginPageProps) {
  const [email, setEmail] = useState(registeredEmail)
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    setError('')
    setLoading(true)

    try {
        await onLogin({
        email,
        password,
        })
    } catch (error) {
        setError(
        error instanceof AuthApiError
            ? error.message
            : 'Unable to connect to Nexus IT. Please try again.',
        )
    } finally {
        setLoading(false)
    }
    }

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-white">
      <div className="w-full max-w-md">
        {/* Application branding */}
        <div className="mb-8 text-center">
          <h1 className="text-4xl font-bold">
            Nexus <span className="text-blue-500">IT</span>
          </h1>

          <p className="mt-2 text-sm text-slate-400">
            IT Service Desk & Asset Management
          </p>
        </div>

        {/* Login card */}
        <section className="rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-xl">
          <h2 className="text-2xl font-semibold">
            Welcome back
          </h2>

          <p className="mt-2 text-sm text-slate-400">
            Sign in to your IT service desk.
          </p>

          {registeredEmail && (
            <p
              role="status"
              className="mt-4 rounded-lg bg-emerald-500/10 p-3 text-sm text-emerald-400"
            >
              Request submitted. You can sign in once an administrator approves your account.
            </p>
          )}

          {/* Login form */}
          <form onSubmit={handleSubmit} className="mt-8 space-y-5">
            {error && (
              <div
                role="alert"
                className="rounded-lg bg-red-500/10 p-3 text-sm text-red-400"
              >
                {error}
              </div>
            )}

            <div>
              <label htmlFor="email" className="mb-2 block text-sm">
                Email address
              </label>

              <AuthInput
                id="email"
                name="email"
                type="email"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                autoComplete="email"
                placeholder="name@example.com"
                required
                disabled={loading}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
              />
            </div>

            <div>
              <label htmlFor="password" className="mb-2 block text-sm">
                Password
              </label>

              <AuthInput
                id="password"
                name="password"
                type="password"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                autoComplete="current-password"
                required
                disabled={loading}
                className="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
              />
            </div>

            <button
              type="submit"
              disabled={loading}
              className="w-full rounded-lg bg-blue-600 p-3 font-medium transition-colors hover:bg-blue-500 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {loading ? 'Signing in...' : 'Sign in'}
            </button>
          </form>

          {/* Registration navigation */}
          <p className="mt-6 text-center text-sm text-slate-400">
            Don't have an account?{' '}

            <button
              type="button"
              onClick={onRegister}
              disabled={loading}
              className="font-medium text-blue-400 hover:underline"
            >
              Create account
            </button>
          </p>
        </section>
      </div>
    </main>
  )
}