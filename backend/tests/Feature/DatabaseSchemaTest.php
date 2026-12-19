<?php

namespace Tests\Feature;

use App\Enums\AuditLogStatus;
use App\Enums\CampaignStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignRecipient;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function createBrandAdmin(Brand $brand, string $email): User
    {
        $user = new User([
            'name' => 'Admin User',
            'email' => $email,
            'password' => Hash::make('password123'),
        ]);
        $user->brand_id = $brand->id;
        $user->save();

        return $user;
    }

    private function createParticipant(Brand $brand, string $email): Participant
    {
        $participant = new Participant([
            'name' => 'Jane Doe',
            'email' => $email,
            'notes' => 'Interested in webinars',
        ]);
        $participant->brand_id = $brand->id;
        $participant->save();

        return $participant;
    }

    private function createEvent(Brand $brand, string $title): Event
    {
        $event = new Event([
            'title' => $title,
            'date' => '2026-12-10',
        ]);
        $event->brand_id = $brand->id;
        $event->save();

        return $event;
    }

    private function createCampaign(Brand $brand, User $creator): Campaign
    {
        $campaign = new Campaign([
            'name' => 'Webinar Follow-up',
            'subject' => 'Thanks for attending',
            'message' => 'We would love your feedback.',
        ]);
        $campaign->brand_id = $brand->id;
        $campaign->created_by = $creator->id;
        $campaign->save();

        return $campaign;
    }

    public function test_brand_and_administrator_relationships(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $admin = $this->createBrandAdmin($brand, 'admin@acme.test');

        $this->assertTrue($brand->users->contains($admin));
        $this->assertSame($brand->id, $admin->brand->id);
    }

    public function test_participant_and_event_relationships(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $event = $this->createEvent($brand, 'Q4 Product Webinar');

        $attendance = new Attendance([
            'participant_id' => $participant->id,
            'event_id' => $event->id,
            'attended' => true,
        ]);
        $attendance->brand_id = $brand->id;
        $attendance->save();

        $review = new Review([
            'participant_id' => $participant->id,
            'event_id' => $event->id,
            'date' => '2026-12-11',
        ]);
        $review->brand_id = $brand->id;
        $review->save();

        $this->assertTrue($participant->attendances->first()->attended);
        $this->assertSame($event->id, $participant->reviews->first()->event->id);
        $this->assertSame($participant->id, $event->attendances->first()->participant->id);
        $this->assertSame($participant->id, $event->reviews->first()->participant->id);
    }

    public function test_campaign_and_recipient_relationships_and_default_status(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $admin = $this->createBrandAdmin($brand, 'admin@acme.test');
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $campaign = $this->createCampaign($brand, $admin);

        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        $this->assertSame($admin->id, $campaign->creator->id);
        $this->assertNull($campaign->approver);

        $recipient = new CampaignRecipient([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
        ]);
        $recipient->brand_id = $brand->id;
        $recipient->save();

        $delivery = CampaignDelivery::create([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
            'delivered_at' => now(),
        ]);

        $audit = new AuditLog([
            'tool_name' => 'search_participants',
            'arguments' => ['attended' => true],
            'result' => ['count' => 1],
            'status' => AuditLogStatus::Success,
        ]);
        $audit->brand_id = $brand->id;
        $audit->admin_id = $admin->id;
        $audit->save();

        $this->assertTrue($campaign->participants->contains($participant));
        $this->assertTrue($participant->campaigns->contains($campaign));
        $this->assertTrue($campaign->campaignDeliveries->contains($delivery));
        $this->assertTrue($brand->auditLogs->contains($audit));
        $this->assertSame($admin->id, $audit->administrator->id);
    }

    public function test_duplicate_attendance_is_rejected(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $event = $this->createEvent($brand, 'Webinar 1');

        $first = new Attendance([
            'participant_id' => $participant->id,
            'event_id' => $event->id,
            'attended' => true,
        ]);
        $first->brand_id = $brand->id;
        $first->save();

        $this->expectException(QueryException::class);

        $duplicate = new Attendance([
            'participant_id' => $participant->id,
            'event_id' => $event->id,
            'attended' => false,
        ]);
        $duplicate->brand_id = $brand->id;
        $duplicate->save();
    }

    public function test_duplicate_campaign_recipient_is_rejected(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $admin = $this->createBrandAdmin($brand, 'admin@acme.test');
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $campaign = $this->createCampaign($brand, $admin);

        $first = new CampaignRecipient([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
        ]);
        $first->brand_id = $brand->id;
        $first->save();

        $this->expectException(QueryException::class);

        $duplicate = new CampaignRecipient([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
        ]);
        $duplicate->brand_id = $brand->id;
        $duplicate->save();
    }

    public function test_duplicate_campaign_delivery_is_rejected(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $admin = $this->createBrandAdmin($brand, 'admin@acme.test');
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $campaign = $this->createCampaign($brand, $admin);

        $recipient = new CampaignRecipient([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
        ]);
        $recipient->brand_id = $brand->id;
        $recipient->save();

        CampaignDelivery::create([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
            'delivered_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        CampaignDelivery::create([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
            'delivered_at' => now(),
        ]);
    }

    public function test_cross_brand_attendance_is_rejected_by_database(): void
    {
        $brandA = Brand::create(['name' => 'Brand A']);
        $brandB = Brand::create(['name' => 'Brand B']);

        $participantA = $this->createParticipant($brandA, 'p@a.test');
        $eventB = $this->createEvent($brandB, 'Brand B Event');

        $this->expectException(QueryException::class);

        $attendance = new Attendance([
            'participant_id' => $participantA->id,
            'event_id' => $eventB->id,
            'attended' => true,
        ]);
        $attendance->brand_id = $brandA->id;
        $attendance->save();
    }

    public function test_cross_brand_campaign_recipient_is_rejected_by_database(): void
    {
        $brandA = Brand::create(['name' => 'Brand A']);
        $brandB = Brand::create(['name' => 'Brand B']);

        $adminA = $this->createBrandAdmin($brandA, 'admin@a.test');
        $campaignA = $this->createCampaign($brandA, $adminA);
        $participantB = $this->createParticipant($brandB, 'p@b.test');

        $this->expectException(QueryException::class);

        $recipient = new CampaignRecipient([
            'campaign_id' => $campaignA->id,
            'participant_id' => $participantB->id,
        ]);
        $recipient->brand_id = $brandA->id;
        $recipient->save();
    }

    public function test_delivery_for_non_recipient_is_rejected_by_database(): void
    {
        $brand = Brand::create(['name' => 'Acme Corp']);
        $admin = $this->createBrandAdmin($brand, 'admin@acme.test');
        $participant = $this->createParticipant($brand, 'jane@example.test');
        $campaign = $this->createCampaign($brand, $admin);

        $this->expectException(QueryException::class);

        CampaignDelivery::create([
            'campaign_id' => $campaign->id,
            'participant_id' => $participant->id,
            'delivered_at' => now(),
        ]);
    }

    public function test_sensitive_attributes_are_not_mass_assignable(): void
    {
        $campaign = new Campaign([
            'name' => 'Test',
            'subject' => 'Sub',
            'message' => 'Body',
            'brand_id' => 999,
            'created_by' => 999,
            'status' => CampaignStatus::Approved->value,
            'approved_by' => 999,
            'approved_at' => now(),
            'sent_at' => now(),
        ]);

        $this->assertNull($campaign->brand_id);
        $this->assertNull($campaign->created_by);
        $this->assertSame(CampaignStatus::Draft, $campaign->status);
        $this->assertNull($campaign->approved_by);
        $this->assertNull($campaign->approved_at);
        $this->assertNull($campaign->sent_at);
    }
}
