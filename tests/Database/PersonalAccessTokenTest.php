<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * The Flutter client authenticates with a Sanctum token. The token's morph key
 * must line up with the CHAR(36) user identifier, otherwise the token is stored
 * against a key no user row has and every mobile request fails.
 */
final class PersonalAccessTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_token_can_be_issued_and_resolved_for_a_uuid_user(): void
    {
        $userId = (string) Str::uuid();
        DB::table('users')->insert([
            'id' => $userId,
            'name' => 'Token Holder',
            'email' => 'token.holder@example.test',
            'account_status' => 'active',
        ]);

        $user = User::query()->findOrFail($userId);
        $token = $user->createToken('flutter', ['provider:read']);

        $this->assertSame(1, DB::table('personal_access_tokens')->count());

        $resolved = PersonalAccessToken::findToken($token->plainTextToken);

        $this->assertNotNull($resolved);
        $this->assertSame($userId, $resolved->tokenable_id);
        $this->assertTrue($resolved->can('provider:read'));
        $this->assertFalse($resolved->can('provider:write'));
    }

    public function test_the_token_table_uses_innodb(): void
    {
        $engine = DB::selectOne(
            'select ENGINE as engine from information_schema.tables where table_schema = database() and table_name = ?',
            ['personal_access_tokens']
        );

        $this->assertSame('InnoDB', $engine->engine ?? null);
    }
}
