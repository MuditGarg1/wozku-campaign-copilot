<?php

namespace Tests\Feature;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\User;
use App\Services\AuditLogService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuditLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_audit_log_service_sanitizes_secrets_and_bounds_payload_size(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@technova.example')->firstOrFail();

        $service = app(AuditLogService::class);

        $manyFields = [];
        for ($i = 0; $i < 40; $i++) {
            $manyFields["field_{$i}"] = str_repeat('x', 280);
        }

        $log = $service->record(
            brandId: $admin->brand_id,
            adminId: $admin->id,
            toolName: 'search_participants',
            status: AuditLogStatus::Success,
            source: AuditActionSource::AiTool,
            arguments: [
                'password' => 'super-secret',
                'authorization' => 'Bearer abc123secret',
                'note' => 'key was gsk_abcdefghijklmnopqrstuvwxyz123456',
            ],
            result: $manyFields,
            durationMs: 42,
        );

        $this->assertSame('[REDACTED]', $log->arguments['password']);
        $this->assertSame('[REDACTED]', $log->arguments['authorization']);
        $this->assertStringContainsString('[REDACTED]', $log->arguments['note']);
        $this->assertStringNotContainsString('gsk_abcdefghijklmnopqrstuvwxyz123456', $log->arguments['note']);
        $this->assertTrue($log->result['_truncated'] ?? false);
    }

    public function test_audit_logs_api_is_tenant_isolated_filterable_and_read_only(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();

        $service = app(AuditLogService::class);
        $techLog = $service->record(
            brandId: $techAdmin->brand_id,
            adminId: $techAdmin->id,
            toolName: 'search_participants',
            status: AuditLogStatus::Success,
            source: AuditActionSource::AiTool,
            arguments: ['event_period' => 'last_week'],
            result: ['total' => 8],
        );
        $growthLog = $service->record(
            brandId: $growthAdmin->brand_id,
            adminId: $growthAdmin->id,
            toolName: 'get_campaign_stats',
            status: AuditLogStatus::Rejected,
            source: AuditActionSource::AdministratorAction,
            arguments: ['campaign_id' => 99],
            result: ['code' => 'unauthorized'],
        );

        // TechNova sees only TechNova logs
        $this->actingAs($techAdmin)
            ->getJson('/api/audit-logs?tool_name=search_participants&status=success&action_source=ai_tool')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $techLog->id);

        // Cross-brand detail returns 404
        $this->actingAs($techAdmin)
            ->getJson("/api/audit-logs/{$growthLog->id}")
            ->assertStatus(404);

        // Read-only: no PUT/PATCH/DELETE routes exist for audit logs
        $this->actingAs($techAdmin)
            ->patchJson("/api/audit-logs/{$techLog->id}", ['status' => 'failed'])
            ->assertStatus(405);

        $this->actingAs($techAdmin)
            ->deleteJson("/api/audit-logs/{$techLog->id}")
            ->assertStatus(405);
    }
}
