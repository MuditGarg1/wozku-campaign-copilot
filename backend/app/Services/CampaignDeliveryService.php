<?php

namespace App\Services;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Enums\DispatchStatus;
use App\Jobs\SendCampaignJob;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignDispatch;
use App\Models\CampaignRecipient;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Throwable;

class CampaignDeliveryService
{
    private const BATCH_SIZE = 50;

    public function __construct(
        private readonly CampaignApprovalService $approvalService,
        private readonly TenantIntegrityValidator $tenantIntegrityValidator,
        private readonly AuditLogService $auditLogService,
        private readonly TenantContext $tenantContext,
    ) {
    }

    /**
     * Validate approval and transactionally queue simulated delivery via the database queue.
     *
     * @return array<string, mixed>
     */
    public function queueDelivery(
        int $brandId,
        User $admin,
        int $campaignId,
        ?int $conversationId = null,
        AuditActionSource $source = AuditActionSource::AdministratorAction,
        ?string $requestId = null,
    ): array {
        $this->tenantIntegrityValidator->assertAdminBelongsToBrand($brandId, $admin);

        return DB::transaction(function () use ($brandId, $admin, $campaignId, $conversationId, $source, $requestId): array {
            $campaign = Campaign::forBrand($brandId)
                ->whereKey($campaignId)
                ->lockForUpdate()
                ->first();

            if (! $campaign) {
                return [
                    'status' => 'error',
                    'code' => 'campaign_not_found',
                    'http_status' => 404,
                    'message' => 'Campaign not found.',
                ];
            }

            if ($campaign->status === CampaignStatus::Draft) {
                $preview = $this->approvalService->buildPreviewPayload($campaign);

                $this->auditLogService->record(
                    brandId: $brandId,
                    adminId: $admin->id,
                    toolName: $source === AuditActionSource::AiTool ? 'send_campaign' : 'admin_send_campaign',
                    status: AuditLogStatus::Rejected,
                    source: $source,
                    arguments: ['campaign_id' => $campaign->id],
                    result: ['code' => 'approval_required', 'campaign_status' => 'draft'],
                    conversationId: $conversationId,
                    campaignId: $campaign->id,
                    requestId: $requestId,
                    errorCode: 'approval_required',
                );

                return [
                    'status' => 'error',
                    'code' => 'approval_required',
                    'http_status' => 422,
                    'message' => 'Explicit administrator approval is required before sending this campaign.',
                    'campaign' => $preview,
                ];
            }

            if ($campaign->status === CampaignStatus::Sent) {
                $statusPayload = $this->buildDeliveryStatusPayload($brandId, $campaign);

                return [
                    'status' => 'error',
                    'code' => 'already_sent',
                    'http_status' => 409,
                    'message' => 'This campaign has already been sent.',
                    'delivery' => $statusPayload,
                ];
            }

            if ($campaign->approved_by === null || $campaign->approved_at === null) {
                return [
                    'status' => 'error',
                    'code' => 'approval_required',
                    'http_status' => 422,
                    'message' => 'Campaign approval metadata is incomplete.',
                ];
            }

            $totalRecipients = CampaignRecipient::forBrand($brandId)
                ->where('campaign_id', $campaign->id)
                ->count();

            if ($totalRecipients === 0) {
                return [
                    'status' => 'error',
                    'code' => 'empty_recipient_selection',
                    'http_status' => 422,
                    'message' => 'Cannot send a campaign with no recipients.',
                ];
            }

            $existingDispatch = CampaignDispatch::forBrand($brandId)
                ->where('campaign_id', $campaign->id)
                ->lockForUpdate()
                ->first();

            if ($existingDispatch !== null) {
                if (in_array($existingDispatch->status, [DispatchStatus::Queued, DispatchStatus::Processing], true)) {
                    return [
                        'status' => 'ok',
                        'code' => 'already_queued',
                        'http_status' => 200,
                        'message' => "Campaign delivery is already {$existingDispatch->status->value}.",
                        'delivery' => $this->buildDeliveryStatusPayload($brandId, $campaign, $existingDispatch),
                    ];
                }

                if ($existingDispatch->status === DispatchStatus::Completed) {
                    return [
                        'status' => 'error',
                        'code' => 'already_sent',
                        'http_status' => 409,
                        'message' => 'This campaign has already completed delivery.',
                        'delivery' => $this->buildDeliveryStatusPayload($brandId, $campaign, $existingDispatch),
                    ];
                }

                // Failed dispatch can be safely re-queued (preserves already-recorded deliveries)
                $existingDispatch->status = DispatchStatus::Queued;
                $existingDispatch->requested_by = $admin->id;
                $existingDispatch->approved_revision = $this->approvalService->computeRevision($campaign);
                $existingDispatch->total_recipients = $totalRecipients;
                $existingDispatch->delivered_count = CampaignDelivery::forBrand($brandId)
                    ->where('campaign_id', $campaign->id)
                    ->count();
                $existingDispatch->error_message = null;
                $existingDispatch->failed_at = null;
                $existingDispatch->save();
                $dispatch = $existingDispatch;
            } else {
                $dispatch = new CampaignDispatch([
                    'total_recipients' => $totalRecipients,
                    'delivered_count' => 0,
                ]);
                $dispatch->brand_id = $brandId;
                $dispatch->campaign_id = $campaign->id;
                $dispatch->requested_by = $admin->id;
                $dispatch->approved_revision = $this->approvalService->computeRevision($campaign);
                $dispatch->status = DispatchStatus::Queued;
                $dispatch->save();
            }

            // Transactionally enqueue onto Laravel's database queue (same MySQL connection)
            SendCampaignJob::dispatch($dispatch->id);

            $statusPayload = $this->buildDeliveryStatusPayload($brandId, $campaign, $dispatch);

            $this->auditLogService->record(
                brandId: $brandId,
                adminId: $admin->id,
                toolName: $source === AuditActionSource::AiTool ? 'send_campaign' : 'admin_send_campaign',
                status: AuditLogStatus::Success,
                source: $source,
                arguments: ['campaign_id' => $campaign->id],
                result: [
                    'dispatch_id' => $dispatch->id,
                    'delivery_status' => $dispatch->status->value,
                    'total_recipients' => $totalRecipients,
                ],
                conversationId: $conversationId,
                campaignId: $campaign->id,
                requestId: $requestId,
            );

            return [
                'status' => 'ok',
                'code' => 'queued',
                'http_status' => 202,
                'message' => "Simulated delivery for '{$campaign->name}' has been queued ({$totalRecipients} recipients). It is not sent until the background worker completes.",
                'delivery' => $statusPayload,
            ];
        });
    }

    /**
     * Execute simulated delivery inside the queue worker without requiring an HTTP session.
     */
    public function processDispatch(int $dispatchId): void
    {
        $dispatch = CampaignDispatch::whereKey($dispatchId)->first();
        if (! $dispatch) {
            return;
        }

        $brandId = $dispatch->brand_id;
        $requester = User::where('brand_id', $brandId)->whereKey($dispatch->requested_by)->first();
        $brand = $dispatch->brand;

        if ($requester && $brand) {
            $this->tenantContext->set($requester, $brand);
        }

        $campaign = DB::transaction(function () use ($dispatchId, $brandId): ?Campaign {
            $lockedDispatch = CampaignDispatch::forBrand($brandId)
                ->whereKey($dispatchId)
                ->lockForUpdate()
                ->first();

            if (! $lockedDispatch || $lockedDispatch->status === DispatchStatus::Completed) {
                return null;
            }

            $campaign = Campaign::forBrand($brandId)
                ->whereKey($lockedDispatch->campaign_id)
                ->lockForUpdate()
                ->first();

            if (! $campaign || $campaign->status === CampaignStatus::Sent) {
                return null;
            }

            if ($campaign->status !== CampaignStatus::Approved || ! $campaign->approved_by || ! $campaign->approved_at) {
                $lockedDispatch->status = DispatchStatus::Failed;
                $lockedDispatch->error_message = 'Campaign is no longer approved for delivery.';
                $lockedDispatch->failed_at = now();
                $lockedDispatch->save();

                return null;
            }

            $currentRevision = $this->approvalService->computeRevision($campaign);
            if (! hash_equals($lockedDispatch->approved_revision, $currentRevision)) {
                $lockedDispatch->status = DispatchStatus::Failed;
                $lockedDispatch->error_message = 'Campaign content or recipients changed after approval.';
                $lockedDispatch->failed_at = now();
                $lockedDispatch->save();

                return null;
            }

            $lockedDispatch->status = DispatchStatus::Processing;
            $lockedDispatch->started_at ??= now();
            $lockedDispatch->save();

            return $campaign;
        });

        if (! $campaign) {
            $this->tenantContext->clear();

            return;
        }

        try {
            $now = now();

            CampaignRecipient::forBrand($brandId)
                ->where('campaign_id', $campaign->id)
                ->orderBy('participant_id')
                ->chunk(self::BATCH_SIZE, function ($recipients) use ($campaign, $brandId, $now): void {
                    $rows = [];
                    foreach ($recipients as $recipient) {
                        $rows[] = [
                            'campaign_id' => $campaign->id,
                            'participant_id' => $recipient->participant_id,
                            'delivered_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }

                    if ($rows !== []) {
                        // Atomic idempotent insert backed by unique(campaign_id, participant_id)
                        DB::table('campaign_deliveries')->insertOrIgnore($rows);
                    }

                    $deliveredSoFar = CampaignDelivery::forBrand($brandId)
                        ->where('campaign_id', $campaign->id)
                        ->count();

                    CampaignDispatch::forBrand($brandId)
                        ->where('campaign_id', $campaign->id)
                        ->update(['delivered_count' => $deliveredSoFar]);
                });

            // Finalize campaign as sent ONLY when all intended recipients have delivery records
            DB::transaction(function () use ($brandId, $campaign, $dispatchId): void {
                $lockedCampaign = Campaign::forBrand($brandId)
                    ->whereKey($campaign->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedDispatch = CampaignDispatch::forBrand($brandId)
                    ->whereKey($dispatchId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $totalRecipients = CampaignRecipient::forBrand($brandId)
                    ->where('campaign_id', $lockedCampaign->id)
                    ->count();

                $deliveredCount = CampaignDelivery::forBrand($brandId)
                    ->where('campaign_id', $lockedCampaign->id)
                    ->count();

                $lockedDispatch->total_recipients = $totalRecipients;
                $lockedDispatch->delivered_count = $deliveredCount;

                if ($totalRecipients > 0 && $deliveredCount >= $totalRecipients) {
                    $lockedDispatch->status = DispatchStatus::Completed;
                    $lockedDispatch->completed_at = now();
                    $lockedDispatch->error_message = null;
                    $lockedDispatch->save();

                    if ($lockedCampaign->status !== CampaignStatus::Sent) {
                        $lockedCampaign->status = CampaignStatus::Sent;
                        $lockedCampaign->sent_at = now();
                        $lockedCampaign->save();
                    }

                    $this->auditLogService->recordSafely(
                        brandId: $brandId,
                        adminId: $lockedDispatch->requested_by,
                        toolName: 'campaign_delivery_completed',
                        status: AuditLogStatus::Success,
                        source: AuditActionSource::BackgroundQueue,
                        arguments: ['dispatch_id' => $lockedDispatch->id, 'campaign_id' => $lockedCampaign->id],
                        result: [
                            'delivery_status' => 'completed',
                            'total_recipients' => $totalRecipients,
                            'delivered_count' => $deliveredCount,
                        ],
                        campaignId: $lockedCampaign->id,
                    );
                } else {
                    $lockedDispatch->save();
                }
            });
        } catch (Throwable $e) {
            $this->auditLogService->recordSafely(
                brandId: $brandId,
                adminId: $dispatch->requested_by,
                toolName: 'campaign_delivery_retry',
                status: AuditLogStatus::Failed,
                source: AuditActionSource::BackgroundQueue,
                arguments: ['dispatch_id' => $dispatchId, 'campaign_id' => $campaign->id],
                result: ['error' => 'Transient error during simulated delivery batch.'],
                campaignId: $campaign->id,
                errorCode: 'delivery_batch_failed',
            );

            throw $e;
        } finally {
            $this->tenantContext->clear();
        }
    }

    public function markDispatchFailed(int $dispatchId, string $safeError): void
    {
        $dispatch = CampaignDispatch::whereKey($dispatchId)->first();
        if (! $dispatch || $dispatch->status === DispatchStatus::Completed) {
            return;
        }

        $deliveredCount = CampaignDelivery::forBrand($dispatch->brand_id)
            ->where('campaign_id', $dispatch->campaign_id)
            ->count();

        $dispatch->status = DispatchStatus::Failed;
        $dispatch->delivered_count = $deliveredCount;
        $dispatch->error_message = $safeError;
        $dispatch->failed_at = now();
        $dispatch->save();

        $this->auditLogService->recordSafely(
            brandId: $dispatch->brand_id,
            adminId: $dispatch->requested_by,
            toolName: 'campaign_delivery_failed',
            status: AuditLogStatus::Failed,
            source: AuditActionSource::BackgroundQueue,
            arguments: ['dispatch_id' => $dispatch->id, 'campaign_id' => $dispatch->campaign_id],
            result: [
                'delivery_status' => 'failed',
                'delivered_count' => $deliveredCount,
                'total_recipients' => $dispatch->total_recipients,
            ],
            campaignId: $dispatch->campaign_id,
            errorCode: 'delivery_failed',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getDeliveryStatus(int $brandId, int $campaignId): array
    {
        $campaign = Campaign::forBrand($brandId)->whereKey($campaignId)->first();
        if (! $campaign) {
            return [
                'status' => 'error',
                'code' => 'campaign_not_found',
                'http_status' => 404,
                'message' => 'Campaign not found.',
            ];
        }

        $dispatch = CampaignDispatch::forBrand($brandId)->where('campaign_id', $campaign->id)->first();

        return [
            'status' => 'ok',
            'http_status' => 200,
            'delivery' => $this->buildDeliveryStatusPayload($brandId, $campaign, $dispatch),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildDeliveryStatusPayload(int $brandId, Campaign $campaign, ?CampaignDispatch $dispatch = null): array
    {
        $dispatch ??= CampaignDispatch::forBrand($brandId)->where('campaign_id', $campaign->id)->first();

        $totalRecipients = CampaignRecipient::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->count();

        $delivered = CampaignDelivery::forBrand($brandId)
            ->where('campaign_id', $campaign->id)
            ->count();

        $remaining = max(0, $totalRecipients - $delivered);
        $percentage = $totalRecipients > 0
            ? round(($delivered / $totalRecipients) * 100, 2)
            : 0.0;

        $deliveryStatus = match (true) {
            $dispatch !== null => $dispatch->status->value,
            $campaign->status === CampaignStatus::Sent => 'completed',
            default => 'not_requested',
        };

        return [
            'campaign_id' => $campaign->id,
            'campaign_name' => $campaign->name,
            'campaign_status' => $campaign->status->value,
            'delivery_status' => $deliveryStatus,
            'dispatch_id' => $dispatch?->id,
            'is_simulated' => true,
            'total_recipients' => $totalRecipients,
            'successful_simulated_deliveries' => $delivered,
            'remaining_recipients' => $remaining,
            'delivery_completion_percentage' => $percentage,
            'error_message' => $dispatch?->error_message,
            'queued_at' => $dispatch?->created_at?->toISOString(),
            'started_at' => $dispatch?->started_at?->toISOString(),
            'completed_at' => $dispatch?->completed_at?->toISOString(),
            'failed_at' => $dispatch?->failed_at?->toISOString(),
            'approved_at' => $campaign->approved_at?->toISOString(),
            'sent_at' => $campaign->sent_at?->toISOString(),
        ];
    }
}
