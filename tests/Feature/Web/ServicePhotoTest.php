<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A service carries its own picture, and the app can load it.
 *
 * The bytes live in a row, not on the disk, and the URL carries the checksum of the
 * bytes: a new picture is a new address, so the dashboard and the marketplace both draw
 * the one the clinic just saved. The dashboard may only write a picture onto a service
 * the clinic owns - the form names an id, and the row decides.
 */
final class ServicePhotoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_service_picture_is_saved_and_served_at_its_own_url(): void
    {
        $context = $this->context();

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->call('startServicePhoto', $context['service'])
            ->set('servicePhoto', UploadedFile::fake()->image('service.jpg', 200, 200))
            ->call('uploadServicePhoto')
            ->assertSee(__('app.admin.service_photo_saved'));

        $row = (array) DB::table('service_photos')
            ->where('provider_service_id', $context['service'])
            ->first();

        $this->assertNotEmpty($row);
        $this->assertSame($context['provider'], (string) $row['provider_id']);
        $this->assertSame('image/jpeg', (string) $row['mime_type']);

        $this->get(route('services.photo.show', ['service' => $context['service']]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_the_add_service_form_carries_a_picture(): void
    {
        $context = $this->context();

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->set('serviceCode', 'XRAY')
            ->set('serviceNameAr', 'أشعة')
            ->set('serviceNameEn', 'X-ray')
            ->set('serviceDuration', 20)
            ->set('newServicePhoto', UploadedFile::fake()->image('xray.png', 120, 120))
            ->call('addService')
            ->assertSee(__('app.admin.service_added'));

        $serviceId = (string) DB::table('provider_services')
            ->where('provider_id', $context['provider'])
            ->where('service_code', 'XRAY')
            ->value('id');

        $this->assertNotSame('', $serviceId);
        $this->assertSame(1, DB::table('service_photos')->where('provider_service_id', $serviceId)->count());
    }

    public function test_a_service_from_another_clinic_cannot_take_a_picture(): void
    {
        $context = $this->context();

        $otherProvider = $this->makeProvider();
        $otherService = $this->makeService($otherProvider, 'OTHER');

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->call('startServicePhoto', $otherService)
            ->set('servicePhoto', UploadedFile::fake()->image('x.jpg', 60, 60))
            ->call('uploadServicePhoto')
            ->assertSee(__('app.admin.service_photo_refused'));

        $this->assertSame(0, DB::table('service_photos')->where('provider_service_id', $otherService)->count());
    }

    public function test_the_marketplace_returns_the_picture_the_clinic_saved(): void
    {
        $context = $this->context();

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->call('startServicePhoto', $context['service'])
            ->set('servicePhoto', UploadedFile::fake()->image('service.jpg', 200, 200))
            ->call('uploadServicePhoto');

        $patientUser = $this->makeUser();
        $this->actingAs(User::query()->findOrFail($patientUser));

        $response = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings')
            ->assertOk();

        /** @var array<int, array<string, mixed>> $services */
        $services = (array) $response->json('services');

        $photo = null;

        foreach ($services as $service) {
            if ((string) ($service['id'] ?? '') === $context['service']) {
                $photo = $service['photo_url'] ?? null;
            }
        }

        $this->assertIsString($photo);
        $this->assertStringContainsString($context['service'], (string) $photo);

        // The card a patient taps is the offering, so the offering carries it too.
        /** @var array<int, array<string, mixed>> $offerings */
        $offerings = (array) $response->json('offerings');
        $this->assertNotSame([], $offerings);
        $this->assertSame($photo, $offerings[0]['service_photo_url'] ?? null);
    }

    /**
     * One clinic with a service, and a supervisor signed in.
     *
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        // One offering, so the marketplace has a card to carry the picture.
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $this->makeOffering($provider, $branch, $doctor, $service);

        $manager = $this->makeUser();
        $membership = $this->makeMembership($provider, $manager);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($manager));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
        ];
    }
}
