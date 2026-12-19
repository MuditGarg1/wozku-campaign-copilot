<?php

namespace App\Providers;

use App\Services\Agent\ToolRegistry;
use App\Services\Agent\Tools\CreateCampaignDraftTool;
use App\Services\Agent\Tools\GetCampaignDetailsTool;
use App\Services\Agent\Tools\GetCampaignStatsTool;
use App\Services\Agent\Tools\SearchParticipantsTool;
use App\Services\Agent\Tools\SendCampaignTool;
use App\Services\Agent\Tools\UpdateCampaignDraftTool;
use App\Services\Llm\GroqClient;
use App\Services\Llm\LlmClientInterface;
use App\Support\TenantContext;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(LlmClientInterface::class, GroqClient::class);

        $this->app->singleton(ToolRegistry::class, function ($app): ToolRegistry {
            return new ToolRegistry([
                $app->make(SearchParticipantsTool::class),
                $app->make(CreateCampaignDraftTool::class),
                $app->make(UpdateCampaignDraftTool::class),
                $app->make(GetCampaignDetailsTool::class),
                $app->make(GetCampaignStatsTool::class),
                $app->make(SendCampaignTool::class),
            ], $app->make(\App\Services\AuditLogService::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
