import AuthInput from '../components/AuthInput'
import { useState } from 'react'
import type { FormEvent } from 'react'
import { AuthApiError, register } from '../services/authService'
import type { RegisterCredentials } from '../services/authService'

interface RegisterPageProps {
  onBack: () => void
  onRegistered: (email: string) => void
}

const fields: {
  name: keyof RegisterCredentials
  label: string
  type: string
  autoComplete: string
  minLength?: number
  maxLength?: number
}[] = [
  {
    name: 'name',
    label: 'Full name',
    type: 'text',
    autoComplete: 'name',
    maxLength: 255,
  },
  {
    name: 'email',
    label: 'Email address',
    type: 'email',
    autoComplete: 'email',
    maxLength: 255,
  },
  {
    name: 'password',
    label: 'Password',
    type: 'password',
    autoComplete: 'new-password',
    minLength: 15,
  },
  {
    name: 'password_confirmation',
    label: 'Confirm password',
    type: 'password',
    autoComplete: 'new-password',
    minLength: 15,
  },
]

export default function RegisterPage({
  onBack,
  onRegistered,
}: RegisterPageProps) {
  const [formData, setFormData] = useState<RegisterCredentials>({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
  })

  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [message, setMessage] = useState('')
  const [loading, setLoading] = useState(false)

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()

    setErrors({})
    setMessage('')

    if (formData.password !== formData.password_confirmation) {
      setErrors({
        password_confirmation: ['Passwords do not match.'],
      })

      return
    }

    setLoading(true)

    try {
      const response = await register(formData)

      onRegistered(response.user.email)
    } catch (error) {
      if (error instanceof AuthApiError) {
        setErrors(error.errors)

        setMessage(
          Object.keys(error.errors).length > 0
            ? 'Please correct the highlighted fields.'
            : error.message,
        )
      } else {
        setMessage('Unable to connect. Please try again.')
      }
    } finally {
      setLoading(false)
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-950 p-6 text-white">
      <div className="w-full max-w-md">
        <div className="mb-8 text-center">
          <h1 className="text-4xl font-bold">
            Nexus <span className="text-blue-500">IT</span>
          </h1>

          <p className="mt-2 text-sm text-slate-400">
            IT Service Desk & Asset Management
          </p>
        </div>

        <section className="rounded-2xl border border-slate-800 bg-slate-900 p-8 shadow-xl">
          <h2 className="text-2xl font-semibold">
            Create an account
          </h2>

          <p className="mt-2 text-sm text-slate-400">
            An administrator reviews every request before you can sign in.
          </p>

          <form onSubmit={handleSubmit} className="mt-6 space-y-4">
            {message && (
              <p
                role="alert"
                className="rounded-lg bg-red-500/10 p-3 text-sm text-red-400"
              >
                {message}
              </p>
            )}

            {fields.map((field) => (
              <div key={field.name}>
                <label
                  htmlFor={field.name}
                  className="mb-2 block text-sm"
                >
                  {field.label}
                </label>

                <AuthInput
                  id={field.name}
                  name={field.name}
                  type={field.type}
                  value={formData[field.name]}
                  autoComplete={field.autoComplete}
                  minLength={field.minLength}
                  maxLength={field.maxLength}
                  required
                  disabled={loading}
                  aria-invalid={Boolean(errors[field.name]?.length)}
                  aria-describedby={
                    errors[field.name]?.length
                      ? `${field.name}-error`
                      : undefined
                  }
                  onChange={(event) =>
                    setFormData((current) => ({
                      ...current,
                      [field.name]: event.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-slate-700 bg-slate-950 p-3 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 aria-invalid:border-red-500"
                />

                {field.name === 'password' && (
                  <p className="mt-1 text-xs text-slate-400">
                    Use at least 15 characters.
                  </p>
                )}

                {errors[field.name]?.length > 0 && (
                  <p
                    id={`${field.name}-error`}
                    role="alert"
                    className="mt-1 text-xs text-red-400"
                  >
                    {errors[field.name][0]}
                  </p>
                )}
              </div>
            ))}

            <button
              type="submit"
              disabled={loading}
              className="w-full rounded-lg bg-blue-600 p-3 font-medium transition-colors hover:bg-blue-500 disabled:opacity-50"
            >
              {loading ? 'Submitting...' : 'Request access'}
            </button>
          </form>

          <p className="mt-6 text-center text-sm text-slate-400">
            Already have an account?{' '}

            <button
              type="button"
              onClick={onBack}
              disabled={loading}
              className="font-medium text-blue-400 hover:underline"
            >
              Sign in
            </button>
          </p>
        </section>
      </div>
    </main>
  )
}