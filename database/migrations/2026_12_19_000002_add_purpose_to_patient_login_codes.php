<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One code table, two purposes.
 *
 * A code either signs a phone in, or proves that a patient owns the new number they
 * want to sign in with. They are different promises, so they are told apart here: a
 * sign-in code can never be presented as a phone-change code, and a phone-change code
 * names the account it belongs to.
 *
 * Lock risk: additive columns with a default on a small table. Forward fix: additive
 * only; a rollback drops the two columns and the purpose index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->string('purpose', 20)->default('sign_in')->after('phone');
            $table->char('user_id', 36)->nullable()->after('purpose');

            $table->index(['phone', 'purpose', 'consumed_at'], 'patient_login_codes_purpose_index');
            $table->foreign('user_id', 'patient_login_codes_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->dropForeign('patient_login_codes_user_foreign');
            $table->dropIndex('patient_login_codes_purpose_index');
            $table->dropColumn(['purpose', 'user_id']);
        });
    }
};
