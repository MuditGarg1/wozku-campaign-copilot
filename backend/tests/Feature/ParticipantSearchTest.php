<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Event;
use App\Models\Participant;
use App\Models\Review;
use App\Models\User;
use App\Services\ParticipantSearchService;
use App\Support\DateRangeHelper;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParticipantSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_search_by_participant_name_and_email(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?search=Rohan')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.email', 'rohan.kulkarni@technova-member.example');

        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?search=ananya.iyer%40technova-member.example')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Ananya Iyer');
    }

    public function test_search_by_event_id_title_and_date_range(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $webinar = Event::forBrand($techNovaAdmin->brand_id)
            ->where('title', 'Building Scalable Web Applications')
            ->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_id={$webinar->id}")
            ->assertStatus(200)
            ->assertJsonPath('resolved_event.id', $webinar->id)
            ->assertJsonPath('meta.total', 25);

        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?event_title=Scalable%20Web')
            ->assertStatus(200)
            ->assertJsonPath('resolved_event.id', $webinar->id)
            ->assertJsonPath('meta.total', 25);

        $week = DateRangeHelper::previousCalendarWeek();
        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}")
            ->assertStatus(200)
            ->assertJsonPath('resolved_event.id', $webinar->id)
            ->assertJsonPath('meta.total', 25);
    }

    public function test_previous_calendar_week_helper_across_month_and_year_boundaries(): void
    {
        // Monday Jan 5, 2026 -> previous week is Mon Dec 29, 2025 to Sun Jan 4, 2026
        Carbon::setTestNow(Carbon::create(2026, 1, 5, 10, 0, 0, 'UTC'));

        $week = DateRangeHelper::previousCalendarWeek();

        $this->assertSame('2025-12-29', $week['from']);
        $this->assertSame('2026-01-04', $week['to']);
    }

    public function test_seeded_attendance_and_review_counts_for_both_brands(): void
    {
        $this->seed(DatabaseSeeder::class);
        $week = DateRangeHelper::previousCalendarWeek();

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=attended")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 18);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=not_attended")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 7);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&review_status=reviewed")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 10);

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=attended&review_status=not_reviewed")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 8);

        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();
        $this->actingAs($growthSphereAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=attended")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 20);

        $this->actingAs($growthSphereAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=not_attended")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 5);

        $this->actingAs($growthSphereAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&review_status=reviewed")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 12);

        $this->actingAs($growthSphereAdmin)
            ->getJson("/api/participants?event_date_from={$week['from']}&event_date_to={$week['to']}&attendance_status=attended&review_status=not_reviewed")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 8);
    }

    public function test_reviews_from_unrelated_events_and_missing_attendance_do_not_leak(): void
    {
        $brand = Brand::create(['name' => 'IsolationBrand']);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@iso.test', 'password' => 'secret123']);
        $admin->brand_id = $brand->id;
        $admin->save();

        $p1 = new Participant(['name' => 'Alice', 'email' => 'alice@iso.test']);
        $p1->brand_id = $brand->id;
        $p1->save();

        $p2 = new Participant(['name' => 'Bob', 'email' => 'bob@iso.test']);
        $p2->brand_id = $brand->id;
        $p2->save();

        $eventA = new Event(['title' => 'Event Alpha', 'date' => '2026-12-01']);
        $eventA->brand_id = $brand->id;
        $eventA->save();

        $eventB = new Event(['title' => 'Event Beta', 'date' => '2026-12-08']);
        $eventB->brand_id = $brand->id;
        $eventB->save();

        // Alice attended Event A and reviewed Event B only; Bob has NO attendance record for Event A
        $att = new Attendance(['participant_id' => $p1->id, 'event_id' => $eventA->id, 'attended' => true]);
        $att->brand_id = $brand->id;
        $att->save();

        $rev = new Review(['participant_id' => $p1->id, 'event_id' => $eventB->id, 'date' => '2026-12-09']);
        $rev->brand_id = $brand->id;
        $rev->save();

        // Alice attended Event A and has NOT reviewed Event A -> 1 result
        $this->actingAs($admin)
            ->getJson("/api/participants?event_id={$eventA->id}&attendance_status=attended&review_status=not_reviewed")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $p1->id);

        // Bob has missing attendance for Event A -> must NOT appear as confirmed not_attended
        $this->actingAs($admin)
            ->getJson("/api/participants?event_id={$eventA->id}&attendance_status=not_attended")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 0);
    }

    public function test_ambiguous_event_titles_return_clarification_options(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();

        // Matches "Building Scalable Web Applications" and "Modern Backend Development" (both contain "Development" or "e")
        $response = $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?event_title=a')
            ->assertStatus(422)
            ->assertJsonPath('code', 'AMBIGUOUS_EVENT');

        $this->assertGreaterThan(1, count($response->json('candidates')));
    }

    public function test_invalid_and_cross_brand_event_ids_and_invalid_dates_are_rejected_safely(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();
        $growthEvent = Event::forBrand($growthSphere)->firstOrFail();

        // Cross-brand event ID returns 404 EVENT_NOT_FOUND
        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?event_id={$growthEvent->id}")
            ->assertStatus(404)
            ->assertJsonPath('code', 'EVENT_NOT_FOUND');

        // Non-existent event ID returns 404 EVENT_NOT_FOUND
        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?event_id=999999')
            ->assertStatus(404)
            ->assertJsonPath('code', 'EVENT_NOT_FOUND');

        // Invalid date range (from > to) returns 422
        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?event_date_from=2026-12-15&event_date_to=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['event_date_to']);

        // Attendance filter without event returns 422
        $this->actingAs($techNovaAdmin)
            ->getJson('/api/participants?attendance_status=attended')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['event_id']);
    }

    public function test_client_brand_id_cannot_override_search_and_internal_selection_is_unpaginated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->getJson("/api/participants?brand_id={$growthSphere->id}&per_page=5")
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 25)
            ->assertJsonCount(5, 'data');

        /** @var ParticipantSearchService $service */
        $service = app(ParticipantSearchService::class);
        $week = DateRangeHelper::previousCalendarWeek();

        $internal = $service->searchMatchingRecipients($techNovaAdmin->brand_id, [
            'event_date_from' => $week['from'],
            'event_date_to' => $week['to'],
            'attendance_status' => 'attended',
            'per_page' => 2, // Must not truncate internal recipient selection
        ]);

        $this->assertSame('ok', $internal['status']);
        $this->assertSame(18, $internal['total']);
        $this->assertCount(18, $internal['participant_ids']);
    }
}
