<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A visit that nobody said anything about is confirmed, not waiting for approval.
 *
 * The column's default is still `pending_approval`, which was right when a booking
 * arrived waiting for the centre to accept it. Approval is retired as a product - a
 * booking is confirmed here and now - so the default now names a state nothing can
 * leave: the transition table keeps `approve` and `reject` for rows written before the
 * decision, and no route offers either. Every insert in the application sets the status
 * explicitly, which is why nothing is stuck today; the default is the one path left that
 * could create a visit the clinic can only cancel or move, never accept.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `appointments` MODIFY COLUMN `status` varchar(30) NOT NULL DEFAULT 'confirmed'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE `appointments` MODIFY COLUMN `status` varchar(30) NOT NULL DEFAULT 'pending_approval'");
    }
};
