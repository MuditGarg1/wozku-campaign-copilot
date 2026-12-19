import { useCallback, useEffect, useState } from 'react'
import {
  ChevronLeft,
  ChevronRight,
  FolderKanban,
  Loader2,
  Sparkles,
  Users,
} from 'lucide-react'
import { Link } from 'react-router-dom'
import { fetchCampaigns } from '@/api/campaigns'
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

const STATUS_BADGE = {
  draft: 'neutral',
  approved: 'success',
  sent: 'success',
}

export default function CampaignsPage() {
  const { user } = useAuth()
  const [statusFilter, setStatusFilter] = useState('')
  const [page, setPage] = useState(1)
  const [campaigns, setCampaigns] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  const loadCampaigns = useCallback(async (status, targetPage) => {
    setLoading(true)
    setErrorMessage('')
    try {
      const res = await fetchCampaigns({
        status: status || undefined,
        page: targetPage,
        per_page: 15,
      })
      setCampaigns(res.data || [])
      setMeta(res.meta || { current_page: 1, last_page: 1, total: 0 })
    } catch (error) {
      setCampaigns([])
      setErrorMessage(
        error.response?.data?.message || 'Unable to load campaigns.',
      )
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!user?.brand_id) return
    loadCampaigns(statusFilter, page)
  }, [user?.brand_id, statusFilter, page, loadCampaigns])

  return (
    <AppShell>
      <main className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <CardTitle className="flex items-center gap-2 text-lg">
                  <FolderKanban className="h-5 w-5 text-neutral-700" />
                  Campaign History
                </CardTitle>
                <CardDescription>
                  View drafted, approved, and sent campaigns for{' '}
                  {user?.brand?.name}. To create or edit campaigns, use the AI
                  Copilot workspace.
                </CardDescription>
              </div>

              <div className="flex items-center gap-2">
                <Badge variant="neutral">{meta.total} campaigns</Badge>
                <Link
                  to="/copilot"
                  className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800"
                >
                  <Sparkles className="h-3.5 w-3.5" />
                  Open AI Copilot
                </Link>
              </div>
            </div>
          </CardHeader>

          <CardContent className="space-y-5">
            <div className="flex flex-wrap items-center gap-2">
              {[
                { label: 'All', value: '' },
                { label: 'Draft', value: 'draft' },
                { label: 'Approved', value: 'approved' },
                { label: 'Sent', value: 'sent' },
              ].map((tab) => (
                <button
                  key={tab.label}
                  type="button"
                  onClick={() => {
                    setStatusFilter(tab.value)
                    setPage(1)
                  }}
                  className={`rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer ${
                    statusFilter === tab.value
                      ? 'border-neutral-900 bg-neutral-900 text-white'
                      : 'border-neutral-200 bg-white text-neutral-700 hover:bg-neutral-100'
                  }`}
                >
                  {tab.label}
                </button>
              ))}
            </div>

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
                Loading campaigns...
              </div>
            ) : campaigns.length === 0 ? (
              <div className="rounded-lg border border-dashed border-neutral-300 py-12 text-center text-sm text-neutral-500">
                No campaigns found for this filter. Ask AI Copilot to create a
                new campaign draft.
              </div>
            ) : (
              <div className="overflow-x-auto rounded-lg border border-neutral-200 bg-white">
                <table className="min-w-full divide-y divide-neutral-200 text-sm">
                  <thead className="bg-neutral-50 text-left text-xs font-medium text-neutral-600">
                    <tr>
                      <th className="px-4 py-3">Campaign</th>
                      <th className="px-4 py-3">Status</th>
                      <th className="px-4 py-3">Recipients</th>
                      <th className="px-4 py-3">Simulated Deliveries</th>
                      <th className="px-4 py-3">Updated / Sent</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-neutral-200 text-xs">
                    {campaigns.map((campaign) => (
                      <tr key={campaign.id} className="hover:bg-neutral-50">
                        <td className="px-4 py-3">
                          <p className="font-medium text-neutral-900">
                            {campaign.name}
                          </p>
                          <p className="text-neutral-500 truncate max-w-sm">
                            {campaign.subject}
                          </p>
                        </td>
                        <td className="px-4 py-3">
                          <Badge
                            variant={STATUS_BADGE[campaign.status] || 'neutral'}
                            className="uppercase"
                          >
                            {campaign.status}
                          </Badge>
                        </td>
                        <td className="px-4 py-3 text-neutral-700">
                          <span className="inline-flex items-center gap-1">
                            <Users className="h-3.5 w-3.5 text-neutral-400" />
                            {campaign.recipients_count ?? 0}
                          </span>
                        </td>
                        <td className="px-4 py-3 text-neutral-700">
                          {campaign.deliveries_count ?? 0}
                        </td>
                        <td className="px-4 py-3 font-mono text-neutral-500">
                          {campaign.sent_at
                            ? `Sent ${new Date(campaign.sent_at).toLocaleString()}`
                            : campaign.approved_at
                              ? `Approved ${new Date(campaign.approved_at).toLocaleString()}`
                              : new Date(campaign.created_at).toLocaleString()}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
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
