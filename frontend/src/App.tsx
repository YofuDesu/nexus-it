import { useEffect, useState } from 'react'
import LoginPage from './pages/LoginPage'
import RegisterPage from './pages/RegisterPage'
import {
  AuthApiError,
  getCurrentUser,
  logout,
} from './services/authService'
import type { Role, User } from './services/authService'

const roleLabels: Record<Role, string> = {
  administrator: 'Administrator',
  technician: 'IT Technician',
  requester: 'Requester',
}

function App() {
  // Authentication state
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [loggingOut, setLoggingOut] = useState(false)

  // Registration state
  const [showRegistration, setShowRegistration] = useState(false)
  const [registeredEmail, setRegisteredEmail] = useState('')

  // Restore the authentication session
  useEffect(() => {
    let active = true

    async function restoreSession() {
      try {
        const currentUser = await getCurrentUser()

        if (active) {
          setUser(currentUser)
        }
      } catch {
        if (active) {
          setError('Unable to check your session.')
        }
      } finally {
        if (active) {
          setLoading(false)
        }
      }
    }

    void restoreSession()

    return () => {
      active = false
    }
  }, [])

  // Authentication handlers
  function handleLogin(authenticatedUser: User) {
    setUser(authenticatedUser)
    setRegisteredEmail('')
  }

  async function handleLogout() {
    setLoggingOut(true)
    setError('')

    try {
      await logout()
      setUser(null)
    } catch (error) {
      if (error instanceof AuthApiError && error.status === 401) {
        setUser(null)
      } else {
        setError('Logout failed. Please try again.')
      }
    } finally {
      setLoggingOut(false)
    }
  }

  // Registration handlers
  function handleOpenRegistration() {
    setRegisteredEmail('')
    setShowRegistration(true)
  }

  function handleRegistrationSuccess(email: string) {
    setRegisteredEmail(email)
    setShowRegistration(false)
  }

  // Loading screen
  if (loading) {
    return (
      <main className="flex min-h-screen items-center justify-center bg-slate-950 text-slate-400">
        Checking session...
      </main>
    )
  }

  // Session error screen
  if (!user && error) {
    return (
      <main className="flex min-h-screen flex-col items-center justify-center gap-4 bg-slate-950 p-6 text-white">
        <p role="alert">{error}</p>

        <button
          type="button"
          onClick={() => window.location.reload()}
          className="rounded-lg bg-blue-600 px-4 py-2 hover:bg-blue-500"
        >
          Try again
        </button>
      </main>
    )
  }

  // Guest screens
  if (!user) {
    if (showRegistration) {
      return (
        <RegisterPage
          onBack={() => setShowRegistration(false)}
          onRegistered={handleRegistrationSuccess}
        />
      )
    }

    return (
      <LoginPage
        registeredEmail={registeredEmail}
        onLogin={handleLogin}
        onRegister={handleOpenRegistration}
      />
    )
  }

  // Authenticated account screen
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
          onClick={handleLogout}
          disabled={loggingOut}
          className="mt-8 w-full rounded-lg bg-red-600 p-3 font-medium hover:bg-red-500 disabled:opacity-50"
        >
          {loggingOut ? 'Signing out...' : 'Sign out'}
        </button>
      </section>
    </main>
  )
}

export default App