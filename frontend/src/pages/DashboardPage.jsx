import { useState } from 'react'
import { Bot, Building2, Loader2, LogOut, Mail, User, Users } from 'lucide-react'
import { Link } from 'react-router-dom'
import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { useAuth } from '@/context/AuthContext'

export default function DashboardPage() {
  const { user, logout } = useAuth()
  const [loggingOut, setLoggingOut] = useState(false)

  const handleLogout = async () => {
    setLoggingOut(true)
    try {
      await logout()
    } finally {
      setLoggingOut(false)
    }
  }

  return (
    <main className="min-h-screen flex items-center justify-center bg-neutral-50 px-4 py-12">
      <Card className="w-full max-w-lg">
        <CardHeader className="space-y-3">
          <div className="flex items-center justify-between gap-4">
            <div className="flex items-center gap-2.5">
              <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-neutral-900 text-white">
                <Bot className="h-5 w-5" />
              </div>
              <CardTitle>Campaign Copilot</CardTitle>
            </div>

            <Badge variant="success">Authenticated</Badge>
          </div>

          <CardDescription>
            Signed-in administrator workspace. Full campaign dashboard and
            AI copilot interface will be added in upcoming phases.
          </CardDescription>
        </CardHeader>

        <CardContent className="space-y-5">
          <div className="divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-neutral-50 text-sm">
            <div className="flex items-center justify-between px-4 py-3">
              <span className="flex items-center gap-2 text-neutral-600">
                <Building2 className="h-4 w-4" />
                Active Brand
              </span>
              <span className="font-medium text-neutral-900">
                {user?.brand?.name}
              </span>
            </div>

            <div className="flex items-center justify-between px-4 py-3">
              <span className="flex items-center gap-2 text-neutral-600">
                <User className="h-4 w-4" />
                Administrator
              </span>
              <span className="font-medium text-neutral-900">{user?.name}</span>
            </div>

            <div className="flex items-center justify-between px-4 py-3">
              <span className="flex items-center gap-2 text-neutral-600">
                <Mail className="h-4 w-4" />
                Email
              </span>
              <span className="font-mono text-xs text-neutral-800">
                {user?.email}
              </span>
            </div>
          </div>

          <div className="flex items-center justify-between gap-3">
            <Link
              to="/participants"
              className="inline-flex items-center gap-2 rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-800"
            >
              <Users className="h-4 w-4" />
              Participant Search
            </Link>

            <button
              type="button"
              onClick={handleLogout}
              disabled={loggingOut}
              className="inline-flex items-center gap-2 rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-medium text-neutral-800 hover:bg-neutral-100 disabled:opacity-50 cursor-pointer"
            >
              {loggingOut ? (
                <Loader2 className="h-4 w-4 animate-spin" />
              ) : (
                <LogOut className="h-4 w-4" />
              )}
              {loggingOut ? 'Signing out...' : 'Sign out'}
            </button>
          </div>
        </CardContent>
      </Card>
    </main>
  )
}
