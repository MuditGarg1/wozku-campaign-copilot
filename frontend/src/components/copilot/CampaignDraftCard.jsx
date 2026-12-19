import { useCallback, useEffect, useRef, useState } from 'react'
import {
  AlertCircle,
  CheckCircle2,
  FileText,
  Loader2,
  RefreshCw,
  Send,
  ShieldAlert,
  ShieldCheck,
  Users,
  XCircle,
} from 'lucide-react'
import {
  approveCampaign,
  fetchDeliveryStatus,
  rejectCampaign,
  sendCampaign,
} from '@/api/campaigns'
import { Badge } from '@/components/ui/badge'

const MAX_POLL_ATTEMPTS = 15
const POLL_INTERVAL_MS = 2000

export default function CampaignDraftCard({
  data,
  conversationId = null,
  onCampaignUpdated,
}) {
  const [campaign, setCampaign] = useState(data)
  const [delivery, setDelivery] = useState(null)
  const [confirming, setConfirming] = useState(false)
  const [submitting, setSubmitting] = useState(false)
  const [pollingStopped, setPollingStopped] = useState(false)
  const [feedback, setFeedback] = useState(null)
  const pollCountRef = useRef(0)

  const currentStatus = delivery?.campaign_status || campaign?.status || 'draft'
  const deliveryStatus = delivery?.delivery_status || 'not_requested'
  const isDraft = currentStatus === 'draft'
  const isApproved = currentStatus === 'approved'
  const isSent = currentStatus === 'sent'
  const isPendingDelivery =
    deliveryStatus === 'queued' || deliveryStatus === 'processing'

  const refreshDeliveryStatus = useCallback(async () => {
    if (!campaign?.campaign_id) return null
    try {
      const next = await fetchDeliveryStatus(campaign.campaign_id)
      setDelivery(next)
      if (next.campaign_status !== campaign.status) {
        setCampaign((prev) => ({
          ...prev,
          status: next.campaign_status,
          sent_at: next.sent_at,
        }))
        if (onCampaignUpdated) {
          onCampaignUpdated({
            campaign_id: campaign.campaign_id,
            status: next.campaign_status,
            sent_at: next.sent_at,
          })
        }
      }
      return next
    } catch {
      return null
    }
  }, [campaign?.campaign_id, campaign?.status, onCampaignUpdated])

  useEffect(() => {
    if (!isPendingDelivery || !campaign?.campaign_id) return undefined

    let cancelled = false
    const timer = setInterval(async () => {
      if (cancelled) return
      if (pollCountRef.current >= MAX_POLL_ATTEMPTS) {
        setPollingStopped(true)
        clearInterval(timer)
        return
      }
      pollCountRef.current += 1
      const next = await refreshDeliveryStatus()
      if (
        !next ||
        next.delivery_status === 'completed' ||
        next.delivery_status === 'failed'
      ) {
        clearInterval(timer)
      }
    }, POLL_INTERVAL_MS)

    return () => {
      cancelled = true
      clearInterval(timer)
    }
  }, [isPendingDelivery, campaign?.campaign_id, refreshDeliveryStatus])

  if (!campaign) return null

  const handleConfirmApprove = async () => {
    if (submitting || !campaign.revision) return
    setSubmitting(true)
    setFeedback(null)

    try {
      const res = await approveCampaign(campaign.campaign_id, {
        revision: campaign.revision,
        conversationId,
      })
      setCampaign((prev) => ({ ...prev, ...res.data }))
      setConfirming(false)
      setFeedback({ type: 'success', text: res.message })
      if (onCampaignUpdated) {
        onCampaignUpdated(res.data)
      }
    } catch (error) {
      const resData = error.response?.data
      if (resData?.campaign) {
        setCampaign((prev) => ({ ...prev, ...resData.campaign }))
      }
      setConfirming(false)
      setFeedback({
        type: 'error',
        text: resData?.message || 'Unable to approve campaign.',
      })
    } finally {
      setSubmitting(false)
    }
  }

  const handleReject = async () => {
    if (submitting) return
    setSubmitting(true)
    setFeedback(null)

    try {
      const res = await rejectCampaign(campaign.campaign_id, { conversationId })
      setCampaign((prev) => ({ ...prev, ...res.data }))
      setConfirming(false)
      setFeedback({ type: 'neutral', text: res.message })
      if (onCampaignUpdated) {
        onCampaignUpdated(res.data)
      }
    } catch (error) {
      const resData = error.response?.data
      setFeedback({
        type: 'error',
        text: resData?.message || 'Unable to dismiss approval.',
      })
    } finally {
      setSubmitting(false)
    }
  }

  const handleSend = async () => {
    if (submitting) return
    setSubmitting(true)
    setPollingStopped(false)
    pollCountRef.current = 0
    setFeedback(null)

    try {
      const res = await sendCampaign(campaign.campaign_id, { conversationId })
      setDelivery(res.data)
      setFeedback({ type: 'success', text: res.message })
    } catch (error) {
      const resData = error.response?.data
      if (resData?.delivery) {
        setDelivery(resData.delivery)
      }
      setFeedback({
        type: 'error',
        text: resData?.message || 'Unable to queue campaign delivery.',
      })
    } finally {
      setSubmitting(false)
    }
  }

  const pct = Number(delivery?.delivery_completion_percentage ?? 0)

  return (
    <div className="rounded-xl border border-neutral-200 bg-white p-4 space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 text-sm font-semibold text-neutral-900">
          <FileText className="h-4 w-4 text-neutral-600" />
          <span>{campaign.name}</span>
        </div>
        <div className="flex items-center gap-2">
          <Badge variant="neutral">
            <Users className="h-3 w-3" />
            {campaign.recipient_count} recipients
          </Badge>
          <Badge
            variant={isApproved || isSent ? 'success' : 'neutral'}
            className="uppercase"
          >
            {currentStatus}
          </Badge>
        </div>
      </div>

      <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-3 space-y-1.5 text-xs">
        <p className="text-neutral-600">
          Subject:{' '}
          <span className="font-medium text-neutral-900">
            {campaign.subject}
          </span>
        </p>
        <p className="whitespace-pre-wrap text-neutral-800 leading-relaxed">
          {campaign.message}
        </p>
      </div>

      {feedback && (
        <div
          className={`flex items-start gap-2 rounded-lg border px-3 py-2 text-xs ${
            feedback.type === 'success'
              ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
              : feedback.type === 'error'
                ? 'border-red-200 bg-red-50 text-red-700'
                : 'border-neutral-200 bg-neutral-50 text-neutral-700'
          }`}
        >
          {feedback.type === 'success' ? (
            <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0" />
          ) : (
            <AlertCircle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
          )}
          <span>{feedback.text}</span>
        </div>
      )}

      {isDraft && !confirming && (
        <div className="space-y-2.5">
          <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
            <ShieldAlert className="mt-0.5 h-3.5 w-3.5 shrink-0" />
            <span>
              Explicit administrator approval is required before this campaign
              can be sent.
            </span>
          </div>

          {campaign.revision && (
            <div className="flex flex-wrap items-center gap-2">
              <button
                type="button"
                disabled={submitting}
                onClick={() => setConfirming(true)}
                className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800 disabled:opacity-50 cursor-pointer"
              >
                <ShieldCheck className="h-3.5 w-3.5" />
                Approve Campaign
              </button>
              <button
                type="button"
                disabled={submitting}
                onClick={handleReject}
                className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-100 disabled:opacity-50 cursor-pointer"
              >
                {submitting ? (
                  <Loader2 className="h-3.5 w-3.5 animate-spin" />
                ) : (
                  <XCircle className="h-3.5 w-3.5" />
                )}
                Reject
              </button>
            </div>
          )}
        </div>
      )}

      {isDraft && confirming && (
        <div className="rounded-lg border border-neutral-300 bg-neutral-50 p-3 space-y-2.5 text-xs">
          <p className="font-medium text-neutral-900">
            Confirm approval for &ldquo;{campaign.name}&rdquo; (
            {campaign.recipient_count} recipients)?
          </p>
          <p className="text-neutral-600">
            Once approved, the draft content and recipient list will be locked
            and eligible for simulated queued delivery.
          </p>
          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={submitting}
              onClick={handleConfirmApprove}
              className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800 disabled:opacity-50 cursor-pointer"
            >
              {submitting ? (
                <Loader2 className="h-3.5 w-3.5 animate-spin" />
              ) : (
                <CheckCircle2 className="h-3.5 w-3.5" />
              )}
              Confirm Approval
            </button>
            <button
              type="button"
              disabled={submitting}
              onClick={() => setConfirming(false)}
              className="rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-100 cursor-pointer"
            >
              Cancel
            </button>
          </div>
        </div>
      )}

      {isApproved && !isPendingDelivery && deliveryStatus !== 'failed' && (
        <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800">
          <span className="flex items-center gap-1.5">
            <CheckCircle2 className="h-3.5 w-3.5 shrink-0" />
            Approved
            {campaign.approved_at
              ? ` on ${new Date(campaign.approved_at).toLocaleString()}`
              : ''}
            . Ready for simulated delivery.
          </span>
          <button
            type="button"
            disabled={submitting}
            onClick={handleSend}
            className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800 disabled:opacity-50 cursor-pointer"
          >
            {submitting ? (
              <Loader2 className="h-3.5 w-3.5 animate-spin" />
            ) : (
              <Send className="h-3.5 w-3.5" />
            )}
            Send Campaign
          </button>
        </div>
      )}

      {delivery && deliveryStatus !== 'not_requested' && (
        <div className="rounded-lg border border-neutral-200 bg-neutral-50 p-3 space-y-2 text-xs">
          <div className="flex items-center justify-between gap-2">
            <span className="flex items-center gap-1.5 font-medium text-neutral-800">
              {isPendingDelivery && (
                <Loader2 className="h-3.5 w-3.5 animate-spin text-neutral-600" />
              )}
              Simulated Delivery: {deliveryStatus}
            </span>
            <span className="text-neutral-600">
              {delivery.successful_simulated_deliveries}/
              {delivery.total_recipients} ({pct}%)
            </span>
          </div>

          <div className="h-1.5 w-full overflow-hidden rounded-full bg-neutral-200">
            <div
              className="h-full rounded-full bg-neutral-900 transition-all"
              style={{ width: `${Math.min(100, Math.max(0, pct))}%` }}
            />
          </div>

          {deliveryStatus === 'failed' && (
            <div className="flex items-center justify-between gap-2 text-red-700">
              <span>{delivery.error_message || 'Delivery failed.'}</span>
              <button
                type="button"
                disabled={submitting}
                onClick={handleSend}
                className="rounded-md border border-red-300 bg-white px-2.5 py-1 text-xs font-medium text-red-800 hover:bg-red-50 cursor-pointer"
              >
                Retry
              </button>
            </div>
          )}

          {pollingStopped && isPendingDelivery && (
            <div className="flex items-center justify-between gap-2 text-neutral-600">
              <span>Still waiting for background queue worker.</span>
              <button
                type="button"
                onClick={refreshDeliveryStatus}
                className="inline-flex items-center gap-1 rounded-md border border-neutral-300 bg-white px-2 py-1 text-xs font-medium text-neutral-700 hover:bg-neutral-100 cursor-pointer"
              >
                <RefreshCw className="h-3 w-3" />
                Refresh
              </button>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
