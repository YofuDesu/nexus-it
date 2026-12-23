import { createContext, useContext } from 'react'
import type { LoginCredentials, User } from '../services/authService'

interface AuthContextValue {
  user: User | null
  loading: boolean
  error: string
  loggingOut: boolean
  signIn: (credentials: LoginCredentials) => Promise<void>
  signOut: () => Promise<void>
}

export const AuthContext = createContext<AuthContextValue | null>(null)

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext)

  if (!context) {
    throw new Error('useAuth must be used within AuthProvider.')
  }

  return context
}