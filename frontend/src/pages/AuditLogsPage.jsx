import { useCallback, useEffect, useState } from 'react'
import {
  Activity,
  AlertCircle,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  ChevronUp,
  FilterX,
  Loader2,
  XCircle,
} from 'lucide-react'
import { fetchAuditLogs } from '@/api/auditLogs'
import AppShell from '@/components/layout/AppShell'
import { Badge } from '@/components/ui/badge'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { useAuth } from '@/context/AuthContext'

const INITIAL_FILTERS = {
  tool_name: '',
  status: '',
  action_source: '',
  date_from: '',
  date_to: '',
}

export default function AuditLogsPage() {
  const { user } = useAuth()
  const [filters, setFilters] = useState(INITIAL_FILTERS)
  const [appliedFilters, setAppliedFilters] = useState(INITIAL_FILTERS)
  const [page, setPage] = useState(1)
  const [logs, setLogs] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [expandedId, setExpandedId] = useState(null)
  const [loading, setLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  const loadLogs = useCallback(async (queryFilters, targetPage) => {
    setLoading(true)
    setErrorMessage('')
    try {
      const res = await fetchAuditLogs({
        ...queryFilters,
        page: targetPage,
        per_page: 15,
      })
      setLogs(res.data || [])
      setMeta(res.meta || { current_page: 1, last_page: 1, total: 0 })
    } catch (error) {
      setLogs([])
      setErrorMessage(
        error.response?.data?.message || 'Unable to load activity logs.',
      )
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!user?.brand_id) return
    loadLogs(appliedFilters, page)
  }, [user?.brand_id, appliedFilters, page, loadLogs])

  const renderStatus = (status) => {
    if (status === 'success') {
      return (
        <Badge variant="success">
          <CheckCircle2 className="h-3 w-3" />
          success
        </Badge>
      )
    }
    if (status === 'rejected') {
      return (
        <Badge variant="neutral">
          <AlertCircle className="h-3 w-3 text-amber-600" />
          rejected
        </Badge>
      )
    }
    return (
      <Badge variant="destructive">
        <XCircle className="h-3 w-3" />
        failed
      </Badge>
    )
  }

  return (
    <AppShell>
      <main className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle className="flex items-center gap-2 text-lg">
                  <Activity className="h-5 w-5 text-neutral-700" />
                  Activity &amp; Audit Logs
                </CardTitle>
                <CardDescription>
                  Read-only record of AI tool executions, administrator actions,
                  and background delivery events for {user?.brand?.name}.
                </CardDescription>
              </div>
              <Badge variant="neutral">{meta.total} entries</Badge>
            </div>
          </CardHeader>

          <CardContent className="space-y-5">
            <form
              onSubmit={(e) => {
                e.preventDefault()
                setPage(1)
                setAppliedFilters({ ...filters })
              }}
              className="grid grid-cols-1 gap-3 rounded-lg border border-neutral-200 bg-neutral-50 p-4 sm:grid-cols-2 lg:grid-cols-5"
            >
              <input
                type="text"
                value={filters.tool_name}
                onChange={(e) =>
                  setFilters((p) => ({ ...p, tool_name: e.target.value }))
                }
                placeholder="Tool or action name"
                className="rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm"
              />
              <select
                value={filters.status}
                onChange={(e) =>
                  setFilters((p) => ({ ...p, status: e.target.value }))
                }
                className="rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm"
              >
                <option value="">All statuses</option>
                <option value="success">Success</option>
                <option value="rejected">Rejected</option>
                <option value="failed">Failed</option>
              </select>
              <select
                value={filters.action_source}
                onChange={(e) =>
                  setFilters((p) => ({ ...p, action_source: e.target.value }))
                }
                className="rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm"
              >
                <option value="">All sources</option>
                <option value="ai_tool">AI Tool</option>
                <option value="administrator_action">Admin Action</option>
                <option value="background_queue">Background Queue</option>
              </select>
              <input
                type="date"
                value={filters.date_from}
                onChange={(e) =>
                  setFilters((p) => ({ ...p, date_from: e.target.value }))
                }
                className="rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm"
              />
              <div className="flex items-center gap-2">
                <button
                  type="submit"
                  className="flex-1 rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800 cursor-pointer"
                >
                  Apply
                </button>
                <button
                  type="button"
                  onClick={() => {
                    setFilters(INITIAL_FILTERS)
                    setAppliedFilters(INITIAL_FILTERS)
                    setPage(1)
                  }}
                  className="inline-flex items-center rounded-lg border border-neutral-300 bg-white px-2.5 py-1.5 text-xs text-neutral-700 hover:bg-neutral-100 cursor-pointer"
                  aria-label="Clear filters"
                >
                  <FilterX className="h-3.5 w-3.5" />
                </button>
              </div>
            </form>

            {errorMessage && (
              <div
                role="alert"
                className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
              >
                {errorMessage}
              </div>
            )}

            {loading ? (
              <div className="flex items-center justify-center py-12 text-sm text-neutral-500">
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                Loading audit logs...
              </div>
            ) : logs.length === 0 ? (
              <div className="rounded-lg border border-dashed border-neutral-300 py-12 text-center text-sm text-neutral-500">
                No audit entries found for the selected filters.
              </div>
            ) : (
              <div className="divide-y divide-neutral-200 rounded-lg border border-neutral-200 bg-white">
                {logs.map((log) => {
                  const isOpen = expandedId === log.id

                  return (
                    <div key={log.id} className="text-xs">
                      <button
                        type="button"
                        onClick={() => setExpandedId(isOpen ? null : log.id)}
                        className="grid w-full grid-cols-12 items-center gap-2 px-4 py-3 text-left hover:bg-neutral-50 cursor-pointer"
                      >
                        <span className="col-span-3 font-mono text-neutral-500 truncate">
                          {new Date(log.created_at).toLocaleString()}
                        </span>
                        <span className="col-span-3 font-medium text-neutral-900 truncate">
                          {log.tool_name}
                        </span>
                        <span className="col-span-2 text-neutral-600 truncate">
                          {log.administrator?.name || 'System'}
                        </span>
                        <span className="col-span-2 text-neutral-500 truncate">
                          {log.action_source.replace('_', ' ')}
                        </span>
                        <span className="col-span-1">
                          {renderStatus(log.status)}
                        </span>
                        <span className="col-span-1 flex items-center justify-end gap-1 text-neutral-500">
                          {log.duration_ms !== null
                            ? `${log.duration_ms}ms`
                            : '—'}
                          {isOpen ? (
                            <ChevronUp className="h-3.5 w-3.5" />
                          ) : (
                            <ChevronDown className="h-3.5 w-3.5" />
                          )}
                        </span>
                      </button>

                      {isOpen && (
                        <div className="grid grid-cols-1 gap-3 border-t border-neutral-100 bg-neutral-50 p-4 md:grid-cols-2">
                          <div>
                            <p className="mb-1 font-medium text-neutral-700">
                              Sanitized Arguments
                            </p>
                            <pre className="overflow-x-auto rounded-md border border-neutral-200 bg-white p-2.5 text-[11px] text-neutral-700">
                              {JSON.stringify(log.arguments ?? {}, null, 2)}
                            </pre>
                          </div>
                          <div>
                            <p className="mb-1 font-medium text-neutral-700">
                              Sanitized Result
                            </p>
                            <pre className="overflow-x-auto rounded-md border border-neutral-200 bg-white p-2.5 text-[11px] text-neutral-700">
                              {JSON.stringify(log.result ?? {}, null, 2)}
                            </pre>
                          </div>
                        </div>
                      )}
                    </div>
                  )
                })}
              </div>
            )}

            {meta.last_page > 1 && (
              <div className="flex items-center justify-between text-xs text-neutral-600">
                <span>
                  Page {meta.current_page} of {meta.last_page}
                </span>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    disabled={page <= 1 || loading}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    className="inline-flex items-center gap-1 rounded-md border border-neutral-200 bg-white px-2.5 py-1.5 disabled:opacity-50 cursor-pointer"
                  >
                    <ChevronLeft className="h-3.5 w-3.5" />
                    Previous
                  </button>
                  <button
                    type="button"
                    disabled={page >= meta.last_page || loading}
                    onClick={() =>
                      setPage((p) => Math.min(meta.last_page, p + 1))
                    }
                    className="inline-flex items-center gap-1 rounded-md border border-neutral-200 bg-white px-2.5 py-1.5 disabled:opacity-50 cursor-pointer"
                  >
                    Next
                    <ChevronRight className="h-3.5 w-3.5" />
                  </button>
                </div>
              </div>
            )}
          </CardContent>
        </Card>
      </main>
    </AppShell>
  )
}
