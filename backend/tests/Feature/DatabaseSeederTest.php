<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Campaign;
use App\Models\CampaignDelivery;
use App\Models\CampaignRecipient;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Review;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_brands_and_administrators_are_seeded(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Brand::count());
        $this->assertSame(2, User::count());

        $techNova = Brand::where('name', 'TechNova')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $this->assertSame('admin@technova.example', $techNova->users()->firstOrFail()->email);
        $this->assertSame('admin@growthsphere.example', $growthSphere->users()->firstOrFail()->email);
    }

    public function test_each_brand_has_25_participants_and_one_previous_week_webinar(): void
    {
        $this->seed(DatabaseSeeder::class);

        $prevWeekStart = Carbon::now('UTC')->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
        $prevWeekEnd = Carbon::now('UTC')->subWeek()->endOfWeek(Carbon::SUNDAY)->toDateString();

        foreach (['TechNova', 'GrowthSphere'] as $brandName) {
            $brand = Brand::where('name', $brandName)->firstOrFail();

            $this->assertSame(25, Participant::where('brand_id', $brand->id)->count());
            $this->assertSame(3, Event::where('brand_id', $brand->id)->count());

            $previousWeekEvents = Event::where('brand_id', $brand->id)
                ->whereBetween('date', [$prevWeekStart, $prevWeekEnd])
                ->count();

            $this->assertSame(1, $previousWeekEvents);
        }
    }

    public function test_previous_week_webinar_attendance_and_review_counts_match_demonstration_scenarios(): void
    {
        $this->seed(DatabaseSeeder::class);

        $techNova = Brand::where('name', 'TechNova')->firstOrFail();
        $techNovaWebinar = Event::where('brand_id', $techNova->id)
            ->where('title', 'Building Scalable Web Applications')
            ->firstOrFail();

        $this->assertSame(25, Attendance::where('event_id', $techNovaWebinar->id)->count());
        $this->assertSame(18, Attendance::where('event_id', $techNovaWebinar->id)->where('attended', true)->count());
        $this->assertSame(7, Attendance::where('event_id', $techNovaWebinar->id)->where('attended', false)->count());
        $this->assertSame(10, Review::where('event_id', $techNovaWebinar->id)->count());

        $techNovaUnreviewedAttendees = Attendance::where('event_id', $techNovaWebinar->id)
            ->where('attended', true)
            ->whereNotIn('participant_id', Review::where('event_id', $techNovaWebinar->id)->select('participant_id'))
            ->count();
        $this->assertSame(8, $techNovaUnreviewedAttendees);

        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();
        $growthSphereWebinar = Event::where('brand_id', $growthSphere->id)
            ->where('title', 'Digital Marketing Essentials')
            ->firstOrFail();

        $this->assertSame(25, Attendance::where('event_id', $growthSphereWebinar->id)->count());
        $this->assertSame(20, Attendance::where('event_id', $growthSphereWebinar->id)->where('attended', true)->count());
        $this->assertSame(5, Attendance::where('event_id', $growthSphereWebinar->id)->where('attended', false)->count());
        $this->assertSame(12, Review::where('event_id', $growthSphereWebinar->id)->count());

        $growthSphereUnreviewedAttendees = Attendance::where('event_id', $growthSphereWebinar->id)
            ->where('attended', true)
            ->whereNotIn('participant_id', Review::where('event_id', $growthSphereWebinar->id)->select('participant_id'))
            ->count();
        $this->assertSame(8, $growthSphereUnreviewedAttendees);
    }

    public function test_future_events_have_no_attendance_or_review_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $today = Carbon::now('UTC')->toDateString();
        $futureEvents = Event::where('date', '>', $today)->get();

        $this->assertCount(2, $futureEvents);

        foreach ($futureEvents as $event) {
            $this->assertSame(0, Attendance::where('event_id', $event->id)->count());
            $this->assertSame(0, Review::where('event_id', $event->id)->count());
        }
    }

    public function test_campaigns_recipients_and_deliveries_match_lifecycle_and_brand_isolation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $expectedSentCounts = [
            'TechNova' => 12,
            'GrowthSphere' => 15,
        ];

        foreach ($expectedSentCounts as $brandName => $sentCount) {
            $brand = Brand::where('name', $brandName)->firstOrFail();

            $sent = Campaign::where('brand_id', $brand->id)
                ->where('status', CampaignStatus::Sent)
                ->firstOrFail();
            $this->assertSame('Previous Webinar Feedback Request', $sent->name);
            $this->assertNotNull($sent->approved_by);
            $this->assertNotNull($sent->approved_at);
            $this->assertNotNull($sent->sent_at);
            $this->assertSame($sentCount, $sent->campaignRecipients()->count());
            $this->assertSame($sentCount, $sent->campaignDeliveries()->count());

            $draft = Campaign::where('brand_id', $brand->id)
                ->where('status', CampaignStatus::Draft)
                ->firstOrFail();
            $this->assertSame('Upcoming Webinar Invitation', $draft->name);
            $this->assertNull($draft->approved_by);
            $this->assertNull($draft->approved_at);
            $this->assertNull($draft->sent_at);
            $this->assertSame(5, $draft->campaignRecipients()->count());
            $this->assertSame(0, $draft->campaignDeliveries()->count());

            $approved = Campaign::where('brand_id', $brand->id)
                ->where('status', CampaignStatus::Approved)
                ->firstOrFail();
            $this->assertSame('Community Engagement Follow-up', $approved->name);
            $this->assertNotNull($approved->approved_by);
            $this->assertNotNull($approved->approved_at);
            $this->assertNull($approved->sent_at);
            $this->assertSame(6, $approved->campaignRecipients()->count());
            $this->assertSame(0, $approved->campaignDeliveries()->count());
        }

        // Verify zero cross-brand recipients
        $crossBrandRecipients = CampaignRecipient::query()
            ->join('campaigns', 'campaign_recipients.campaign_id', '=', 'campaigns.id')
            ->join('participants', 'campaign_recipients.participant_id', '=', 'participants.id')
            ->whereColumn('campaigns.brand_id', '!=', 'participants.brand_id')
            ->count();
        $this->assertSame(0, $crossBrandRecipients);
    }

    public function test_rerunning_seeders_is_idempotent_and_creates_no_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, Brand::count());
        $this->assertSame(2, User::count());
        $this->assertSame(50, Participant::count());
        $this->assertSame(6, Event::count());
        $this->assertSame(100, Attendance::count());
        $this->assertSame(39, Review::count());
        $this->assertSame(6, Campaign::count());
        $this->assertSame(49, CampaignRecipient::count());
        $this->assertSame(27, CampaignDelivery::count());
    }
}
