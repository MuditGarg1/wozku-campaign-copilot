<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        $now = Carbon::now('UTC');

        $previousWeekDate = $now->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->addDays(2)->toDateString();
        $threeWeeksAgoDate = $now->copy()->subWeeks(3)->startOfWeek(Carbon::MONDAY)->addDays(3)->toDateString();
        $futureDate = $now->copy()->addWeeks(2)->startOfWeek(Carbon::MONDAY)->addDays(2)->toDateString();

        $eventsByBrand = [
            'TechNova' => [
                ['title' => 'Building Scalable Web Applications', 'date' => $previousWeekDate],
                ['title' => 'Introduction to Generative AI', 'date' => $threeWeeksAgoDate],
                ['title' => 'Modern Backend Development', 'date' => $futureDate],
            ],
            'GrowthSphere' => [
                ['title' => 'Digital Marketing Essentials', 'date' => $previousWeekDate],
                ['title' => 'Customer Engagement Strategies', 'date' => $threeWeeksAgoDate],
                ['title' => 'Building Successful Brand Communities', 'date' => $futureDate],
            ],
        ];

        foreach ($eventsByBrand as $brandName => $events) {
            $brand = Brand::where('name', $brandName)->firstOrFail();

            foreach ($events as $data) {
                $exists = Event::where('brand_id', $brand->id)
                    ->where('title', $data['title'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $event = new Event([
                    'title' => $data['title'],
                    'date' => $data['date'],
                ]);
                $event->brand_id = $brand->id;
                $event->save();
            }
        }
    }
}
