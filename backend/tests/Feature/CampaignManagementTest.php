<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignRecipient;
use App\Models\Participant;
use App\Models\User;
use App\Services\CampaignService;
use App\Services\CampaignStatsService;
use App\Support\DateRangeHelper;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_draft_with_explicit_recipients_and_duplicate_removal(): void
    {
        Queue::fake();
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $recipients = Participant::forBrand($techNovaAdmin->brand_id)->take(3)->pluck('id')->all();

        $response = $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Q4 Developer Follow-up',
                'subject' => 'Share your thoughts',
                'message' => 'Thank you for participating.',
                'recipient_ids' => [$recipients[0], $recipients[1], $recipients[1], $recipients[2]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.recipients_count', 3)
            ->assertJsonPath('data.creator.id', $techNovaAdmin->id)
            ->assertJsonPath('meta.approval_required', true);

        $campaignId = $response->json('data.id');
        $this->assertSame(3, CampaignRecipient::where('campaign_id', $campaignId)->count());
        $this->assertSame(0, CampaignDelivery::where('campaign_id', $campaignId)->count());
        Queue::assertNothingPushed();
    }

    public function test_create_draft_using_participant_search_filters_beyond_first_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $week = DateRangeHelper::previousCalendarWeek();

        // 18 participants attended last week's TechNova webinar (> default 15 per_page)
        $response = $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'All Attendees Follow-up',
                'subject' => 'Webinar resources',
                'message' => 'Here are the slides from last week.',
                'recipient_filters' => [
                    'event_date_from' => $week['from'],
                    'event_date_to' => $week['to'],
                    'attendance_status' => 'attended',
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.recipients_count', 18);

        $this->assertSame(18, CampaignRecipient::where('campaign_id', $response->json('data.id'))->count());

        // 8 participants attended without reviewing
        $unreviewedResponse = $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Review Reminder',
                'subject' => 'Quick feedback request',
                'message' => 'Please share a short review of last week\'s webinar.',
                'recipient_filters' => [
                    'event_date_from' => $week['from'],
                    'event_date_to' => $week['to'],
                    'attendance_status' => 'attended',
                    'review_status' => 'not_reviewed',
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.recipients_count', 8);

        $this->assertSame(8, CampaignRecipient::where('campaign_id', $unreviewedResponse->json('data.id'))->count());
    }

    public function test_empty_invalid_and_cross_brand_recipients_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();
        $growthParticipant = Participant::forBrand($growthSphere)->firstOrFail();

        // Empty recipient_ids
        $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Empty Draft',
                'subject' => 'Sub',
                'message' => 'Body',
                'recipient_ids' => [],
            ])
            ->assertStatus(422);

        // Cross-brand recipient ID
        $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Cross Brand Draft',
                'subject' => 'Sub',
                'message' => 'Body',
                'recipient_ids' => [$growthParticipant->id],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_recipients');

        // Non-existent recipient ID
        $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Invalid Draft',
                'subject' => 'Sub',
                'message' => 'Body',
                'recipient_ids' => [999999],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_recipients');

        $this->assertSame(3, Campaign::forBrand($techNovaAdmin->brand_id)->count());
    }

    public function test_client_cannot_manipulate_brand_creator_status_or_approval_metadata(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $recipientIds = Participant::forBrand($techNovaAdmin->brand_id)->take(2)->pluck('id')->all();

        $response = $this->actingAs($techNovaAdmin)
            ->postJson('/api/campaigns', [
                'name' => 'Tamper Test',
                'subject' => 'Sub',
                'message' => 'Body',
                'recipient_ids' => $recipientIds,
                'brand_id' => $growthSphereAdmin->brand_id,
                'created_by' => $growthSphereAdmin->id,
                'status' => CampaignStatus::Approved->value,
                'approved_by' => $techNovaAdmin->id,
                'approved_at' => now()->toISOString(),
            ])
            ->assertStatus(201);

        $campaign = Campaign::findOrFail($response->json('data.id'));
        $this->assertSame($techNovaAdmin->brand_id, $campaign->brand_id);
        $this->assertSame($techNovaAdmin->id, $campaign->created_by);
        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        $this->assertNull($campaign->approved_by);
        $this->assertNull($campaign->approved_at);
        $this->assertNull($campaign->sent_at);
    }

    public function test_draft_can_be_updated_while_approved_and_sent_campaigns_are_rejected(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();

        $draft = Campaign::forBrand($techNovaAdmin->brand_id)->where('status', CampaignStatus::Draft)->firstOrFail();
        $approved = Campaign::forBrand($techNovaAdmin->brand_id)->where('status', CampaignStatus::Approved)->firstOrFail();
        $sent = Campaign::forBrand($techNovaAdmin->brand_id)->where('status', CampaignStatus::Sent)->firstOrFail();

        $newRecipients = Participant::forBrand($techNovaAdmin->brand_id)->skip(5)->take(2)->pluck('id')->all();

        $this->actingAs($techNovaAdmin)
            ->patchJson("/api/campaigns/{$draft->id}", [
                'name' => 'Updated Draft Name',
                'subject' => 'Updated Subject',
                'recipient_ids' => $newRecipients,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Draft Name')
            ->assertJsonPath('data.subject', 'Updated Subject')
            ->assertJsonPath('data.recipients_count', 2)
            ->assertJsonPath('data.status', 'draft');

        $this->actingAs($techNovaAdmin)
            ->patchJson("/api/campaigns/{$approved->id}", ['name' => 'Hack Approved'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'campaign_not_editable');

        $this->actingAs($techNovaAdmin)
            ->patchJson("/api/campaigns/{$sent->id}", ['name' => 'Hack Sent'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'campaign_not_editable');
    }

    public function test_cross_brand_campaign_update_and_stats_return_404(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthCampaign = Campaign::forBrand(Brand::where('name', 'GrowthSphere')->firstOrFail()->id)->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->patchJson("/api/campaigns/{$growthCampaign->id}", ['name' => 'Nope'])
            ->assertStatus(404);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/campaigns/{$growthCampaign->id}/stats")
            ->assertStatus(404);
    }

    public function test_seeded_latest_sent_campaign_statistics_for_both_brands(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $this->actingAs($techNovaAdmin)
            ->getJson('/api/campaigns/latest-sent/stats')
            ->assertStatus(200)
            ->assertJsonPath('data.campaign_name', 'Previous Webinar Feedback Request')
            ->assertJsonPath('data.campaign_status', 'sent')
            ->assertJsonPath('data.is_simulated', true)
            ->assertJsonPath('data.total_recipients', 12)
            ->assertJsonPath('data.successful_simulated_deliveries', 12)
            ->assertJsonPath('data.undelivered_recipients', 0)
            ->assertJsonPath('data.delivery_completion_percentage', 100);

        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $this->actingAs($growthSphereAdmin)
            ->getJson('/api/campaigns/latest-sent/stats')
            ->assertStatus(200)
            ->assertJsonPath('data.campaign_name', 'Previous Webinar Feedback Request')
            ->assertJsonPath('data.campaign_status', 'sent')
            ->assertJsonPath('data.is_simulated', true)
            ->assertJsonPath('data.total_recipients', 15)
            ->assertJsonPath('data.successful_simulated_deliveries', 15)
            ->assertJsonPath('data.undelivered_recipients', 0)
            ->assertJsonPath('data.delivery_completion_percentage', 100);
    }

    public function test_statistics_handle_zero_recipients_and_missing_sent_campaign_safely(): void
    {
        $brand = Brand::create(['name' => 'EmptyBrand']);
        $admin = new User(['name' => 'Empty Admin', 'email' => 'empty@brand.test', 'password' => 'secret123']);
        $admin->brand_id = $brand->id;
        $admin->save();

        $draft = new Campaign(['name' => 'Zero Draft', 'subject' => 'Sub', 'message' => 'Body']);
        $draft->brand_id = $brand->id;
        $draft->created_by = $admin->id;
        $draft->save();

        /** @var CampaignStatsService $statsService */
        $statsService = app(CampaignStatsService::class);

        $zeroStats = $statsService->getStats($brand->id, $draft->id);
        $this->assertSame('ok', $zeroStats['status']);
        $this->assertSame(0, $zeroStats['stats']['total_recipients']);
        $this->assertSame(0.0, $zeroStats['stats']['delivery_completion_percentage']);

        $this->actingAs($admin)
            ->getJson('/api/campaigns/latest-sent/stats')
            ->assertStatus(404)
            ->assertJsonPath('code', 'campaign_not_found');
    }

    public function test_atomic_rollback_when_recipient_persistence_fails(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $participantId = Participant::forBrand($techNovaAdmin->brand_id)->firstOrFail()->id;
        $initialCount = Campaign::forBrand($techNovaAdmin->brand_id)->count();

        // Force a SQL failure during recipient insertion via event listener
        CampaignRecipient::creating(function (): void {
            throw new \RuntimeException('Simulated DB failure');
        });

        try {
            /** @var CampaignService $service */
            $service = app(CampaignService::class);
            $this->expectException(\RuntimeException::class);

            $service->createDraft($techNovaAdmin->brand_id, $techNovaAdmin, [
                'name' => 'Rollback Campaign',
                'subject' => 'Sub',
                'message' => 'Body',
                'recipient_ids' => [$participantId],
            ]);
        } finally {
            CampaignRecipient::flushEventListeners();
            $this->assertSame($initialCount, Campaign::forBrand($techNovaAdmin->brand_id)->count());
        }
    }
}
