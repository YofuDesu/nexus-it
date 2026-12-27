import { useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { useSessionGuard } from '../hooks/useSessionGuard'
import { AuthContext } from './AuthContext'
import {
  AuthApiError,
  getCurrentUser,
  login,
  logout,
} from '../services/authService'
import type {
  LoginCredentials,
  User,
} from '../services/authService'

interface AuthProviderProps {
  children: ReactNode
}

export default function AuthProvider({
  children,
}: AuthProviderProps) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [loggingOut, setLoggingOut] = useState(false)

  const announceChange = useSessionGuard(user)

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

  async function signIn(credentials: LoginCredentials) {
    const response = await login(credentials)

    announceChange()
    setUser(response.user)
    setError('')
  }

  async function signOut() {
    setLoggingOut(true)
    setError('')

    try {
      await logout()
      announceChange()
      setUser(null)
    } catch (error) {
      if (error instanceof AuthApiError && error.status === 401) {
        announceChange()
        setUser(null)
      } else {
        setError('Logout failed. Please try again.')
      }
    } finally {
      setLoggingOut(false)
    }
  }

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        error,
        loggingOut,
        signIn,
        signOut,
      }}
    >
      {children}
    </AuthContext.Provider>
  )
}