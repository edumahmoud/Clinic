<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A centre sorts its own services, and a patient browses by that sorting.
 *
 * The categories belong to the clinic, not to the platform: it names them, orders them
 * and adds one without a release. What the API adds on top is the count, because an
 * empty category is drawn differently from one with services in it.
 */
final class ServiceCategoriesTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_marketplace_lists_the_categories_with_their_service_counts(): void
    {
        $provider = $this->makeProvider();
        $service = $this->makeService($provider);
        $category = $this->category($provider, 'تقويم', 3);

        DB::table('provider_services')->where('id', $service)->update(['category_id' => $category]);

        $this->authenticate($this->makeUser());

        $this->getJson("/api/v1/marketplace/providers/{$provider}/categories")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'تقويم')
            ->assertJsonPath('data.0.services_count', 1);
    }

    public function test_a_service_carries_the_name_of_its_category(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $branch, $doctor, $service);

        $category = $this->category($provider, 'جراحة', 2);
        DB::table('provider_services')->where('id', $service)->update(['category_id' => $category]);

        $this->authenticate($this->makeUser());

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")
            ->assertOk()
            ->assertJsonPath('services.0.category', 'جراحة')
            ->assertJsonPath('services.0.category_id', $category);
    }

    public function test_the_centre_adds_a_category_without_a_release(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);
        $this->makeCapabilityGrant($provider, $membership, 'staff');

        $this->authenticate($user);

        $this->postJson("/api/v1/providers/{$provider}/service-categories", [
            'name' => 'زراعة',
            'sort_order' => 7,
        ])->assertCreated();

        $this->assertSame(
            'زراعة',
            (string) DB::table('service_categories')->where('provider_id', $provider)->where('sort_order', 7)->value('name')
        );

        $this->getJson("/api/v1/providers/{$provider}/service-categories")
            ->assertOk()
            ->assertJsonPath('data.0.name', 'زراعة')
            ->assertJsonPath('data.0.services_count', 0);
    }

    private function category(string $provider, string $name, int $sortOrder): string
    {
        $id = (string) Str::uuid();

        DB::table('service_categories')->insert([
            'id' => $id,
            'provider_id' => $provider,
            'name' => $name,
            'sort_order' => $sortOrder,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('service-categories-test')->plainTextToken);
    }
}
