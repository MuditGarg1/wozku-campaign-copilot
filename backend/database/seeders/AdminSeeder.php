<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('DEMO_ADMIN_PASSWORD', 'CampaignCopilot!2026');

        $admins = [
            [
                'brand' => 'TechNova',
                'name' => 'Aarav Sharma',
                'email' => 'admin@technova.example',
            ],
            [
                'brand' => 'GrowthSphere',
                'name' => 'Priya Mehta',
                'email' => 'admin@growthsphere.example',
            ],
        ];

        foreach ($admins as $data) {
            $brand = Brand::where('name', $data['brand'])->firstOrFail();

            if (User::where('email', $data['email'])->exists()) {
                continue;
            }

            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($password),
            ]);
            $user->brand_id = $brand->id;
            $user->save();
        }
    }
}
