import { Calendar, Users } from 'lucide-react'
import { Badge } from '@/components/ui/badge'

export default function ParticipantResultsCard({ data }) {
  if (!data) return null

  const preview = data.preview || []
  const filters = data.applied_filters || {}

  return (
    <div className="rounded-xl border border-neutral-200 bg-white p-4 space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 text-sm font-semibold text-neutral-900">
          <Users className="h-4 w-4 text-neutral-600" />
          <span>Matching Participants</span>
        </div>
        <Badge variant="neutral">
          {data.total} {data.total === 1 ? 'participant' : 'participants'}
        </Badge>
      </div>

      {data.resolved_event && (
        <div className="flex items-center gap-1.5 text-xs text-neutral-600">
          <Calendar className="h-3.5 w-3.5" />
          <span>
            Event:{' '}
            <strong className="text-neutral-900">
              {data.resolved_event.title}
            </strong>{' '}
            ({data.resolved_event.date})
          </span>
        </div>
      )}

      {Object.keys(filters).length > 0 && (
        <div className="flex flex-wrap gap-1.5">
          {Object.entries(filters).map(([key, value]) => (
            <span
              key={key}
              className="rounded-md bg-neutral-100 px-2 py-0.5 text-xs text-neutral-700"
            >
              {key}: {String(value)}
            </span>
          ))}
        </div>
      )}

      {preview.length > 0 ? (
        <div className="overflow-x-auto rounded-lg border border-neutral-200">
          <table className="min-w-full divide-y divide-neutral-200 text-xs">
            <thead className="bg-neutral-50 text-left text-neutral-600">
              <tr>
                <th className="px-3 py-2 font-medium">Name</th>
                <th className="px-3 py-2 font-medium">Email</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-neutral-200 bg-white">
              {preview.map((p) => (
                <tr key={p.id}>
                  <td className="px-3 py-2 font-medium text-neutral-900">
                    {p.name}
                  </td>
                  <td className="px-3 py-2 font-mono text-neutral-600">
                    {p.email}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <p className="text-xs text-neutral-500">
          No participants matched the specified criteria.
        </p>
      )}

      {data.has_more && (
        <p className="text-xs text-neutral-500">
          Showing {preview.length} of {data.total} matching participants. All{' '}
          {data.total} are included in server-side selection.
        </p>
      )}
    </div>
  )
}
