<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\Event;
use App\Models\Participant;
use App\Models\User;
use App\Support\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Tests\TestCase;

class MultiTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_tenant_protected_endpoints(): void
    {
        $this->getJson('/api/participants')->assertStatus(401);
        $this->getJson('/api/participants/1')->assertStatus(401);
        $this->getJson('/api/events')->assertStatus(401);
        $this->getJson('/api/events/1')->assertStatus(401);
        $this->getJson('/api/campaigns')->assertStatus(401);
        $this->getJson('/api/campaigns/1')->assertStatus(401);
    }

    public function test_technova_and_growthsphere_admins_see_only_their_own_participants_and_pagination_totals(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();

        $techNovaRes = $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?per_page=10')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 25);

        $techNovaEmails = collect($techNovaRes->json('data'))->pluck('email');
        $this->assertTrue($techNovaEmails->every(fn ($email) => str_ends_with($email, '@technova-member.example')));

        $growthSphereRes = $this->actingAs($growthSphereAdmin)
            ->getJson('/api/participants?per_page=10')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 25);

        $growthSphereEmails = collect($growthSphereRes->json('data'))->pluck('email');
        $this->assertTrue($growthSphereEmails->every(fn ($email) => str_ends_with($email, '@growthsphere-member.example')));
    }

    public function test_cross_brand_participant_event_and_campaign_detail_requests_return_404(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $growthParticipant = Participant::forBrand($growthSphere)->firstOrFail();
        $growthEvent = Event::forBrand($growthSphere)->firstOrFail();
        $growthCampaign = Campaign::forBrand($growthSphere)->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants/{$growthParticipant->id}")
            ->assertStatus(404);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/events/{$growthEvent->id}")
            ->assertStatus(404);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/campaigns/{$growthCampaign->id}")
            ->assertStatus(404);
    }

    public function test_campaign_lists_contain_only_authenticated_brand_campaigns(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $techNova = Brand::where('name', 'TechNova')->firstOrFail();
        $expectedIds = Campaign::forBrand($techNova)->pluck('id')->sort()->values()->all();

        $response = $this->actingAs($techNovaAdmin)
            ->getJson('/api/campaigns')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 3);

        $returnedIds = collect($response->json('data'))->pluck('id')->sort()->values()->all();
        $this->assertSame($expectedIds, $returnedIds);
    }

    public function test_client_supplied_brand_id_in_query_or_headers_does_not_change_tenant_scope(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();
        $growthParticipant = Participant::forBrand($growthSphere)->firstOrFail();

        $listResponse = $this->actingAs($techNovaAdmin)
            ->withHeaders(['X-Brand-Id' => (string) $growthSphere->id])
            ->getJson("/api/participants?brand_id={$growthSphere->id}")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 25);

        $emails = collect($listResponse->json('data'))->pluck('email');
        $this->assertTrue($emails->every(fn ($email) => str_ends_with($email, '@technova-member.example')));

        $this->actingAs($techNovaAdmin)
            ->withHeaders(['X-Brand-Id' => (string) $growthSphere->id])
            ->getJson("/api/participants/{$growthParticipant->id}?brand_id={$growthSphere->id}")
            ->assertStatus(404);
    }

    public function test_authorization_policies_reject_cross_brand_update_and_delete_operations(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $techNova = Brand::where('name', 'TechNova')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $ownParticipant = Participant::forBrand($techNova)->firstOrFail();
        $otherParticipant = Participant::forBrand($growthSphere)->firstOrFail();
        $otherEvent = Event::forBrand($growthSphere)->firstOrFail();
        $otherCampaign = Campaign::forBrand($growthSphere)->firstOrFail();

        $this->assertTrue(Gate::forUser($techNovaAdmin)->allows('update', $ownParticipant));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('update', $otherParticipant));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('delete', $otherParticipant));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('update', $otherEvent));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('delete', $otherEvent));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('update', $otherCampaign));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('delete', $otherCampaign));
    }

    public function test_audit_log_policy_prevents_cross_brand_access_and_modifications(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $techNova = Brand::where('name', 'TechNova')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $ownLog = new AuditLog([
            'tool_name' => 'search_participants',
            'arguments' => ['attended' => true],
            'result' => ['count' => 8],
            'status' => AuditLogStatus::Success,
        ]);
        $ownLog->brand_id = $techNova->id;
        $ownLog->admin_id = $techNovaAdmin->id;
        $ownLog->save();

        $otherLog = new AuditLog([
            'tool_name' => 'search_participants',
            'arguments' => ['attended' => true],
            'result' => ['count' => 8],
            'status' => AuditLogStatus::Success,
        ]);
        $otherLog->brand_id = $growthSphere->id;
        $otherLog->admin_id = $growthSphereAdmin->id;
        $otherLog->save();

        $this->assertTrue(Gate::forUser($techNovaAdmin)->allows('view', $ownLog));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('view', $otherLog));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('create', AuditLog::class));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('update', $ownLog));
        $this->assertFalse(Gate::forUser($techNovaAdmin)->allows('delete', $ownLog));
    }

    public function test_tenant_context_fails_safely_when_no_valid_tenant_exists(): void
    {
        $context = new TenantContext();

        $this->assertFalse($context->hasTenant());

        $this->expectException(RuntimeException::class);
        $context->brandId();
    }
}
