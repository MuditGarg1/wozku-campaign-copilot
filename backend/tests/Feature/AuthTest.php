<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\BrandSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function seedBrandsAndAdmins(): void
    {
        $this->seed([
            BrandSeeder::class,
            AdminSeeder::class,
        ]);
    }

    public function test_administrator_can_login_with_valid_credentials(): void
    {
        $this->seedBrandsAndAdmins();
        $password = (string) env('DEMO_ADMIN_PASSWORD', 'CampaignCopilot!2026');

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/login', [
                'email' => 'admin@technova.example',
                'password' => $password,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.email', 'admin@technova.example')
            ->assertJsonPath('data.name', 'Aarav Sharma')
            ->assertJsonPath('data.brand.name', 'TechNova')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');

        $this->assertAuthenticated();
    }

    public function test_login_ignores_client_supplied_brand_id(): void
    {
        $this->seedBrandsAndAdmins();
        $password = (string) env('DEMO_ADMIN_PASSWORD', 'CampaignCopilot!2026');
        $growthSphere = Brand::where('name', 'GrowthSphere')->firstOrFail();

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/login', [
                'email' => 'admin@technova.example',
                'password' => $password,
                'brand_id' => $growthSphere->id,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.brand.name', 'TechNova');
    }

    public function test_login_regenerates_session_id(): void
    {
        $this->seedBrandsAndAdmins();
        $password = (string) env('DEMO_ADMIN_PASSWORD', 'CampaignCopilot!2026');

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/health');

        $initialSessionId = session()->getId();

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/login', [
                'email' => 'admin@technova.example',
                'password' => $password,
            ])
            ->assertStatus(200);

        $this->assertNotSame($initialSessionId, session()->getId());
    }

    public function test_login_rejects_invalid_credentials_with_generic_error(): void
    {
        $this->seedBrandsAndAdmins();

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/login', [
                'email' => 'admin@technova.example',
                'password' => 'wrong-password',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');

        $this->assertGuest();
    }

    public function test_login_validates_missing_or_malformed_fields(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'not-an-email',
            'password' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_unauthenticated_access_to_protected_endpoints_is_rejected(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
        $this->postJson('/api/logout')->assertStatus(401);
    }

    public function test_authenticated_me_endpoint_returns_correct_brand_for_each_admin(): void
    {
        $this->seedBrandsAndAdmins();

        $techNovaAdmin = User::where('email', 'admin@technova.example')->firstOrFail();
        $growthSphereAdmin = User::where('email', 'admin@growthsphere.example')->firstOrFail();

        $this->actingAs($techNovaAdmin)
            ->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.brand.name', 'TechNova')
            ->assertJsonMissingPath('data.password');

        $this->actingAs($growthSphereAdmin)
            ->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.brand.name', 'GrowthSphere')
            ->assertJsonMissingPath('data.password');
    }

    public function test_logout_invalidates_session_and_rejects_subsequent_me_requests(): void
    {
        $this->seedBrandsAndAdmins();
        $password = (string) env('DEMO_ADMIN_PASSWORD', 'CampaignCopilot!2026');

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/login', [
                'email' => 'admin@technova.example',
                'password' => $password,
            ])
            ->assertStatus(200);

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJson(['message' => 'Logged out successfully.']);

        // Reset in-memory guard state as a fresh HTTP request would have
        $this->app['auth']->forgetGuards();

        $this->assertGuest('web');

        $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/me')
            ->assertStatus(401);
    }

    public function test_login_is_rate_limited_after_repeated_failures(): void
    {
        $brand = Brand::create(['name' => 'RateLimitBrand']);
        $user = new User([
            'name' => 'Rate Limit Admin',
            'email' => 'ratelimit@example.test',
            'password' => Hash::make('correct-password'),
        ]);
        $user->brand_id = $brand->id;
        $user->save();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'ratelimit@example.test',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/login', [
            'email' => 'ratelimit@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }
}
