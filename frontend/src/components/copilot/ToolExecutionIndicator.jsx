import { AlertCircle, CheckCircle2, XCircle } from 'lucide-react'

const TOOL_LABELS = {
  search_participants: 'Participants searched',
  create_campaign_draft: 'Campaign draft created',
  update_campaign_draft: 'Campaign draft updated',
  get_campaign_details: 'Campaign details retrieved',
  get_campaign_stats: 'Campaign statistics retrieved',
  send_campaign: 'Send checked',
}

export default function ToolExecutionIndicator({ executions }) {
  if (!executions || executions.length === 0) return null

  return (
    <div className="flex flex-wrap gap-2">
      {executions.map((item, idx) => {
        const isSuccess = item.status === 'success'
        const isRejected = item.status === 'rejected'

        return (
          <div
            key={`${item.tool}-${idx}`}
            className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${
              isSuccess
                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                : isRejected
                  ? 'border-amber-200 bg-amber-50 text-amber-800'
                  : 'border-red-200 bg-red-50 text-red-800'
            }`}
            title={item.summary}
          >
            {isSuccess ? (
              <CheckCircle2 className="h-3.5 w-3.5 shrink-0" />
            ) : isRejected ? (
              <AlertCircle className="h-3.5 w-3.5 shrink-0" />
            ) : (
              <XCircle className="h-3.5 w-3.5 shrink-0" />
            )}
            <span>
              {isSuccess
                ? TOOL_LABELS[item.tool] || item.tool
                : `${item.tool}: ${item.status}`}
            </span>
          </div>
        )
      })}
    </div>
  )
}
