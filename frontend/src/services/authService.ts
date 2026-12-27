export type Role = 'administrator' | 'technician' | 'requester'

export interface User {
  id: number
  name: string
  email: string
  role: Role
}

export interface LoginCredentials {
  email: string
  password: string
}

export interface RegisterCredentials extends LoginCredentials {
  name: string
  password_confirmation: string
}

interface MessageResponse {
  message: string
}

interface AuthResponse extends MessageResponse {
  user: User
}

interface UserResponse {
  user: User
}

interface ErrorResponse {
  message?: string
  errors?: Record<string, string[]>
}

export class AuthApiError extends Error {
  readonly status: number
  readonly errors: Record<string, string[]>

  constructor(
    message: string,
    status: number,
    errors: Record<string, string[]> = {},
  ) {
    super(message)

    this.name = 'AuthApiError'
    this.status = status
    this.errors = errors
  }
}

export async function initializeCsrf(): Promise<string> {
  const response = await fetch('/sanctum/csrf-cookie', {
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
    },
  })

  if (!response.ok) {
    throw new AuthApiError(
      'Unable to initialize authentication.',
      response.status,
    )
  }

  const cookie = document.cookie
    .split('; ')
    .find((item) => item.startsWith('XSRF-TOKEN='))

  if (!cookie) {
    throw new Error('CSRF cookie was not received.')
  }

  return decodeURIComponent(
    cookie.slice('XSRF-TOKEN='.length),
  )
}

async function request<T>(
  path: string,
  options: RequestInit = {},
): Promise<T> {
  const headers = new Headers(options.headers)

  headers.set('Accept', 'application/json')

  const response = await fetch(path, {
    ...options,
    cache: 'no-store',
    credentials: 'same-origin',
    headers,
  })

  if (!response.ok) {
    if (response.status >= 500) {
      throw new AuthApiError('Service unavailable. Please try again.', response.status)
    }

    const error = (await response
      .json()
      .catch(() => null)) as ErrorResponse | null

    throw new AuthApiError(
      error?.message ?? 'The request failed.',
      response.status,
      error?.errors ?? {},
    )
  }

  return (await response.json()) as T
}

async function post<T>(
  path: string,
  body?: object,
): Promise<T> {
  const token = await initializeCsrf()

  return request<T>(path, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-XSRF-TOKEN': token,
    },
    ...(body ? { body: JSON.stringify(body) } : {}),
  })
}

export function register(
  credentials: RegisterCredentials,
): Promise<AuthResponse> {
  return post<AuthResponse>(
    '/api/auth/register',
    credentials,
  )
}

export function login(
  credentials: LoginCredentials,
): Promise<AuthResponse> {
  return post<AuthResponse>(
    '/api/auth/login',
    credentials,
  )
}

export async function getCurrentUser(): Promise<User | null> {
  try {
    const response = await request<UserResponse>(
      '/api/auth/me',
    )

    return response.user
  } catch (error) {
    if (error instanceof AuthApiError && error.status === 401) {
      return null
    }

    throw error
  }
}

export function logout(): Promise<MessageResponse> {
  return post<MessageResponse>('/api/auth/logout')
}

export function decideRegistration(id: number, decision: 'approved' | 'rejected') {
  return post<MessageResponse>('/api/account-approvals/' + id, { decision })
}
