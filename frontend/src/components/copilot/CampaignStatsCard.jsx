import { BarChart3, CheckCircle2 } from 'lucide-react'
import { Badge } from '@/components/ui/badge'

export default function CampaignStatsCard({ data }) {
  if (!data) return null

  const pct = Number(data.delivery_completion_percentage ?? 0)

  return (
    <div className="rounded-xl border border-neutral-200 bg-white p-4 space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 text-sm font-semibold text-neutral-900">
          <BarChart3 className="h-4 w-4 text-neutral-600" />
          <span>{data.campaign_name}</span>
        </div>
        <div className="flex items-center gap-2">
          <Badge variant="neutral">Simulated delivery</Badge>
          <Badge variant="success" className="uppercase">
            {data.campaign_status}
          </Badge>
        </div>
      </div>

      <div className="grid grid-cols-3 gap-3 text-center">
        <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-2.5">
          <p className="text-xs text-neutral-500">Recipients</p>
          <p className="text-base font-semibold text-neutral-900">
            {data.total_recipients}
          </p>
        </div>
        <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-2.5">
          <p className="text-xs text-neutral-500">Simulated Deliveries</p>
          <p className="text-base font-semibold text-emerald-700">
            {data.successful_simulated_deliveries}
          </p>
        </div>
        <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-2.5">
          <p className="text-xs text-neutral-500">Completion</p>
          <p className="text-base font-semibold text-neutral-900">{pct}%</p>
        </div>
      </div>

      <div className="space-y-1">
        <div className="h-2 w-full overflow-hidden rounded-full bg-neutral-200">
          <div
            className="h-full rounded-full bg-neutral-900 transition-all"
            style={{ width: `${Math.min(100, Math.max(0, pct))}%` }}
          />
        </div>
        {data.sent_at && (
          <p className="flex items-center gap-1 text-xs text-neutral-500">
            <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
            Simulated send completed at {new Date(data.sent_at).toLocaleString()}
          </p>
        )}
      </div>
    </div>
  )
}
