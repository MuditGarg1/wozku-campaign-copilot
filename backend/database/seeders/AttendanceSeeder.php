<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Event;
use App\Models\Participant;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            'TechNova' => [
                'Building Scalable Web Applications' => 18,
                'Introduction to Generative AI' => 16,
            ],
            'GrowthSphere' => [
                'Digital Marketing Essentials' => 20,
                'Customer Engagement Strategies' => 14,
            ],
        ];

        foreach ($configs as $brandName => $eventCounts) {
            $brand = Brand::where('name', $brandName)->firstOrFail();
            $participants = Participant::where('brand_id', $brand->id)
                ->orderBy('id')
                ->get();

            foreach ($eventCounts as $eventTitle => $attendedCount) {
                $event = Event::where('brand_id', $brand->id)
                    ->where('title', $eventTitle)
                    ->firstOrFail();

                foreach ($participants as $index => $participant) {
                    $exists = Attendance::where('participant_id', $participant->id)
                        ->where('event_id', $event->id)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $attendance = new Attendance([
                        'participant_id' => $participant->id,
                        'event_id' => $event->id,
                        'attended' => $index < $attendedCount,
                    ]);
                    $attendance->brand_id = $brand->id;
                    $attendance->save();
                }
            }
        }
    }
}
