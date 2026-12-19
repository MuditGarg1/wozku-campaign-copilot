<?php

namespace App\Jobs;

use App\Services\CampaignDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendCampaignJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $dispatchId,
    ) {
    }

    public function handle(CampaignDeliveryService $deliveryService): void
    {
        $deliveryService->processDispatch($this->dispatchId);
    }

    public function failed(?Throwable $exception): void
    {
        app(CampaignDeliveryService::class)->markDispatchFailed(
            $this->dispatchId,
            'Simulated delivery encountered an unexpected error and could not complete.',
        );
    }
}
