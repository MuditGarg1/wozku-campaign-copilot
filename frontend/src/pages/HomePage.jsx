import { useCallback, useEffect, useState } from 'react'
import { AlertCircle, Bot, CheckCircle2, Loader2, RefreshCw } from 'lucide-react'
import apiClient from '@/api/client'
import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

export default function HomePage() {
  const [status, setStatus] = useState('loading') // 'loading' | 'connected' | 'disconnected'
  const [healthData, setHealthData] = useState(null)
  const [errorMessage, setErrorMessage] = useState('')

  const fetchHealth = useCallback(async () => {
    try {
      const response = await apiClient.get('/health')
      if (response.status === 200 && response.data?.status === 'ok') {
        setHealthData(response.data)
        setErrorMessage('')
        setStatus('connected')
      } else {
        setHealthData(null)
        setStatus('disconnected')
        setErrorMessage('Unexpected health check response from backend.')
      }
    } catch (error) {
      setHealthData(null)
      setStatus('disconnected')
      setErrorMessage(
        error.response?.data?.message ||
          'Unable to reach the backend API at /api/health.',
      )
    }
  }, [])

  useEffect(() => {
    let cancelled = false

    apiClient
      .get('/health')
      .then((response) => {
        if (cancelled) return
        if (response.status === 200 && response.data?.status === 'ok') {
          setHealthData(response.data)
          setErrorMessage('')
          setStatus('connected')
        } else {
          setHealthData(null)
          setStatus('disconnected')
          setErrorMessage('Unexpected health check response from backend.')
        }
      })
      .catch((error) => {
        if (cancelled) return
        setHealthData(null)
        setStatus('disconnected')
        setErrorMessage(
          error.response?.data?.message ||
            'Unable to reach the backend API at /api/health.',
        )
      })

    return () => {
      cancelled = true
    }
  }, [])

  const handleRetry = () => {
    setStatus('loading')
    setErrorMessage('')
    fetchHealth()
  }

  return (
    <main className="min-h-screen flex items-center justify-center bg-neutral-50 px-4 py-12">
      <Card className="w-full max-w-lg">
        <CardHeader className="space-y-3">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2.5">
              <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-neutral-900 text-white">
                <Bot className="h-5 w-5" />
              </div>
              <CardTitle>Campaign Copilot</CardTitle>
            </div>

            {status === 'loading' && (
              <Badge variant="neutral">
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                Checking
              </Badge>
            )}
            {status === 'connected' && (
              <Badge variant="success">
                <CheckCircle2 className="h-3.5 w-3.5" />
                Connected
              </Badge>
            )}
            {status === 'disconnected' && (
              <Badge variant="destructive">
                <AlertCircle className="h-3.5 w-3.5" />
                Disconnected
              </Badge>
            )}
          </div>

          <CardDescription>
            Multi-tenant AI-powered campaign management assistant for drafting,
            reviewing, and simulating participant communications with human
            approval controls.
          </CardDescription>
        </CardHeader>

        <CardContent className="space-y-4">
          <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-4 text-sm">
            <div className="flex items-center justify-between">
              <span className="font-medium text-neutral-700">
                Backend API Status
              </span>
              <button
                type="button"
                onClick={handleRetry}
                disabled={status === 'loading'}
                className="inline-flex items-center gap-1.5 rounded-md border border-neutral-200 bg-white px-2.5 py-1 text-xs font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-50 cursor-pointer"
              >
                <RefreshCw
                  className={`h-3 w-3 ${status === 'loading' ? 'animate-spin' : ''}`}
                />
                Retry
              </button>
            </div>

            <div className="mt-2 text-xs text-neutral-600">
              {status === 'loading' && (
                <span>Querying GET /api/health...</span>
              )}
              {status === 'connected' && (
                <span>
                  Connected to{' '}
                  <span className="font-medium text-neutral-900">
                    {healthData?.application || 'Campaign Copilot'}
                  </span>{' '}
                  (status: {healthData?.status}).
                </span>
              )}
              {status === 'disconnected' && (
                <span className="text-red-700">{errorMessage}</span>
              )}
            </div>
          </div>
        </CardContent>
      </Card>
    </main>
  )
}
