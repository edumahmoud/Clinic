<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The face a member of staff uploaded, on the team list that shows the team.
 *
 * A doctor's picture has a public address the marketplace draws. Everybody else's is the
 * account's own, and the account's route answers only the account itself - so the list
 * drew initials for a receptionist who had uploaded a face. The list now points at the
 * member's own address, and that address asks for the staff grant.
 */
final class ProviderMemberPhotoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_receptionists_face_reaches_the_team_list(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $desk = $this->makeUser();
        $deskMembership = $this->makeMembership($provider, $desk);
        $quiet = $this->makeUser();
        $quietMembership = $this->makeMembership($provider, $quiet);

        // The picture the desk uploaded for itself, through the door every account has.
        $this->authenticate($desk);
        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('desk')])->assertOk();

        $this->authenticate($supervisor);
        $rows = collect($this->getJson('/api/v1/providers/'.$provider.'/members')->assertOk()->json('data'));

        $deskRow = $rows->firstWhere('membership_id', $deskMembership);
        $this->assertIsArray($deskRow);
        $this->assertIsString($deskRow['photo_url'] ?? null, 'the desk has a face, so the list should name it');
        $this->assertStringContainsString('/providers/'.$provider.'/members/'.$deskMembership.'/photo', (string) $deskRow['photo_url']);
        $this->assertStringContainsString('v=', (string) $deskRow['photo_url']);

        // A member who never uploaded one keeps the initials the screen draws instead.
        $quietRow = $rows->firstWhere('membership_id', $quietMembership);
        $this->assertIsArray($quietRow);
        $this->assertNull($quietRow['photo_url'] ?? null);

        // The address answers the bytes, to somebody who may see the team.
        $path = (string) parse_url((string) $deskRow['photo_url'], PHP_URL_PATH);
        $query = (string) parse_url((string) $deskRow['photo_url'], PHP_URL_QUERY);
        $answer = $this->get($path.'?'.$query)->assertOk();
        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/png', $answer->headers->get('Content-Type'));
        $this->assertGreaterThan(0, strlen((string) $answer->getContent()));
    }

    public function test_replacing_my_own_photo_changes_the_address_the_header_draws(): void
    {
        $provider = $this->makeProvider();
        $account = $this->makeUser();
        $this->makeMembership($provider, $account);

        // The centre once uploaded this person's face as a doctor's picture; the account
        // then uploads its own. The address has to follow the picture that is actually
        // served, or a browser keeps the old one for as long as the cache says.
        DB::table('user_avatars')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $account,
            'checksum' => hash('sha256', 'a-face-the-centre-uploaded'),
            'mime_type' => 'image/png',
            'byte_size' => 1,
            'bytes_base64' => base64_encode('x'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($account);

        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('first')])->assertOk();
        $this->app['auth']->forgetGuards();
        $first = (string) $this->getJson('/api/v1/auth/me')->assertOk()->json('user.photo_url');

        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('second', 32)])->assertOk();
        $this->app['auth']->forgetGuards();
        $second = (string) $this->getJson('/api/v1/auth/me')->assertOk()->json('user.photo_url');

        $this->assertNotSame('', $first);
        $this->assertStringStartsWith('/api/v1/auth/me/photo', $first);
        $this->assertNotSame($first, $second, 'a replaced picture kept the address of the old one');

        // The address answers, and it answers the picture that was served last.
        $this->get($second)->assertOk();
    }

    public function test_uploading_the_same_picture_again_keeps_its_address(): void
    {
        $provider = $this->makeProvider();
        $account = $this->makeUser();
        $this->makeMembership($provider, $account);

        $this->authenticate($account);

        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('same')])->assertOk();
        $this->app['auth']->forgetGuards();
        $first = (string) $this->getJson('/api/v1/auth/me')->assertOk()->json('user.photo_url');

        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('same')])->assertOk();
        $this->app['auth']->forgetGuards();
        $again = (string) $this->getJson('/api/v1/auth/me')->assertOk()->json('user.photo_url');

        // The same face keeps the same address, so a browser does not download it twice.
        $this->assertSame($first, $again);
    }

    public function test_a_member_without_the_staff_grant_cannot_read_a_colleagues_face(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $desk = $this->makeUser();
        $deskMembership = $this->makeMembership($provider, $desk);

        $this->authenticate($desk);
        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('desk')])->assertOk();

        // The desk is a member of this centre, and the staff grant is not the desk's: the
        // list is a manager's, and so is the face on it.
        $this->authenticate($desk);
        $this->get('/api/v1/providers/'.$provider.'/members/'.$deskMembership.'/photo?v=abc')->assertForbidden();

        // The supervisor's own answer is the picture.
        $this->authenticate($supervisor);
        $this->get('/api/v1/providers/'.$provider.'/members/'.$deskMembership.'/photo?v=abc')->assertOk();
    }

    public function test_a_membership_from_another_centre_is_not_found(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $other = $this->makeProvider();
        $stranger = $this->makeUser();
        $strangerMembership = $this->makeMembership($other, $stranger);

        $this->authenticate($stranger);
        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('stranger')])->assertOk();

        $this->authenticate($supervisor);
        $this->get('/api/v1/providers/'.$provider.'/members/'.$strangerMembership.'/photo?v=abc')->assertNotFound();
    }

    private function png(string $suffix = 'one', int $side = 24): UploadedFile
    {
        return UploadedFile::fake()->image($suffix.'.png', $side, $side);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('member-photo-test')->plainTextToken);
    }
}
