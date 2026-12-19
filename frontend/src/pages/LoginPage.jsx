import { useState } from 'react'
import { AlertCircle, Bot, Eye, EyeOff, Loader2 } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { useAuth } from '@/context/AuthContext'

export default function LoginPage() {
  const navigate = useNavigate()
  const { login } = useAuth()

  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [fieldErrors, setFieldErrors] = useState({})
  const [errorMessage, setErrorMessage] = useState('')

  const handleSubmit = async (event) => {
    event.preventDefault()
    setFieldErrors({})
    setErrorMessage('')
    setSubmitting(true)

    try {
      await login({ email: email.trim(), password })
      navigate('/copilot', { replace: true })
    } catch (error) {
      const status = error.response?.status
      const data = error.response?.data

      if (status === 422 && data?.errors) {
        setFieldErrors(data.errors)
        if (data.errors.email?.[0]) {
          setErrorMessage(data.errors.email[0])
        }
      } else if (status === 429) {
        setErrorMessage(
          data?.message || 'Too many login attempts. Please wait and try again.',
        )
      } else {
        setErrorMessage(
          data?.message || 'Unable to sign in. Please check your connection.',
        )
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <main className="min-h-screen flex items-center justify-center bg-neutral-50 px-4 py-12">
      <div className="w-full max-w-md space-y-4">
        <Card>
          <CardHeader className="space-y-2">
            <div className="flex items-center gap-2.5">
              <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-neutral-900 text-white">
                <Bot className="h-5 w-5" />
              </div>
              <CardTitle>Campaign Copilot</CardTitle>
            </div>
            <CardDescription>
              Sign in with your brand administrator account to manage
              participants, drafts, and campaign approvals.
            </CardDescription>
          </CardHeader>

          <CardContent>
            <form onSubmit={handleSubmit} className="space-y-4" noValidate>
              {errorMessage && (
                <div
                  role="alert"
                  className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-700"
                >
                  <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                  <span>{errorMessage}</span>
                </div>
              )}

              <div className="space-y-1.5">
                <label
                  htmlFor="email"
                  className="block text-sm font-medium text-neutral-800"
                >
                  Email address
                </label>
                <input
                  id="email"
                  name="email"
                  type="email"
                  autoComplete="email"
                  required
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  disabled={submitting}
                  placeholder="admin@technova.example"
                  aria-invalid={Boolean(fieldErrors.email)}
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none focus:ring-2 focus:ring-neutral-900/10 disabled:bg-neutral-100"
                />
                {fieldErrors.email?.[0] && (
                  <p className="text-xs text-red-600">{fieldErrors.email[0]}</p>
                )}
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="password"
                  className="block text-sm font-medium text-neutral-800"
                >
                  Password
                </label>
                <div className="relative">
                  <input
                    id="password"
                    name="password"
                    type={showPassword ? 'text' : 'password'}
                    autoComplete="current-password"
                    required
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    disabled={submitting}
                    aria-invalid={Boolean(fieldErrors.password)}
                    className="w-full rounded-lg border border-neutral-300 bg-white py-2 pl-3 pr-10 text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none focus:ring-2 focus:ring-neutral-900/10 disabled:bg-neutral-100"
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((prev) => !prev)}
                    aria-label={showPassword ? 'Hide password' : 'Show password'}
                    className="absolute inset-y-0 right-0 flex items-center px-3 text-neutral-500 hover:text-neutral-800 cursor-pointer"
                  >
                    {showPassword ? (
                      <EyeOff className="h-4 w-4" />
                    ) : (
                      <Eye className="h-4 w-4" />
                    )}
                  </button>
                </div>
                {fieldErrors.password?.[0] && (
                  <p className="text-xs text-red-600">
                    {fieldErrors.password[0]}
                  </p>
                )}
              </div>

              <button
                type="submit"
                disabled={submitting}
                className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-neutral-800 focus:outline-none focus:ring-2 focus:ring-neutral-900 focus:ring-offset-2 disabled:opacity-60 cursor-pointer"
              >
                {submitting && <Loader2 className="h-4 w-4 animate-spin" />}
                {submitting ? 'Signing in...' : 'Sign in'}
              </button>
            </form>

            {import.meta.env.DEV && (
              <div className="mt-5 rounded-lg border border-neutral-200 bg-neutral-50 p-3 text-xs text-neutral-600">
                <p className="font-medium text-neutral-800">
                  Development demo accounts
                </p>
                <ul className="mt-1.5 space-y-1">
                  <li>
                    TechNova:{' '}
                    <button
                      type="button"
                      onClick={() => setEmail('admin@technova.example')}
                      className="font-mono text-neutral-900 underline decoration-neutral-300 hover:decoration-neutral-900 cursor-pointer"
                    >
                      admin@technova.example
                    </button>
                  </li>
                  <li>
                    GrowthSphere:{' '}
                    <button
                      type="button"
                      onClick={() => setEmail('admin@growthsphere.example')}
                      className="font-mono text-neutral-900 underline decoration-neutral-300 hover:decoration-neutral-900 cursor-pointer"
                    >
                      admin@growthsphere.example
                    </button>
                  </li>
                </ul>
                <p className="mt-2 text-[11px] text-neutral-500">
                  Demo password is configured via{' '}
                  <span className="font-mono">DEMO_ADMIN_PASSWORD</span> in{' '}
                  <span className="font-mono">backend/.env</span> and documented
                  in <span className="font-mono">README.md</span>.
                </p>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </main>
  )
}
