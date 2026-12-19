<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo database seeding is disabled in production environments.');
        }

        $this->call([
            BrandSeeder::class,
            AdminSeeder::class,
            ParticipantSeeder::class,
            EventSeeder::class,
            AttendanceSeeder::class,
            ReviewSeeder::class,
            CampaignSeeder::class,
        ]);
    }
}
