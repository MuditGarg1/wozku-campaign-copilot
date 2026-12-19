<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Event;
use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            'TechNova' => [
                'Building Scalable Web Applications' => 10,
                'Introduction to Generative AI' => 9,
            ],
            'GrowthSphere' => [
                'Digital Marketing Essentials' => 12,
                'Customer Engagement Strategies' => 8,
            ],
        ];

        foreach ($configs as $brandName => $eventReviewCounts) {
            $brand = Brand::where('name', $brandName)->firstOrFail();

            foreach ($eventReviewCounts as $eventTitle => $reviewCount) {
                $event = Event::where('brand_id', $brand->id)
                    ->where('title', $eventTitle)
                    ->firstOrFail();

                $attendees = Attendance::where('brand_id', $brand->id)
                    ->where('event_id', $event->id)
                    ->where('attended', true)
                    ->orderBy('participant_id')
                    ->take($reviewCount)
                    ->get();

                $reviewDate = Carbon::parse($event->date, 'UTC')->addDays(2)->toDateString();

                foreach ($attendees as $attendance) {
                    $exists = Review::where('participant_id', $attendance->participant_id)
                        ->where('event_id', $event->id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $review = new Review([
                        'participant_id' => $attendance->participant_id,
                        'event_id' => $event->id,
                        'date' => $reviewDate,
                    ]);
                    $review->brand_id = $brand->id;
                    $review->save();
                }
            }
        }
    }
}
