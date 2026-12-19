<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The provider's own message id, so a late failure can still be found.
 *
 * Authevo accepts a message and answers "sent"; a number that is not on WhatsApp fails
 * seconds later, after the request that sent it is gone. Keeping the provider's message
 * id on the row is what lets a later check ask about that exact message and correct the
 * row the client polls.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['patient_registration_intents', 'patient_login_codes'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('authevo_message_id', 120)->nullable()->after('delivery_status');
                $table->dateTime('delivery_checked_at', 6)->nullable()->after('authevo_message_id');
                $table->string('failure_reason', 120)->nullable()->after('delivery_checked_at');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['authevo_message_id', 'delivery_checked_at', 'failure_reason']);
            });
        }
    }
};
