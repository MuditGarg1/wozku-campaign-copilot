import { useCallback, useEffect, useState } from 'react'
import {
  AlertCircle,
  ArrowLeft,
  Bot,
  Building2,
  ChevronLeft,
  ChevronRight,
  FilterX,
  Loader2,
  LogOut,
  Search,
  Users,
} from 'lucide-react'
import { Link } from 'react-router-dom'
import { fetchEvents, fetchParticipants } from '@/api/participants'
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
  search: '',
  event_id: '',
  attendance_status: 'any',
  review_status: 'any',
  event_date_from: '',
  event_date_to: '',
}

export default function ParticipantsPage() {
  const { user, logout } = useAuth()

  const [events, setEvents] = useState([])
  const [filters, setFilters] = useState(INITIAL_FILTERS)
  const [appliedFilters, setAppliedFilters] = useState(INITIAL_FILTERS)
  const [page, setPage] = useState(1)

  const [participants, setParticipants] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [resolvedEvent, setResolvedEvent] = useState(null)

  const [loading, setLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')
  const [candidates, setCandidates] = useState([])

  // Clear tenant-specific state whenever the active admin or brand changes
  useEffect(() => {
    setEvents([])
    setParticipants([])
    setResolvedEvent(null)
    setFilters(INITIAL_FILTERS)
    setAppliedFilters(INITIAL_FILTERS)
    setPage(1)
    setErrorMessage('')
    setCandidates([])
  }, [user?.id, user?.brand_id])

  useEffect(() => {
    let cancelled = false
    if (!user?.brand_id) return undefined

    fetchEvents()
      .then((res) => {
        if (!cancelled) {
          setEvents(res.data || [])
        }
      })
      .catch(() => {
        if (!cancelled) {
          setEvents([])
        }
      })

    return () => {
      cancelled = true
    }
  }, [user?.brand_id])

  const loadParticipants = useCallback(async (queryFilters, targetPage) => {
    setLoading(true)
    setErrorMessage('')
    setCandidates([])

    try {
      const response = await fetchParticipants({
        ...queryFilters,
        page: targetPage,
        per_page: 10,
      })
      setParticipants(response.data || [])
      setMeta(response.meta || { current_page: 1, last_page: 1, total: 0 })
      setResolvedEvent(response.resolved_event || null)
    } catch (error) {
      setParticipants([])
      setMeta({ current_page: 1, last_page: 1, total: 0 })
      setResolvedEvent(null)

      const data = error.response?.data
      if (data?.code === 'AMBIGUOUS_EVENT' && Array.isArray(data.candidates)) {
        setErrorMessage(data.message)
        setCandidates(data.candidates)
      } else if (data?.errors) {
        const firstError = Object.values(data.errors).flat()[0]
        setErrorMessage(firstError || data.message || 'Invalid search filters.')
      } else {
        setErrorMessage(
          data?.message || 'Unable to load participants. Please try again.',
        )
      }
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!user?.brand_id) return
    loadParticipants(appliedFilters, page)
  }, [user?.brand_id, appliedFilters, page, loadParticipants])

  const handleApply = (event) => {
    event.preventDefault()
    setPage(1)
    setAppliedFilters({ ...filters })
  }

  const handleClear = () => {
    setFilters(INITIAL_FILTERS)
    setAppliedFilters(INITIAL_FILTERS)
    setPage(1)
  }

  const handleSelectCandidate = (eventId) => {
    const nextFilters = {
      ...filters,
      event_id: String(eventId),
      event_date_from: '',
      event_date_to: '',
    }
    setFilters(nextFilters)
    setAppliedFilters(nextFilters)
    setPage(1)
  }

  return (
    <div className="min-h-screen bg-neutral-50">
      <header className="border-b border-neutral-200 bg-white">
        <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-3.5 sm:px-6">
          <div className="flex items-center gap-3">
            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-neutral-900 text-white">
              <Bot className="h-4 w-4" />
            </div>
            <span className="font-semibold text-neutral-900">
              Campaign Copilot
            </span>
            <Badge variant="neutral" className="hidden sm:inline-flex">
              <Building2 className="h-3 w-3" />
              {user?.brand?.name}
            </Badge>
          </div>

          <div className="flex items-center gap-3">
            <Link
              to="/"
              className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-100"
            >
              <ArrowLeft className="h-3.5 w-3.5" />
              Account
            </Link>
            <button
              type="button"
              onClick={logout}
              className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-100 cursor-pointer"
            >
              <LogOut className="h-3.5 w-3.5" />
              Sign out
            </button>
          </div>
        </div>
      </header>

      <main className="mx-auto max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle className="flex items-center gap-2 text-lg">
                  <Users className="h-5 w-5 text-neutral-700" />
                  Participant Search
                </CardTitle>
                <CardDescription>
                  Search and filter participants for {user?.brand?.name} by
                  identity, event, attendance, and review status.
                </CardDescription>
              </div>
              <Badge variant="neutral">
                {meta.total} {meta.total === 1 ? 'participant' : 'participants'}
              </Badge>
            </div>
          </CardHeader>

          <CardContent className="space-y-6">
            <form
              onSubmit={handleApply}
              className="grid grid-cols-1 gap-4 rounded-lg border border-neutral-200 bg-neutral-50 p-4 sm:grid-cols-2 lg:grid-cols-3"
            >
              <div className="space-y-1.5">
                <label
                  htmlFor="search"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Name or email
                </label>
                <div className="relative">
                  <Search className="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-neutral-400" />
                  <input
                    id="search"
                    type="text"
                    value={filters.search}
                    onChange={(e) =>
                      setFilters((prev) => ({ ...prev, search: e.target.value }))
                    }
                    placeholder="Search name or email..."
                    className="w-full rounded-lg border border-neutral-300 bg-white py-2 pl-8 pr-3 text-sm text-neutral-900 placeholder:text-neutral-400 focus:border-neutral-900 focus:outline-none"
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="event_id"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Event
                </label>
                <select
                  id="event_id"
                  value={filters.event_id}
                  onChange={(e) =>
                    setFilters((prev) => ({
                      ...prev,
                      event_id: e.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:border-neutral-900 focus:outline-none"
                >
                  <option value="">All events</option>
                  {events.map((ev) => (
                    <option key={ev.id} value={ev.id}>
                      {ev.title} ({ev.date})
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="attendance_status"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Attendance status
                </label>
                <select
                  id="attendance_status"
                  value={filters.attendance_status}
                  onChange={(e) =>
                    setFilters((prev) => ({
                      ...prev,
                      attendance_status: e.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:border-neutral-900 focus:outline-none"
                >
                  <option value="any">Any</option>
                  <option value="attended">Attended</option>
                  <option value="not_attended">Did not attend</option>
                </select>
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="review_status"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Review status
                </label>
                <select
                  id="review_status"
                  value={filters.review_status}
                  onChange={(e) =>
                    setFilters((prev) => ({
                      ...prev,
                      review_status: e.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:border-neutral-900 focus:outline-none"
                >
                  <option value="any">Any</option>
                  <option value="reviewed">Reviewed</option>
                  <option value="not_reviewed">Not reviewed</option>
                </select>
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="event_date_from"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Event date from
                </label>
                <input
                  id="event_date_from"
                  type="date"
                  value={filters.event_date_from}
                  onChange={(e) =>
                    setFilters((prev) => ({
                      ...prev,
                      event_date_from: e.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:border-neutral-900 focus:outline-none"
                />
              </div>

              <div className="space-y-1.5">
                <label
                  htmlFor="event_date_to"
                  className="block text-xs font-medium text-neutral-700"
                >
                  Event date to
                </label>
                <input
                  id="event_date_to"
                  type="date"
                  value={filters.event_date_to}
                  onChange={(e) =>
                    setFilters((prev) => ({
                      ...prev,
                      event_date_to: e.target.value,
                    }))
                  }
                  className="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:border-neutral-900 focus:outline-none"
                />
              </div>

              <div className="flex items-center gap-2 sm:col-span-2 lg:col-span-3">
                <button
                  type="submit"
                  disabled={loading}
                  className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-800 disabled:opacity-60 cursor-pointer"
                >
                  <Search className="h-4 w-4" />
                  Apply filters
                </button>
                <button
                  type="button"
                  onClick={handleClear}
                  disabled={loading}
                  className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-60 cursor-pointer"
                >
                  <FilterX className="h-4 w-4" />
                  Clear filters
                </button>
              </div>
            </form>

            {resolvedEvent && (
              <div className="rounded-lg border border-neutral-200 bg-neutral-50 px-4 py-2.5 text-xs text-neutral-700">
                Showing results for event:{' '}
                <span className="font-semibold text-neutral-900">
                  {resolvedEvent.title}
                </span>{' '}
                ({resolvedEvent.date})
              </div>
            )}

            {errorMessage && (
              <div
                role="alert"
                className="space-y-2 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"
              >
                <div className="flex items-start gap-2">
                  <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                  <span>{errorMessage}</span>
                </div>
                {candidates.length > 0 && (
                  <div className="flex flex-wrap gap-2 pt-1">
                    {candidates.map((candidate) => (
                      <button
                        key={candidate.id}
                        type="button"
                        onClick={() => handleSelectCandidate(candidate.id)}
                        className="rounded-md border border-red-300 bg-white px-2.5 py-1 text-xs font-medium text-red-800 hover:bg-red-100 cursor-pointer"
                      >
                        {candidate.title} ({candidate.date})
                      </button>
                    ))}
                  </div>
                )}
              </div>
            )}

            {loading ? (
              <div className="flex items-center justify-center py-12 text-sm text-neutral-600">
                <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                Loading participants...
              </div>
            ) : participants.length === 0 && !errorMessage ? (
              <div className="rounded-lg border border-dashed border-neutral-300 py-12 text-center text-sm text-neutral-500">
                No participants match the current filters.
              </div>
            ) : (
              participants.length > 0 && (
                <div className="overflow-x-auto rounded-lg border border-neutral-200">
                  <table className="min-w-full divide-y divide-neutral-200 text-sm">
                    <thead className="bg-neutral-50 text-left text-xs font-medium text-neutral-600">
                      <tr>
                        <th className="px-4 py-3">Name</th>
                        <th className="px-4 py-3">Email</th>
                        {resolvedEvent && (
                          <>
                            <th className="px-4 py-3">Attendance</th>
                            <th className="px-4 py-3">Review</th>
                          </>
                        )}
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-neutral-200 bg-white">
                      {participants.map((participant) => (
                        <tr key={participant.id}>
                          <td className="px-4 py-3 font-medium text-neutral-900">
                            {participant.name}
                          </td>
                          <td className="px-4 py-3 font-mono text-xs text-neutral-700">
                            {participant.email}
                          </td>
                          {resolvedEvent && (
                            <>
                              <td className="px-4 py-3">
                                {participant.event_status?.attended === true && (
                                  <Badge variant="success">Attended</Badge>
                                )}
                                {participant.event_status?.attended === false && (
                                  <Badge variant="destructive">
                                    Did not attend
                                  </Badge>
                                )}
                                {participant.event_status?.attended === null && (
                                  <Badge variant="neutral">No record</Badge>
                                )}
                              </td>
                              <td className="px-4 py-3">
                                {participant.event_status?.reviewed ? (
                                  <Badge variant="success">Reviewed</Badge>
                                ) : (
                                  <Badge variant="neutral">Not reviewed</Badge>
                                )}
                              </td>
                            </>
                          )}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )
            )}

            {meta.last_page > 1 && (
              <div className="flex items-center justify-between text-xs text-neutral-600">
                <span>
                  Page {meta.current_page} of {meta.last_page} ({meta.total}{' '}
                  total)
                </span>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    disabled={page <= 1 || loading}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    className="inline-flex items-center gap-1 rounded-md border border-neutral-200 bg-white px-2.5 py-1.5 font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-50 cursor-pointer"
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
                    className="inline-flex items-center gap-1 rounded-md border border-neutral-200 bg-white px-2.5 py-1.5 font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-50 cursor-pointer"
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
    </div>
  )
}
