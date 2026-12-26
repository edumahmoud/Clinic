<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A link for the monitor by the door, one per branch.
 *
 * The wall screen needed a session, and a session expires: a reception monitor that turns
 * into a sign-in form in the afternoon is worse than no screen. This is the other way in -
 * a long random string that opens one branch's day and nothing else, kept hashed because a
 * database that holds the plaintext holds a key to a screen on a wall.
 *
 * One row per device, so revoking the link for one branch's monitor touches no other
 * branch's screen, and `last_seen_at` answers the only question a manager asks about a
 * screen he cannot see: is it still alive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_display_tokens', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('branch_id', 36);
            // What the manager calls the device: «استقبال الفرع الرئيسي».
            $table->string('label', 80);
            // SHA-256 of the string that was shown once. The string itself is nowhere.
            $table->char('token_hash', 64);
            // When this screen last read its day, so a manager can tell a dead monitor
            // from a quiet clinic.
            $table->timestamp('last_seen_at')->nullable();
            // Revoking writes this and the next request is refused; the row stays so the
            // trail can still say the device existed.
            $table->timestamp('revoked_at')->nullable();
            $table->char('created_by_user_id', 36)->nullable();
            $table->timestamps();

            $table->unique('token_hash', 'provider_display_tokens_hash_unique');
            $table->index(['provider_id', 'branch_id'], 'provider_display_tokens_branch_index');
            $table->foreign('provider_id', 'provider_display_tokens_provider_foreign')
                ->references('id')->on('providers')->cascadeOnDelete();
            $table->foreign('branch_id', 'provider_display_tokens_branch_foreign')
                ->references('id')->on('branches')->cascadeOnDelete();
            $table->foreign('created_by_user_id', 'provider_display_tokens_user_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_display_tokens');
    }
};
